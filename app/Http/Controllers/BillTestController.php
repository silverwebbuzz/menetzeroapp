<?php

namespace App\Http\Controllers;

use App\Models\BillTestLink;
use App\Models\BillUpload;
use App\Services\Bills\BillExtractor;
use App\Services\Bills\BillProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The no-login bill reading test page, /bill_test/{token}.
 *
 * Anyone holding the link can upload, so a link is a long random token, can
 * be switched off, and has a daily upload cap that bounds what it can spend.
 * The page never writes to measurements: approving here only marks the bill
 * as checked.
 */
class BillTestController extends Controller
{
    private const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private readonly BillProcessor $processor)
    {
    }

    public function index(string $token)
    {
        $link = $this->link($token);

        return view('bill-test.index', [
            'link' => $link,
            'uploads' => $link->uploads()->latest()->limit(50)->get(),
            'remaining' => max(0, $link->dailyLimit() - $link->uploadsToday()),
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $link = $this->link($token);

        $request->validate([
            'bill' => ['required', 'file', 'mimetypes:' . implode(',', self::MIME_TYPES), 'max:' . config('bills.max_pdf_kb')],
            'uploaded_by' => ['nullable', 'string', 'max:191'],
        ], [
            'bill.mimetypes' => 'Upload a PDF, JPG, PNG or WebP file.',
            'bill.max' => 'The file is larger than 10 MB.',
        ]);

        $file = $request->file('bill');
        if (str_starts_with((string) $file->getMimeType(), 'image/') && $file->getSize() > config('bills.max_image_kb') * 1024) {
            throw ValidationException::withMessages(['bill' => 'Photos must be under 5 MB. Take the photo at a lower resolution, or upload a PDF.']);
        }

        if ($link->uploadsToday() >= $link->dailyLimit()) {
            throw ValidationException::withMessages(['bill' => "Today's limit of {$link->dailyLimit()} bills has been reached. Please continue tomorrow."]);
        }

        // The same file twice is answered from the first upload, without a second AI call.
        $existing = $link->uploads()->where('sha256', hash_file('sha256', $file->getRealPath()))->latest()->first();
        if ($existing && $existing->status !== BillUpload::STATUS_FAILED) {
            return redirect()
                ->route('bill-test.show', [$token, $existing])
                ->with('status', 'This file was already uploaded; showing the earlier result.');
        }

        $upload = $this->processor->store($file, [
            'bill_test_link_id' => $link->id,
            'uploaded_by' => $request->input('uploaded_by'),
            'uploader_ip' => $request->ip(),
        ]);
        $link->update(['last_used_at' => now()]);

        @set_time_limit(180);
        $this->processor->process($upload);

        return redirect()->route('bill-test.show', [$token, $upload]);
    }

    public function show(string $token, int $upload)
    {
        $link = $this->link($token);
        $upload = $this->upload($link, $upload);

        return view('bill-test.show', [
            'link' => $link,
            'upload' => $upload,
            'data' => $upload->data(),
            'calc' => $upload->calculation,
            'categories' => BillExtractor::CATEGORIES,
            'units' => BillExtractor::UNITS,
            'emirates' => BillExtractor::EMIRATES,
        ]);
    }

    public function file(string $token, int $upload)
    {
        $upload = $this->upload($this->link($token), $upload);

        return Storage::disk($upload->disk)->response($upload->path, $upload->original_name, [
            'Content-Type' => $upload->mime_type,
            'Content-Disposition' => 'inline',
        ]);
    }

    public function retry(string $token, int $upload): RedirectResponse
    {
        $upload = $this->upload($this->link($token), $upload);

        if ($upload->status === BillUpload::STATUS_FAILED) {
            @set_time_limit(180);
            $this->processor->process($upload);
        }

        return redirect()->route('bill-test.show', [$token, $upload]);
    }

    public function review(Request $request, string $token, int $upload): RedirectResponse
    {
        $upload = $this->upload($this->link($token), $upload);
        abort_unless($upload->canReview(), 409);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['save', 'approve', 'reject'])],
            'supplier_name' => ['nullable', 'string', 'max:191'],
            'supplier_emirate' => ['required', Rule::in(BillExtractor::EMIRATES)],
            'account_number' => ['nullable', 'string', 'max:191'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'total_amount' => ['nullable', 'numeric'],
            'lines' => ['array'],
            'lines.*.category' => ['required', Rule::in(BillExtractor::CATEGORIES)],
            'lines.*.quantity' => ['nullable', 'numeric'],
            'lines.*.unit' => ['required', Rule::in(BillExtractor::UNITS)],
            'lines.*.remove' => ['nullable', 'boolean'],
            'reviewer_name' => ['nullable', 'string', 'max:191'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        // Start from the current version so fields the form does not show
        // (meter numbers, readings, confidence) carry over.
        $data = $upload->data() ?? [];
        foreach (['supplier_name', 'supplier_emirate', 'account_number', 'period_start', 'period_end', 'total_amount'] as $field) {
            $data[$field] = $validated[$field] ?? null;
        }
        if ($data['total_amount'] !== null) {
            $data['total_amount'] = (float) $data['total_amount'];
        }

        $lines = [];
        foreach (array_values($data['lines'] ?? []) as $i => $line) {
            $edit = $validated['lines'][$i] ?? null;
            if ($edit === null) {
                $lines[] = $line;
                continue;
            }
            if (!empty($edit['remove'])) {
                continue;
            }
            $line['category'] = $edit['category'];
            $line['unit'] = $edit['unit'];
            $line['quantity'] = isset($edit['quantity']) && $edit['quantity'] !== '' ? (float) $edit['quantity'] : null;
            $lines[] = $line;
        }
        $data['lines'] = $lines;

        $status = match ($validated['action']) {
            'approve' => BillUpload::STATUS_APPROVED,
            'reject' => BillUpload::STATUS_REJECTED,
            default => BillUpload::STATUS_EXTRACTED,
        };

        $this->processor->review($upload, $data, $status, $validated['reviewer_name'] ?? null, $validated['review_notes'] ?? null);

        $message = match ($status) {
            BillUpload::STATUS_APPROVED => 'Bill approved.',
            BillUpload::STATUS_REJECTED => 'Bill marked as rejected.',
            default => 'Changes saved and emissions recalculated.',
        };

        return redirect()->route('bill-test.show', [$token, $upload])->with('status', $message);
    }

    private function link(string $token): BillTestLink
    {
        abort_unless(config('bills.test.enabled'), 404);

        return BillTestLink::where('token', $token)->where('is_active', true)->firstOrFail();
    }

    private function upload(BillTestLink $link, int $id): BillUpload
    {
        return $link->uploads()->whereKey($id)->firstOrFail();
    }
}
