<?php

namespace App\Http\Controllers;

use App\Models\BillUpload;
use App\Models\Company;
use App\Models\Location;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Services\Bills\BillAllowance;
use App\Services\Bills\BillEmissionsWriter;
use App\Services\Bills\BillExtractor;
use App\Services\Bills\BillProcessor;
use App\Services\Bills\BillReviewForm;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * "Upload bill" inside the app: a company uploads a utility bill or fuel
 * receipt, checks what was read, and approving saves it into its emissions
 * for the location and fiscal year it picks.
 *
 * Reading uses the company's bill allowance (BillAllowance); the same file
 * uploaded again opens the earlier result and uses nothing.
 */
class CompanyBillsController extends Controller
{
    private const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly BillProcessor $processor,
        private readonly BillAllowance $allowance,
        private readonly BillEmissionsWriter $writer,
    ) {
    }

    public function index()
    {
        $company = $this->company('view');

        $bills = BillUpload::where('company_id', $company->id)
            ->with(['location:id,name', 'user:id,name'])
            ->latest()
            ->paginate(20);

        return view('bills.index', [
            'company' => $company,
            'bills' => $bills,
            'allowance' => $this->allowance->forCompany($company),
            'topUp' => config('bills.top_up'),
            'canBuy' => $this->canManageBilling($company),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $company = $this->company('add');
        $this->assertWritableWorkspace();

        $request->validate([
            'bill' => ['required', 'file', 'mimetypes:' . implode(',', self::MIME_TYPES), 'max:' . config('bills.max_pdf_kb')],
        ], [
            'bill.mimetypes' => 'Upload a PDF, JPG, PNG or WebP file.',
            'bill.max' => 'The file is larger than 10 MB.',
        ]);

        $file = $request->file('bill');
        if (str_starts_with((string) $file->getMimeType(), 'image/') && $file->getSize() > config('bills.max_image_kb') * 1024) {
            throw ValidationException::withMessages(['bill' => 'Photos must be under 5 MB. Take the photo at a lower resolution, or upload a PDF.']);
        }

        $existing = BillUpload::where('company_id', $company->id)
            ->where('sha256', hash_file('sha256', $file->getRealPath()))
            ->countsTowardsAllowance()
            ->latest()
            ->first();
        if ($existing) {
            return redirect()->route('bills.show', $existing)->with('info', 'This file was uploaded before, so here is that result. No bill was used.');
        }

        $user = Auth::user();
        $upload = $this->allowance->spend($company, fn () => $this->processor->store($file, [
            'company_id' => $company->id,
            'user_id' => $user->id,
            'uploaded_by' => $user->name,
            'uploader_ip' => $request->ip(),
        ]));

        $this->read($upload);

        return redirect()->route('bills.show', $upload);
    }

    public function show(int $upload)
    {
        $company = $this->company('view');
        $upload = $this->ownUpload($company, $upload);
        $upload->reopenIfEntriesDeleted();
        $data = $upload->data();
        $calc = $upload->calculation;

        $locations = Location::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'city']);

        return view('bills.show', [
            'company' => $company,
            'upload' => $upload,
            'data' => $data,
            'calc' => $calc,
            'categories' => BillExtractor::CATEGORIES,
            'units' => BillExtractor::UNITS,
            'emirates' => BillExtractor::EMIRATES,
            'locations' => $locations,
            'defaultLocationId' => $upload->location_id ?? $this->guessLocation($company, $upload, $locations, $data)?->id,
            'defaultFiscalYear' => $upload->fiscal_year ?? $calc['reporting_year'] ?? (int) now()->year,
            'savable' => BillEmissionsWriter::savableLines($calc),
            'duplicates' => $this->possibleDuplicates($company, $upload, $data),
            'canEdit' => $this->may('add'),
        ]);
    }

    public function file(int $upload)
    {
        $upload = $this->ownUpload($this->company('view'), $upload);

        return Storage::disk($upload->disk)->response($upload->path, $upload->original_name, [
            'Content-Type' => $upload->mime_type,
            'Content-Disposition' => 'inline',
        ]);
    }

    /** A failed read used nothing, so reading it again spends a bill like a new upload. */
    public function retry(int $upload): RedirectResponse
    {
        $company = $this->company('add');
        $upload = $this->ownUpload($company, $upload);

        if ($upload->status === BillUpload::STATUS_FAILED) {
            $this->allowance->spend($company, fn () => $upload->update(['status' => BillUpload::STATUS_PENDING, 'error' => null]));
            $this->read($upload);
        } elseif ($upload->status === BillUpload::STATUS_PENDING && $upload->updated_at->lt(now()->subMinutes(5))) {
            // The server stopped mid-read. This bill is already counted.
            $upload->touch();
            $this->read($upload);
        }

        return redirect()->route('bills.show', $upload);
    }

    public function review(Request $request, int $upload): RedirectResponse
    {
        $company = $this->company('add');
        $upload = $this->ownUpload($company, $upload);
        abort_unless($upload->canReview(), 409);

        if ($upload->isSaved()) {
            return redirect()->route('bills.show', $upload)->with('info', 'This bill is already saved. Change the entries in Measure instead.');
        }

        $validated = $request->validate(BillReviewForm::rules(['save', 'approve', 'reject']) + [
            'location_id' => ['required_if:action,approve', 'nullable', 'integer'],
            'fiscal_year' => ['required_if:action,approve', 'nullable', 'integer', 'between:2000,2100'],
        ], [
            'location_id.required_if' => 'Choose the location this bill belongs to.',
            'fiscal_year.required_if' => 'Choose the fiscal year to save it in.',
        ]);

        $data = BillReviewForm::apply($upload->data() ?? [], $validated);
        $user = Auth::user();
        $notes = $validated['review_notes'] ?? null;

        if ($validated['action'] !== 'approve') {
            $status = $validated['action'] === 'reject' ? BillUpload::STATUS_REJECTED : BillUpload::STATUS_EXTRACTED;
            $this->processor->review($upload, $data, $status, $user->name, $notes);

            return redirect()->route('bills.show', $upload)->with('success', $status === BillUpload::STATUS_REJECTED
                ? 'Bill rejected. Nothing was saved to your emissions.'
                : 'Changes saved and emissions recalculated.');
        }

        $location = Location::where('company_id', $company->id)->where('is_active', true)->find($validated['location_id']);
        if (!$location) {
            throw ValidationException::withMessages(['location_id' => 'Choose one of your locations.']);
        }
        $this->requireReportingYearWrite($company->id, (int) $validated['fiscal_year']);

        try {
            $ids = DB::transaction(function () use ($upload, $data, $user, $notes, $location, $validated) {
                // Locked, so a double click on Approve cannot save the bill twice.
                if (BillUpload::whereKey($upload->id)->lockForUpdate()->first()->isSaved()) {
                    return null;
                }

                $this->processor->review($upload, $data, BillUpload::STATUS_APPROVED, $user->name, $notes);

                return $this->writer->save($upload->refresh(), $location, (int) $validated['fiscal_year'], $user->id);
            });
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['save' => $e->getMessage()]);
        }

        if ($ids === null) {
            return redirect()->route('bills.show', $upload)->with('info', 'This bill is already saved.');
        }

        $count = count($ids);

        return redirect()->route('bills.show', $upload)->with('success', "Saved {$count} " . ($count === 1 ? 'entry' : 'entries')
            . " to {$location->name}, FY{$validated['fiscal_year']}. The bill is attached to each as evidence.");
    }

    /** Start paying for a top-up pack, through the same checkout as a package. */
    public function buyTopUp(PaymentService $payments): RedirectResponse
    {
        $company = $this->company('view');
        abort_unless($this->canManageBilling($company), 403);

        $allowance = $this->allowance->forCompany($company);
        if (!$allowance['can_buy_top_up']) {
            return redirect()->route('bills.index')->with('error', 'Top-ups are for paid packages. Upgrade your package to read more bills.');
        }

        $gateway = PaymentGateway::forGateway('razorpay');
        if (!PaymentGateway::checkoutAvailable() || !$gateway || !$gateway->is_enabled || !$gateway->isConfigured()) {
            return redirect()->route('bills.index')->with('error', 'Online payment is not available right now. Email ' . config('bills.smart_inputs.contact_email') . ' and we will add the bills for you.');
        }

        $bills = (int) config('bills.top_up.bills');
        $transaction = PaymentTransaction::create([
            'company_id' => $company->id,
            'transaction_type' => 'bill_top_up',
            'amount' => (float) config('bills.top_up.price_aed'),
            'currency' => 'AED',
            'status' => 'pending',
            'payment_method' => 'razorpay',
            'description' => "Smart inputs top-up: {$bills} bills",
            'metadata' => ['transaction_type' => 'bill_top_up', 'bills' => $bills, 'display_currency' => 'AED'],
        ]);

        try {
            $order = $payments->createRazorpayOrder($gateway, $transaction->amount, 'AED', 'txn_' . $transaction->id, [
                'purpose' => 'bill_top_up',
                'company_id' => (string) $company->id,
            ]);
            $transaction->update(['metadata' => $transaction->metadata + ['razorpay_order_id' => $order['id'] ?? null]]);
        } catch (\Throwable $e) {
            $transaction->update(['status' => 'failed']);
            Log::warning('Bill top-up order failed', ['transaction_id' => $transaction->id, 'error' => $e->getMessage()]);

            return redirect()->route('bills.index')->with('error', 'Unable to start payment: ' . $e->getMessage());
        }

        return redirect()->route('subscriptions.checkout', $transaction->id);
    }

    private function read(BillUpload $upload): void
    {
        @set_time_limit(180);
        $this->processor->process($upload);
    }

    private function company(string $action): Company
    {
        abort_unless(config('bills.app.enabled'), 404);

        $this->requirePermission("measurements.{$action}", null, ['measurements.*', 'manage_measurements']);

        $company = Auth::user()->getActiveCompany();
        abort_unless($company !== null, 403, 'No active company found.');

        return $company;
    }

    private function may(string $action): bool
    {
        try {
            $this->requirePermission("measurements.{$action}", null, ['measurements.*', 'manage_measurements']);

            return true;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            return false;
        }
    }

    /** Buying is a billing decision, so it is for the people who see Billing. */
    private function canManageBilling(Company $company): bool
    {
        $user = Auth::user();

        return !$company->isManagedClient() && ($user->isAdmin() || $user->isCompanyAdmin($company->id));
    }

    /** An archived consultant workspace is read-only; reading a bill there would spend for nothing. */
    private function assertWritableWorkspace(): void
    {
        $workspace = app(\App\Services\ConsultantAgencyWorkspaceService::class);
        if ($workspace->isActingAsManagedClient(Auth::user()) && $workspace->isReadOnlyWorkspace()) {
            throw ValidationException::withMessages(['bill' => 'This archived client workspace is read-only.']);
        }
    }

    private function ownUpload(Company $company, int $id): BillUpload
    {
        return BillUpload::where('company_id', $company->id)->findOrFail($id);
    }

    /** The location whose city names the bill's emirate, or the only one. */
    private function guessLocation(Company $company, BillUpload $upload, $locations, ?array $data): ?Location
    {
        if ($locations->count() === 1) {
            return $locations->first();
        }

        // An account's bills go to one site, so follow the last one saved.
        $account = $data['account_number'] ?? '';
        if ($account !== '') {
            $previous = BillUpload::where('company_id', $company->id)
                ->whereKeyNot($upload->id)
                ->whereNotNull('saved_at')
                ->whereNotNull('location_id')
                ->latest('saved_at')
                ->get()
                ->first(fn (BillUpload $other) => ($other->data()['account_number'] ?? null) === $account);
            $match = $previous ? $locations->firstWhere('id', $previous->location_id) : null;
            if ($match) {
                return $match;
            }
        }

        $emirate = $data['supplier_emirate'] ?? 'unknown';

        return $emirate === 'unknown' ? null : $locations->first(
            fn (Location $l) => $l->city && stripos($l->city, $emirate) !== false
        );
    }

    /** Other saved bills for the same account and period: saving this one would count it twice. */
    private function possibleDuplicates(Company $company, BillUpload $upload, ?array $data)
    {
        if (empty($data['account_number']) || empty($data['period_end'])) {
            return collect();
        }

        return BillUpload::where('company_id', $company->id)
            ->whereKeyNot($upload->id)
            ->whereNotNull('saved_at')
            ->get()
            ->filter(fn (BillUpload $other) => ($other->data()['account_number'] ?? null) === $data['account_number']
                && ($other->data()['period_end'] ?? null) === $data['period_end'])
            ->values();
    }
}
