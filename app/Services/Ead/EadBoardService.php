<?php

namespace App\Services\Ead;

use App\Models\Company;
use App\Models\ConsultantClientEngagement;
use App\Models\EadTemplateUpload;
use App\Models\Location;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One row per Abu Dhabi site across a consultant's active clients: where it
 * stands against the threshold, what is missing, and whether the client has
 * approved the workbook. Built from the same services as the client's own
 * EAD page, so the two never disagree.
 */
class EadBoardService
{
    public function __construct(
        protected EadFacilityService $facilities,
        protected EadEmissionsService $emissions,
        protected EadApprovalService $approvals,
        protected EadEvidenceService $evidence,
        protected EadFullMrvAccess $access,
    ) {}

    /** EAD's deadline for a reporting year: 31 March of the next year (TG Step 3b). */
    public static function deadlineFor(int $year): CarbonImmutable
    {
        return CarbonImmutable::create($year + 1, 3, 31)->endOfDay();
    }

    public function forConsultant(Company $consultantOrg, int $year): array
    {
        $engagements = ConsultantClientEngagement::query()
            ->with('managedCompany')
            ->forConsultant($consultantOrg->id)
            ->active()
            ->get()
            ->filter(fn (ConsultantClientEngagement $e) => $e->managedCompany !== null);

        $rows = collect();
        $clientsWithoutSites = [];

        foreach ($engagements as $engagement) {
            $company = $engagement->managedCompany;
            $template = EadTemplateUpload::latestFor($company->id);
            $sites = $this->facilities->abuDhabiLocations($company);

            if ($sites->isEmpty()) {
                $clientsWithoutSites[] = $engagement->display_name ?: $company->name;
                continue;
            }

            foreach ($sites as $location) {
                $rows->push($this->row($engagement, $company, $location, $template, $year));
            }
        }

        $deadline = self::deadlineFor($year);

        return [
            'year' => $year,
            'deadline' => $deadline,
            'days_left' => (int) floor(now()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false)),
            'rows' => $this->sort($rows),
            'counts' => [
                'sites' => $rows->count(),
                'above' => $rows->where('emissions.status', 'above')->count(),
                'approved' => $rows->where('approval_state', 'approved')->count(),
                'incomplete' => $rows->where('missing', '>', 0)->count(),
            ],
            'clients_without_sites' => $clientsWithoutSites,
        ];
    }

    private function row(ConsultantClientEngagement $engagement, Company $company, Location $location, ?EadTemplateUpload $template, int $year): array
    {
        $facility = $this->facilities->facilityFor($location);
        $emissions = $this->emissions->forLocation($location, $year);
        $checklist = $this->facilities->checklist($facility, $emissions, $template);
        $approval = $this->approvals->latestFor($location->id, $year);
        $evidence = $this->evidence->forLocation($location, $year);

        return [
            'engagement' => $engagement,
            'client' => $engagement->display_name ?: $company->name,
            'location' => $location,
            'facility_name' => $facility->facility_name ?: $location->name,
            'fully_electric' => $facility->operational_status === 'fully_electric',
            'emissions' => $emissions,
            'missing' => collect($checklist)->where('required', true)->where('done', false)->count(),
            'missing_labels' => collect($checklist)->where('required', true)->where('done', false)->pluck('label')->all(),
            'evidence_percent' => $evidence['coverage_percent'],
            'evidence_missing' => $evidence['counts']['missing'],
            'approval' => $approval,
            'approval_state' => $this->approvals->state($approval, $this->approvals->dataHash($facility, $emissions, $template)),
            'full_mrv' => $this->access->summary($location->setRelation('company', $company), $emissions),
        ];
    }

    /** Work that needs doing first: above-threshold sites, then the least complete. */
    private function sort(Collection $rows): Collection
    {
        $order = ['declined' => 0, 'outdated' => 1, 'expired' => 2, 'none' => 3, 'pending' => 4, 'approved' => 5];

        return $rows->sortBy([
            fn ($a, $b) => ($b['emissions']['status'] === 'above') <=> ($a['emissions']['status'] === 'above'),
            fn ($a, $b) => $order[$a['approval_state']] <=> $order[$b['approval_state']],
            fn ($a, $b) => $b['missing'] <=> $a['missing'],
            fn ($a, $b) => strcmp($a['client'], $b['client']),
        ])->values();
    }
}
