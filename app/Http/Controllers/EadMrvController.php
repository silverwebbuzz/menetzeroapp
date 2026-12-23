<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\EadApproval;
use App\Models\EadFacility;
use App\Models\EadTemplateUpload;
use App\Models\Location;
use App\Services\ConsultantAgencyWorkspaceService;
use App\Services\Ead\EadApprovalService;
use App\Services\Ead\EadEmissionsService;
use App\Services\Ead\EadEvidencePack;
use App\Services\Ead\EadEvidenceService;
use App\Services\Ead\EadFacilityService;
use App\Services\Ead\EadWorkbookBuilder;
use App\Services\PlanEntitlementService;
use App\Support\Ead\EadReference;
use App\Support\Ead\EadTemplateLayout;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Abu Dhabi EAD Facility-Level MRV: threshold check per site, the facility
 * details EAD's workbook asks for, and the filled workbook itself.
 *
 * Viewing and downloading sit under `reports.view` like the other reports.
 * Editing a facility or uploading the template changes company data, so it
 * needs `locations.edit` and is refused in a read-only consultant workspace.
 * The download is an Excel export and uses the plan's Excel entitlement.
 */
class EadMrvController extends Controller
{
    public function __construct(
        protected EadFacilityService $facilities,
        protected EadEmissionsService $emissions,
        protected EadApprovalService $approvals,
        protected EadEvidenceService $evidence,
    ) {}

    public function index(Request $request)
    {
        $company = $this->company();
        $this->requirePermission('reports', 'view');

        [$year, $years] = $this->year($request, $company);
        $template = EadTemplateUpload::latestFor($company->id);

        $sites = $this->facilities->abuDhabiLocations($company)->map(function (Location $location) use ($year, $template) {
            $facility = $this->facilities->facilityFor($location);
            $emissions = $this->emissions->forLocation($location, $year);
            $checklist = $this->facilities->checklist($facility, $emissions, $template);

            return [
                'location' => $location,
                'facility' => $facility,
                'emissions' => $emissions,
                'missing' => collect($checklist)->where('required', true)->where('done', false)->count(),
            ];
        });

        return view('ead.index', [
            'company' => $company,
            'year' => $year,
            'years' => $years,
            'sites' => $sites,
            'template' => $template,
            'canEdit' => $this->canEdit(),
        ]);
    }

    public function edit(Request $request, Location $location)
    {
        $company = $this->company();
        $this->requirePermission('reports', 'view');
        $this->ensureAbuDhabiSite($company, $location);

        [$year, $years] = $this->year($request, $company);
        $facility = $this->facilities->facilityFor($location);
        $emissions = $this->emissions->forLocation($location, $year);
        $template = EadTemplateUpload::latestFor($company->id);

        return view('ead.facility', [
            'company' => $company,
            'location' => $location,
            'facility' => $facility,
            'year' => $year,
            'years' => $years,
            'emissions' => $emissions,
            'template' => $template,
            'checklist' => $this->facilities->checklist($facility, $emissions, $template),
            'thresholdText' => $this->facilities->thresholdExplanation($facility->replicate()->fill(['threshold_explanation' => null]), $emissions),
            'justificationText' => $this->facilities->estimateJustification($facility->replicate()->fill(['estimate_justification' => null]), $emissions),
            'canEdit' => $this->canEdit(),
            'approval' => $approval = $this->approvals->latestFor($location->id, $year),
            'approvalState' => $this->approvals->state($approval, $this->approvals->dataHash($facility, $emissions, $template)),
            'approvalStates' => EadApprovalService::STATES,
            'evidence' => $this->evidence->forLocation($location, $year),
            'billsEnabled' => (bool) config('bills.app.enabled'),
        ]);
    }

    public function update(Request $request, Location $location)
    {
        $company = $this->company();
        $this->requireEdit();
        $this->ensureAbuDhabiSite($company, $location);

        $contactRules = [];
        foreach (['primary_contact', 'alternative_contact'] as $group) {
            foreach (array_keys(EadReference::CONTACT_FIELDS) as $field) {
                $contactRules["{$group}.{$field}"] = $field === 'email'
                    ? 'nullable|email|max:191'
                    : 'nullable|string|max:191';
            }
        }

        $validated = $request->validate([
            'facility_name' => 'nullable|string|max:255',
            'group_parent' => 'nullable|string|max:255',
            'economic_licence_no' => 'nullable|string|max:100',
            'environmental_permit_no' => 'nullable|string|max:100',
            'facility_address' => 'nullable|string|max:500',
            'coordinates' => ['nullable', 'string', 'max:100', 'regex:/^\s*-?\d{1,2}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?\s*$/'],
            'description' => 'nullable|string|max:5000',
            'covered_sector' => ['nullable', Rule::in(array_keys(EadReference::COVERED_SECTORS))],
            'operational_status' => ['required', Rule::in(array_keys(EadReference::OPERATIONAL_STATUSES))],
            'operations_started_on' => 'nullable|date',
            'business_sector' => ['nullable', Rule::in(EadReference::BUSINESS_SECTORS)],
            'business_sector_other' => 'nullable|string|max:255',
            'primary_activity' => ['nullable', Rule::in(EadReference::PRIMARY_ACTIVITIES)],
            'methane_occurs' => 'nullable|in:0,1',
            'products' => 'nullable|array|max:' . EadReference::MAX_PRODUCTS,
            'products.*.category' => ['nullable', Rule::in(EadReference::PRODUCT_CATEGORIES)],
            'products.*.process' => 'nullable|string|max:500',
            'products.*.capacity' => 'nullable|numeric|min:0',
            'products.*.capacity_unit' => 'nullable|string|max:40',
            'products.*.actual' => 'nullable|numeric|min:0',
            'products.*.actual_unit' => 'nullable|string|max:40',
            'products.*.energy_emissions' => 'nullable|boolean',
            'products.*.process_emissions' => 'nullable|boolean',
            'threshold_explanation' => 'nullable|string|max:5000',
            'electric_explanation' => 'nullable|string|max:5000',
            'estimate_justification' => 'nullable|string|max:5000',
        ] + $contactRules, [
            'coordinates.regex' => 'Enter coordinates as latitude, longitude, e.g. 24.3412, 54.5023.',
        ]);

        $products = collect($validated['products'] ?? [])
            ->filter(fn ($row) => filled($row['category'] ?? null))
            ->map(fn ($row) => [
                'category' => $row['category'],
                'process' => $row['process'] ?? null,
                'capacity' => $row['capacity'] ?? null,
                'capacity_unit' => $row['capacity_unit'] ?? null,
                'actual' => $row['actual'] ?? null,
                'actual_unit' => $row['actual_unit'] ?? null,
                'energy_emissions' => (bool) ($row['energy_emissions'] ?? false),
                'process_emissions' => (bool) ($row['process_emissions'] ?? false),
            ])
            ->values()
            ->all();

        $contacts = [];
        foreach (['primary_contact', 'alternative_contact'] as $group) {
            $values = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $validated[$group] ?? []);
            $contacts[$group] = array_filter($values, fn ($v) => filled($v)) ?: null;
        }

        EadFacility::updateOrCreate(
            ['location_id' => $location->id],
            [
                'company_id' => $company->id,
                'facility_name' => $validated['facility_name'] ?? null,
                'group_parent' => $validated['group_parent'] ?? null,
                'economic_licence_no' => $validated['economic_licence_no'] ?? null,
                'environmental_permit_no' => $validated['environmental_permit_no'] ?? null,
                'facility_address' => $validated['facility_address'] ?? null,
                'coordinates' => isset($validated['coordinates'])
                    ? preg_replace('/\s*,\s*/', ', ', trim($validated['coordinates'])) : null,
                'description' => $validated['description'] ?? null,
                'covered_sector' => $validated['covered_sector'] ?? null,
                'operational_status' => $validated['operational_status'],
                'operations_started_on' => $validated['operations_started_on'] ?? null,
                'business_sector' => $validated['business_sector'] ?? null,
                'business_sector_other' => ($validated['business_sector'] ?? null) === 'Other'
                    ? ($validated['business_sector_other'] ?? null) : null,
                'primary_activity' => $validated['primary_activity'] ?? null,
                'methane_occurs' => isset($validated['methane_occurs']) ? (bool) $validated['methane_occurs'] : null,
                'products' => $products,
                'primary_contact' => $contacts['primary_contact'],
                'alternative_contact' => $contacts['alternative_contact'],
                'threshold_explanation' => $validated['threshold_explanation'] ?? null,
                'electric_explanation' => $validated['electric_explanation'] ?? null,
                'estimate_justification' => $validated['estimate_justification'] ?? null,
            ]
        );

        return redirect()
            ->route('reports.ead.facility', ['location' => $location->id, 'year' => $request->input('year')])
            ->with('success', 'Facility details saved.');
    }

    public function uploadTemplate(Request $request)
    {
        $company = $this->company();
        $this->requireEdit();

        $request->validate([
            'template' => 'required|file|max:10240|mimes:xlsx',
        ], [
            'template.mimes' => 'Upload the .xlsx file exactly as downloaded from facilitymrv.ead.ae.',
        ]);

        $file = $request->file('template');
        $bytes = file_get_contents($file->getRealPath());
        $check = EadTemplateLayout::inspect($bytes);

        if (!$check['ok']) {
            return back()->withErrors(['template' => 'This is not the EAD MRV template layout we can fill. ' . implode(' ', $check['errors'])]);
        }

        $path = "ead-templates/{$company->id}/" . Str::uuid() . '.xlsx';
        Storage::disk('local')->put($path, $bytes);

        EadTemplateUpload::create([
            'company_id' => $company->id,
            'uploaded_by' => Auth::id(),
            'disk' => 'local',
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ]);

        return back()->with('success', 'EAD template uploaded and checked.');
    }

    /**
     * The workbook, every document behind the counted entries, and an index,
     * as one ZIP. Gated like the workbook: it is the same export plus files
     * the company already holds.
     */
    public function evidencePack(Request $request, Location $location, EadWorkbookBuilder $builder, EadEvidencePack $pack)
    {
        $company = $this->company();
        $this->requirePermission('reports', 'view');
        $this->ensureAbuDhabiSite($company, $location);

        [$year] = $this->year($request, $company);
        $this->requirePlanExport($company->id, PlanEntitlementService::EXPORT_EXCEL, $year);

        $facility = $this->facilities->facilityFor($location);
        $emissions = $this->emissions->forLocation($location, $year);
        $evidence = $this->evidence->forLocation($location, $year);
        $slug = Str::slug($this->facilities->facilityName($facility)) ?: 'facility';

        // The pack is still useful without a workbook: the README says why it is absent.
        $workbook = null;
        $template = EadTemplateUpload::latestFor($company->id);
        if ($template && Storage::disk($template->disk)->exists($template->path)) {
            try {
                $built = $builder->build($facility, $emissions, Storage::disk($template->disk)->get($template->path));
                $workbook = ['name' => "EAD-MRV-{$year}-{$slug}.xlsx", 'bytes' => $built['bytes']];
            } catch (RuntimeException $e) {
                Log::warning('EAD workbook build failed for evidence pack', ['company_id' => $company->id, 'location_id' => $location->id, 'error' => $e->getMessage()]);
            }
        }

        try {
            $result = $pack->build($location, $this->facilities->facilityName($facility), $emissions, $evidence, $workbook);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response()
            ->download($result['path'], "EAD-MRV-{$year}-{$slug}-evidence.zip", [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'no-store',
            ])
            ->deleteFileAfterSend();
    }

    public function download(Request $request, Location $location, EadWorkbookBuilder $builder)
    {
        $company = $this->company();
        $this->requirePermission('reports', 'view');
        $this->ensureAbuDhabiSite($company, $location);

        [$year] = $this->year($request, $company);
        $this->requirePlanExport($company->id, PlanEntitlementService::EXPORT_EXCEL, $year);

        $template = EadTemplateUpload::latestFor($company->id);
        if (!$template || !Storage::disk($template->disk)->exists($template->path)) {
            return back()->with('error', 'Upload the blank EAD MRV template first.');
        }

        $facility = $this->facilities->facilityFor($location);
        $emissions = $this->emissions->forLocation($location, $year);

        try {
            $result = $builder->build($facility, $emissions, Storage::disk($template->disk)->get($template->path));
        } catch (RuntimeException $e) {
            Log::warning('EAD workbook build failed', ['company_id' => $company->id, 'location_id' => $location->id, 'error' => $e->getMessage()]);

            return back()->with('error', $e->getMessage());
        }

        $slug = Str::slug($this->facilities->facilityName($facility)) ?: 'facility';

        return response($result['bytes'], 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"EAD-MRV-{$year}-{$slug}.xlsx\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Sends the workbook as it stands today to the operator's responsible
     * person for sign-off. The facility must be saved first, so what is
     * approved is a record, not a pre-filled guess.
     */
    public function requestApproval(Request $request, Location $location)
    {
        $company = $this->company();
        $this->requireEdit();
        $this->ensureAbuDhabiSite($company, $location);

        $validated = $request->validate([
            'year' => 'required|integer|min:2000|max:' . now()->year,
            'approver_name' => 'required|string|max:191',
            'approver_email' => 'required|email|max:191',
            'approver_job_title' => 'nullable|string|max:191',
        ]);

        $facility = EadFacility::where('location_id', $location->id)->first();
        if (!$facility) {
            return back()->with('error', 'Save the facility details before sending them for approval.');
        }

        $template = EadTemplateUpload::latestFor($company->id);
        if (!$template || !Storage::disk($template->disk)->exists($template->path)) {
            return back()->with('error', 'Upload the blank EAD MRV template first.');
        }

        $year = (int) $validated['year'];
        $user = Auth::user();

        try {
            $result = $this->approvals->request(
                $facility,
                $location,
                $this->emissions->forLocation($location, $year),
                $template,
                [
                    'name' => $validated['approver_name'],
                    'email' => $validated['approver_email'],
                    'job_title' => $validated['approver_job_title'] ?? null,
                ],
                $user?->id,
                $this->requesterName($company),
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        // The link is only ever shown here, once: the database keeps its hash.
        return redirect()
            ->route('reports.ead.facility', ['location' => $location->id, 'year' => $year])
            ->with('ead_approval_url', $result['url'])
            ->with($result['mailed'] ? 'success' : 'error', $result['mailed']
                ? "Sent to {$validated['approver_email']} for approval."
                : 'The approval email could not be sent. Copy the link below and send it to the approver yourself.');
    }

    public function cancelApproval(Location $location, EadApproval $approval)
    {
        $company = $this->company();
        $this->requireEdit();
        $this->ensureAbuDhabiSite($company, $location);
        abort_unless((int) $approval->location_id === (int) $location->id, 404);

        $this->approvals->cancel($approval);

        return back()->with('success', 'Approval request cancelled; the link no longer works.');
    }

    /** The exact file the client approved (or was asked to). */
    public function approvalWorkbook(Location $location, EadApproval $approval)
    {
        $company = $this->company();
        $this->requirePermission('reports', 'view');
        $this->ensureAbuDhabiSite($company, $location);
        abort_unless((int) $approval->location_id === (int) $location->id, 404);
        abort_unless(Storage::disk($approval->workbook_disk)->exists($approval->workbook_path), 404);

        $slug = Str::slug($location->name) ?: 'facility';
        $suffix = $approval->status === EadApproval::APPROVED ? 'approved' : $approval->status;

        return response(Storage::disk($approval->workbook_disk)->get($approval->workbook_path), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"EAD-MRV-{$approval->year}-{$slug}-{$suffix}.xlsx\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    // ------------------------------------------------------------------

    /** "Jane Doe (Tatweer)" when a consultant is working in the client's workspace. */
    private function requesterName(Company $company): string
    {
        $user = Auth::user();
        $name = trim((string) ($user?->name ?? '')) ?: 'Your MENetZero team';

        $workspace = app(ConsultantAgencyWorkspaceService::class);
        if ($user && $workspace->isActingAsManagedClient($user)) {
            $agency = $workspace->getConsultantHomeCompany($user);
            if ($agency) {
                return "{$name} ({$agency->name})";
            }
        }

        return $name;
    }

    private function company(): Company
    {
        $company = Auth::user()->getActiveCompany();
        if (!$company) {
            abort(403, 'No active company found.');
        }

        return $company;
    }

    private function ensureAbuDhabiSite(Company $company, Location $location): void
    {
        if ((int) $location->company_id !== (int) $company->id) {
            abort(404);
        }

        if (!$this->facilities->abuDhabiLocations($company)->contains('id', $location->id)) {
            abort(404, 'EAD MRV applies to sites in Abu Dhabi emirate only.');
        }
    }

    /** @return array{0: int, 1: \Illuminate\Support\Collection} */
    private function year(Request $request, Company $company): array
    {
        $years = $this->facilities->calendarYears($company);
        $year = (int) $request->input('year');
        if ($year < 2000 || $year > now()->year) {
            $year = now()->year - 1;
        }

        return [$year, $years->contains($year) ? $years : $years->push($year)->sortDesc()->values()];
    }

    private function canEdit(): bool
    {
        $user = Auth::user();
        $workspace = app(ConsultantAgencyWorkspaceService::class);
        if ($workspace->isActingAsManagedClient($user) && $workspace->isReadOnlyWorkspace()) {
            return false;
        }

        $companyId = $user->getActiveCompany()?->id;

        return $user->isAdmin()
            || ($companyId && $user->isCompanyAdmin($companyId))
            || $user->hasModulePermission('locations', 'edit', $companyId);
    }

    private function requireEdit(): void
    {
        $workspace = app(ConsultantAgencyWorkspaceService::class);
        if ($workspace->isActingAsManagedClient(Auth::user()) && $workspace->isReadOnlyWorkspace()) {
            throw new HttpResponseException(back()->with('error', 'This archived client workspace is read-only.'));
        }

        $this->requirePermission('locations', 'edit');
    }
}
