<?php

namespace App\Http\Controllers;

use App\Models\EadApproval;
use App\Models\EadTemplateUpload;
use App\Models\EadVerifierLink;
use App\Services\Ead\EadApprovalService;
use App\Services\Ead\EadEmissionsService;
use App\Services\Ead\EadEvidencePack;
use App\Services\Ead\EadEvidenceService;
use App\Services\Ead\EadFacilityService;
use App\Services\Ead\EadFullMrvAccess;
use App\Services\Ead\EadVerifierService;
use App\Services\Ead\EadWorkbookBuilder;
use App\Services\PlanEntitlementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The page behind a verifier link: no login, the token is the credential.
 * Read-only. It shows the figures live, so the verifier sees what the
 * operator sees today, plus the approved workbook if there is one. Documents
 * are reached through the evidence pack only, never one by one, so the link
 * cannot be used to walk the operator's other files. A revoked or expired
 * link still opens, to say so, but serves nothing.
 */
class EadVerifierController extends Controller
{
    public function __construct(
        protected EadVerifierService $verifiers,
        protected EadFacilityService $facilities,
        protected EadEmissionsService $emissions,
        protected EadEvidenceService $evidence,
        protected EadApprovalService $approvals,
        protected EadFullMrvAccess $fullMrv,
    ) {}

    public function show(Request $request, string $token)
    {
        $link = $this->resolve($token);

        if (!$link->isActive()) {
            return view('ead-verifier.show', ['link' => $link, 'token' => $token, 'active' => false]);
        }

        $this->verifiers->log($link, 'viewed', $request->ip(), $request->userAgent());

        $location = $link->location;
        $emissions = $this->emissions->forLocation($location, $link->year);
        $approval = $this->approvals->latestFor($location->id, $link->year);

        return view('ead-verifier.show', [
            'link' => $link,
            'token' => $token,
            'active' => true,
            'facility' => $this->facilities->facilityFor($location),
            'emissions' => $emissions,
            'evidence' => $this->evidence->forLocation($location, $link->year),
            'approval' => $approval?->status === EadApproval::APPROVED ? $approval : null,
            'blocked' => $this->fullMrv->blocksOutputs($location, $emissions),
            'hasTemplate' => $this->template($link) !== null,
        ]);
    }

    public function workbook(Request $request, string $token, EadWorkbookBuilder $builder)
    {
        $link = $this->activeLink($token);
        [$bytes, $slug] = $this->buildWorkbook($link, $builder);
        abort_if($bytes === null, 404);

        $this->verifiers->log($link, 'workbook', $request->ip(), $request->userAgent());

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"EAD-MRV-{$link->year}-{$slug}.xlsx\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    public function approvedWorkbook(Request $request, string $token)
    {
        $link = $this->activeLink($token);
        $approval = $this->approvals->latestFor($link->location_id, $link->year);
        abort_unless($approval && $approval->status === EadApproval::APPROVED, 404);
        abort_unless(Storage::disk($approval->workbook_disk)->exists($approval->workbook_path), 404);

        $this->verifiers->log($link, 'approved_workbook', $request->ip(), $request->userAgent());
        $slug = Str::slug($link->location->name) ?: 'facility';

        return response(Storage::disk($approval->workbook_disk)->get($approval->workbook_path), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"EAD-MRV-{$link->year}-{$slug}-approved.xlsx\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    public function evidencePack(Request $request, string $token, EadWorkbookBuilder $builder, EadEvidencePack $pack)
    {
        $link = $this->activeLink($token);
        $location = $link->location;
        $facility = $this->facilities->facilityFor($location);
        $emissions = $this->emissions->forLocation($location, $link->year);

        [$bytes, $slug] = $this->buildWorkbook($link, $builder);
        $workbook = $bytes !== null ? ['name' => "EAD-MRV-{$link->year}-{$slug}.xlsx", 'bytes' => $bytes] : null;

        try {
            $result = $pack->build($location, $this->facilities->facilityName($facility), $emissions, $this->evidence->forLocation($location, $link->year), $workbook);
        } catch (RuntimeException $e) {
            return redirect()->route('ead-verifier.show', $token)->with('error', $e->getMessage());
        }

        $this->verifiers->log($link, 'evidence_pack', $request->ip(), $request->userAgent());

        return response()
            ->download($result['path'], "EAD-MRV-{$link->year}-{$slug}-evidence.zip", [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'no-store',
            ])
            ->deleteFileAfterSend();
    }

    /**
     * The workbook as it stands today, or null when it cannot be built: no
     * template, a site at or above the threshold without its full MRV, or a
     * plan that no longer allows the Excel export.
     *
     * @return array{0: ?string, 1: string}
     */
    private function buildWorkbook(EadVerifierLink $link, EadWorkbookBuilder $builder): array
    {
        $location = $link->location;
        $facility = $this->facilities->facilityFor($location);
        $slug = Str::slug($this->facilities->facilityName($facility)) ?: 'facility';
        $emissions = $this->emissions->forLocation($location, $link->year);
        $template = $this->template($link);

        if (!$template || $this->fullMrv->blocksOutputs($location, $emissions)
            || !app(PlanEntitlementService::class)->canExport($link->company_id, PlanEntitlementService::EXPORT_EXCEL, $link->year)['allowed']) {
            return [null, $slug];
        }

        try {
            return [$builder->build($facility, $emissions, Storage::disk($template->disk)->get($template->path))['bytes'], $slug];
        } catch (RuntimeException $e) {
            Log::warning('EAD workbook build failed for verifier', ['verifier_link_id' => $link->id, 'error' => $e->getMessage()]);

            return [null, $slug];
        }
    }

    private function template(EadVerifierLink $link): ?EadTemplateUpload
    {
        $template = EadTemplateUpload::latestFor($link->company_id);

        return $template && Storage::disk($template->disk)->exists($template->path) ? $template : null;
    }

    private function resolve(string $token): EadVerifierLink
    {
        $link = $this->verifiers->findByToken($token);
        abort_unless($link && $link->location && $link->company, 404);

        return $link;
    }

    private function activeLink(string $token): EadVerifierLink
    {
        $link = $this->resolve($token);
        abort_unless($link->isActive(), 404);

        return $link;
    }
}
