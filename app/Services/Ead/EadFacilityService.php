<?php

namespace App\Services\Ead;

use App\Models\Company;
use App\Models\EadFacility;
use App\Models\EadTemplateUpload;
use App\Models\Location;
use App\Services\GridRegionResolver;
use App\Support\Ead\EadReference;
use Illuminate\Support\Collection;

/**
 * Which sites EAD's MRV applies to, what is still missing before the
 * workbook can be submitted, and the plain-language text the workbook needs.
 */
class EadFacilityService
{
    public function __construct(
        protected GridRegionResolver $regions,
        protected EadEmissionsService $emissions,
        protected EadFullMrvService $fullMrv,
    ) {}

    /** Active locations in Abu Dhabi emirate (incl. Al Ain, Mussafah, Ruwais ...). */
    public function abuDhabiLocations(Company $company): Collection
    {
        return Location::with('company')
            ->where('company_id', $company->id)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active'))
            ->orderBy('name')
            ->get()
            ->filter(fn (Location $location) => $this->regions->emirateFor($location) === 'Abu Dhabi')
            ->values();
    }

    /** The saved profile, or an unsaved one pre-filled from what we already know. */
    public function facilityFor(Location $location): EadFacility
    {
        $facility = EadFacility::where('location_id', $location->id)->first();
        if ($facility) {
            return $facility->setRelation('location', $location);
        }

        $company = $location->company;

        return (new EadFacility([
            'company_id' => $location->company_id,
            'location_id' => $location->id,
            'facility_name' => $location->name,
            'economic_licence_no' => $company?->license_no,
            'facility_address' => collect([$location->address, $location->city, 'Abu Dhabi'])
                ->filter()->unique()->implode(', '),
            'operational_status' => 'operating',
            'primary_contact' => $company?->contact_person ? [
                'first_name' => $company->contact_person,
                'email' => $company->email,
                'phone' => $company->phone,
            ] : null,
        ]))->setRelation('location', $location);
    }

    /**
     * Calendar years that have measurement periods, newest first. The default
     * is last year: EAD's 31 March deadline is always for the previous year.
     */
    public function calendarYears(Company $company): Collection
    {
        $years = $company->measurements()
            ->get(['measurements.period_start', 'measurements.period_end'])
            ->flatMap(function ($m) {
                $from = (int) substr((string) $m->period_start, 0, 4);
                $to = (int) substr((string) $m->period_end, 0, 4);

                return $from && $to && $to >= $from ? range($from, min($to, $from + 5)) : [];
            });

        return $years->push(now()->year - 1)->unique()->sortDesc()->values();
    }

    /**
     * What the template marks mandatory (*) and what we cannot fill.
     *
     * @return array<int, array{label: string, done: bool, required: bool}>
     */
    public function checklist(EadFacility $facility, array $emissions, ?EadTemplateUpload $template): array
    {
        $contact = $facility->primary_contact ?? [];
        $status = $facility->operational_status;

        $items = [
            ['Blank EAD template uploaded', $template !== null, true],
            ['Facility name as on the environmental permit', filled($facility->facility_name), true],
            ['Economic licence number', filled($facility->economic_licence_no), true],
            ['Environmental permit number', filled($facility->environmental_permit_no), true],
            ['Facility address', filled($facility->facility_address), true],
            ['Coordinates of the main entrance', filled($facility->coordinates), true],
            ['Description of the facility and its activities', filled($facility->description), true],
            ['Primary contact: name, phone and email', filled($contact['first_name'] ?? null)
                && filled($contact['surname'] ?? null) && filled($contact['phone'] ?? null)
                && filled($contact['email'] ?? null), true],
            ['Covered sector', filled($facility->covered_sector), true],
            ['Business sector and primary activity', filled($facility->business_sector)
                && filled($facility->primary_activity), true],
            ['Whether methane emissions occur', $facility->methane_occurs !== null, true],
            ['At least one product or output', $facility->productRows() !== [], false],
            ['Alternative contact', filled(($facility->alternative_contact ?? [])['email'] ?? null), false],
        ];

        if ($status !== 'under_construction') {
            $items[] = ["Scope 1 fuel entries recorded for {$emissions['year']}",
                $emissions['has_data'] || $status === 'fully_electric', true];
        }
        if ($status === 'fully_electric') {
            $items[] = ['How electricity is used and where it comes from', filled($facility->electric_explanation), true];
        }
        if ($emissions['status'] === 'above') {
            array_push($items, ...$this->fullMrv->checklistItems($facility, $emissions));
        }

        return array_map(fn ($i) => ['label' => $i[0], 'done' => (bool) $i[1], 'required' => $i[2]], $items);
    }

    /** Sheet 1b B39. Null when the facility is above the threshold: then the full workbook applies. */
    public function thresholdExplanation(EadFacility $facility, array $emissions): ?string
    {
        if (filled($facility->threshold_explanation)) {
            return $facility->threshold_explanation;
        }

        $name = $this->facilityName($facility);
        $year = $emissions['year'];

        if ($facility->operational_status === 'under_construction') {
            return "{$name} is under construction and has not started operating, so it had no Scope 1 emissions "
                . "of its own in {$year}. Construction is carried out by a third-party contractor (EAD Technical Guidance, FAQ Q14).";
        }

        if ($emissions['status'] === 'above') {
            return null;
        }

        $sentences = [];
        if ($facility->covered_sector === 'not_covered') {
            $sentences[] = "{$name} does not operate in a covered sector (Power, Oil & Gas, Industry or Transport).";
        }

        if ($emissions['has_data']) {
            $sentences[] = sprintf(
                '%s is below the 25,000 tCO2e Emissions Threshold. Its Scope 1 emissions (CO2 and CH4) for %d are '
                . 'estimated at %s tCO2e, %s%% of the threshold.',
                $name, $year, $this->tonnes($emissions['total_tonnes']), $emissions['threshold_percent']
            );
            $sentences[] = 'Main sources: ' . collect($emissions['sources'])->take(5)
                ->map(fn ($s) => "{$s['name']} {$this->tonnes($s['total_tonnes'])} tCO2e")
                ->implode('; ') . '.';
            $sentences[] = 'The estimate multiplies the fuel quantities recorded for this site by published emission '
                . 'factors; the basis is given in sheet 2c2, section (c).';
        } else {
            $sentences[] = "{$name} recorded no on-site fuel combustion or other Scope 1 sources for {$year}, so it is below "
                . 'the 25,000 tCO2e Emissions Threshold.';
        }

        if (filled($facility->description)) {
            $sentences[] = 'Key activities: ' . mb_strimwidth(trim($facility->description), 0, 400, '…');
        }

        return implode(' ', $sentences);
    }

    /** Sheet 1b B43, only for fully electric sites. */
    public function electricExplanation(EadFacility $facility, array $emissions): ?string
    {
        if ($facility->operational_status !== 'fully_electric') {
            return null;
        }

        $text = trim((string) $facility->electric_explanation);
        $scope1 = $emissions['has_data']
            ? 'Remaining on-site Scope 1 emissions for ' . $emissions['year'] . ': '
                . $this->tonnes($emissions['total_tonnes']) . ' tCO2e.'
            : 'No on-site fuel combustion was recorded for ' . $emissions['year'] . '.';

        return trim($text . ' ' . $scope1);
    }

    /** Sheet 2c2 C33: why the estimated annual emissions figure is what it is. */
    public function estimateJustification(EadFacility $facility, array $emissions): string
    {
        if (filled($facility->estimate_justification)) {
            return $facility->estimate_justification;
        }

        if (!$emissions['has_data']) {
            return "No Scope 1 fuel combustion or process emissions were recorded for this facility in {$emissions['year']}.";
        }

        $parts = [sprintf(
            'Calculated from %d Scope 1 entries recorded for %s for calendar year %d: activity data (fuel quantities) '
            . 'multiplied by emission factors. Only CO2 and CH4 are counted; CH4 is converted with the IPCC AR5 '
            . '100-year GWP (28).',
            $emissions['entry_count'], $this->facilityName($facility), $emissions['year']
        )];

        if ($emissions['factor_references'] !== []) {
            $parts[] = 'Factor sources: ' . implode('; ', array_slice($emissions['factor_references'], 0, 4)) . '.';
        }

        $excluded = [];
        if ($emissions['excluded']['refrigerant_tonnes'] > 0) {
            $excluded[] = 'refrigerant (HFC) leakage ' . $this->tonnes($emissions['excluded']['refrigerant_tonnes']) . ' tCO2e';
        }
        if ($emissions['excluded']['n2o_tonnes'] > 0) {
            $excluded[] = 'N2O ' . $this->tonnes($emissions['excluded']['n2o_tonnes']) . ' tCO2e';
        }
        $excluded[] = 'purchased electricity (Scope 2, FAQ Q7)';
        $parts[] = 'Excluded as outside the Abu Dhabi MRV scope: ' . implode(', ', $excluded) . '.';

        if ($emissions['unsplit_tonnes'] > 0) {
            $parts[] = $this->tonnes($emissions['unsplit_tonnes']) . ' tCO2e comes from factors without a per-gas '
                . 'split and is counted wholly as CO2, which slightly overstates the total.';
        }
        if ($emissions['prorated']) {
            $parts[] = 'Measurement periods crossing 1 January were split between years by number of days.';
        }

        return implode(' ', $parts);
    }

    public function facilityName(EadFacility $facility): string
    {
        return $facility->facility_name ?: ($facility->location->name ?? 'The facility');
    }

    private function tonnes(float $tonnes): string
    {
        return number_format($tonnes, $tonnes >= 100 ? 1 : 2);
    }
}
