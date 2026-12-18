<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BillUpload;
use App\Models\SmartInputLead;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Super admin view of the /smart-inputs demo: who signed up, what they
 * uploaded, and what the AI read against what they corrected.
 *
 * Read-only. Bills a visitor removed are shown here, marked as removed,
 * since removing only hides them from the visitor.
 */
class SmartInputLeadController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('q'));

        $leads = SmartInputLead::query()
            ->withCount([
                'uploads as bills_count',
                'uploads as approved_count' => fn ($q) => $q->where('status', BillUpload::STATUS_APPROVED),
            ])
            ->withSum('uploads as cost_usd', 'cost_usd')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('company_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->when($request->input('show') === 'verified', fn ($q) => $q->whereNotNull('email_verified_at'))
            ->when($request->input('show') === 'uploaded', fn ($q) => $q->has('uploads'))
            ->latest()
            ->paginate(50)
            ->withQueryString();

        $bills = BillUpload::whereNotNull('smart_input_lead_id');

        return view('admin.smart-inputs.index', [
            'leads' => $leads,
            'search' => $search,
            'stats' => [
                'leads' => SmartInputLead::count(),
                'verified' => SmartInputLead::whereNotNull('email_verified_at')->count(),
                'bills' => (clone $bills)->count(),
                'approved' => (clone $bills)->where('status', BillUpload::STATUS_APPROVED)->count(),
                'cost' => (float) (clone $bills)->sum('cost_usd'),
            ],
        ]);
    }

    public function show(SmartInputLead $lead)
    {
        return view('admin.smart-inputs.show', [
            'lead' => $lead,
            'uploads' => $lead->uploads()->latest()->get(),
        ]);
    }

    /** Any uploaded bill, from the demo or a client test link. */
    public function bill(BillUpload $upload)
    {
        $upload->load(['smartInputLead', 'link']);

        return view('admin.smart-inputs.bill', [
            'upload' => $upload,
            'ai' => $upload->extraction ?? [],
            'reviewed' => $upload->reviewed_data,
            'calc' => $upload->calculation ?? [],
        ]);
    }

    public function file(BillUpload $upload)
    {
        return Storage::disk($upload->disk)->response($upload->path, $upload->original_name, [
            'Content-Type' => $upload->mime_type,
            'Content-Disposition' => 'inline',
        ]);
    }

    public function export(): StreamedResponse
    {
        $columns = ['Name', 'Company', 'Email', 'WhatsApp', 'Verified', 'Bills', 'Approved', 'Source', 'Medium', 'Campaign', 'Referrer', 'Signed up', 'Last seen'];

        return response()->streamDownload(function () use ($columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns);

            SmartInputLead::query()
                ->withCount([
                    'uploads as bills_count',
                    'uploads as approved_count' => fn ($q) => $q->where('status', BillUpload::STATUS_APPROVED),
                ])
                ->orderBy('id')
                ->chunk(500, function ($leads) use ($out) {
                    foreach ($leads as $lead) {
                        fputcsv($out, array_map([$this, 'csvSafe'], [
                            $lead->name, $lead->company_name, $lead->email, $lead->phone,
                            $lead->email_verified_at?->format('Y-m-d H:i') ?? 'No',
                            $lead->bills_count, $lead->approved_count,
                            $lead->utm_source, $lead->utm_medium, $lead->utm_campaign, $lead->referrer,
                            $lead->created_at?->format('Y-m-d H:i'), $lead->last_seen_at?->format('Y-m-d H:i'),
                        ]));
                    }
                });

            fclose($out);
        }, 'smart-inputs-leads-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Visitors type these values, and a cell starting with = + - or @ runs
     * as a formula when the file is opened in Excel.
     */
    private function csvSafe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
