<?php

namespace Database\Seeders;

use App\Models\BillUpload;
use App\Models\Company;
use App\Models\Consultant;
use App\Models\EadFacility;
use App\Models\EadTemplateUpload;
use App\Models\EmissionFactor;
use App\Models\EmissionSourceMaster;
use App\Models\Location;
use App\Models\MeasurementData;
use App\Models\User;
use App\Services\Bills\BillEmissionCalculator;
use App\Services\Bills\BillEmissionsWriter;
use App\Services\ConsultantAccountService;
use App\Services\ConsultantAgencyClientService;
use App\Services\ConsultantAgencySubscriptionService;
use App\Services\Ead\EadApprovalService;
use App\Services\Ead\EadEmissionsService;
use App\Services\Ead\EadFacilityService;
use App\Services\EmissionCalculationService;
use App\Services\MeasurementService;
use App\Support\Ead\EadTemplateLayout;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\GuardsProduction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * One consultant and two Abu Dhabi clients for recording the EAD MRV walkthrough.
 * Every name, licence and invoice is made up and labelled (Demo) or SAMPLE.
 *
 * Al Dhafra Steel Fabrication: below the threshold. Mussafah runs on invoiced
 * diesel and LPG, with one forklift entry that has no document, and is ready to
 * send for approval; Al Ain runs on electricity only and is already approved;
 * the Dubai office shows that sites outside Abu Dhabi are left out.
 *
 * Ruwais Power & Water: above the threshold, so the full monitoring plan
 * applies. Diesel invoices for July to September are missing (a data gap), LPG
 * is de minimis, two facility details are blank and the full MRV is not saved.
 *
 * Invoices go through the real bill calculator and writer, skipping only the AI
 * read, so the entries carry their PDFs as evidence like uploaded ones do. One
 * more invoice is left out for uploading live:
 * storage/app/private/ead-demo/upload-live-diesel-invoice.pdf.
 *
 * The EAD template is confidential and not in the repository. Set
 * EAD_DEMO_TEMPLATE to a local copy to give Al Dhafra a template and the Al Ain
 * approval; without it both are skipped.
 *
 * Login: consultant eaddemo@menetzero.demo / EadDemo2026!
 * Run: php artisan db:seed --class=EadVideoDemoSeeder (refuses on production)
 */
class EadVideoDemoSeeder extends Seeder
{
    use GuardsProduction;

    public const EMAIL = 'eaddemo@menetzero.demo';
    public const PASSWORD = 'EadDemo2026!';

    private const SUPPLIER = 'Desert Fuel Supplies (Demo)';
    private const GAS_SUPPLIER = 'Western Gas Distribution (Demo)';

    private User $user;
    private int $year;
    private int $invoiceNo = 4100;

    public function __construct(
        private readonly BillEmissionCalculator $calculator,
        private readonly BillEmissionsWriter $writer,
        private readonly EmissionCalculationService $emissionCalculator,
        private readonly MeasurementService $measurements,
    ) {}

    public function run(): void
    {
        if ($this->refuseOnProduction()) {
            return;
        }

        if (Consultant::where('email', self::EMAIL)->exists()) {
            $this->command?->error('The EAD demo is already seeded. Start from a fresh local database to seed it again.');

            return;
        }

        // The reporting year still open: until 31 March EAD wants last year, after it this one.
        $this->year = (int) env('EAD_DEMO_YEAR', now()->month <= 3 ? now()->year - 1 : now()->year);

        // Nothing seeded here may email anyone; the live approval in the video does that.
        Mail::fake();

        [$consultantOrg, $subscription] = $this->consultant();
        $clients = app(ConsultantAgencyClientService::class);

        $dhafra = $this->client($clients, $consultantOrg, $subscription, [
            'name' => 'Al Dhafra Steel Fabrication (Demo)',
            'display' => 'Al Dhafra Steel (Demo)',
            'sector' => 'Manufacturing',
            'industry' => 'Structural steel fabrication',
            'license_no' => 'CN-DEMO-118204',
            'contact' => 'Khalid Al Mansoori',
        ]);
        $ruwais = $this->client($clients, $consultantOrg, $subscription, [
            'name' => 'Ruwais Power & Water (Demo)',
            'display' => 'Ruwais Power & Water (Demo)',
            'sector' => 'Utilities',
            'industry' => 'Power and desalination',
            'license_no' => 'CN-DEMO-207731',
            'contact' => 'Aisha Al Hammadi',
        ]);

        $this->seedDhafra($dhafra);
        $this->seedRuwais($ruwais);
        $spare = $this->spareInvoice();

        $this->command?->newLine();
        $this->command?->info('EAD video demo seeded for ' . $this->year . '.');
        $this->command?->line('  Consultant login: ' . self::EMAIL . ' / ' . self::PASSWORD);
        $this->command?->line('  Invoice to upload live: ' . Str::after(Storage::disk('local')->path($spare), base_path() . '/'));
    }

    /** @return array{0: Company, 1: \App\Models\ConsultantSubscription} */
    private function consultant(): array
    {
        $consultant = Consultant::create([
            'name' => 'Sara Haddad (Demo)',
            'email' => self::EMAIL,
            'password' => Hash::make(self::PASSWORD),
            'phone' => '+971500000101',
            'company_name' => 'Gulf Climate Advisory (Demo)',
            'trade_license_number' => 'DEMO-TL-EAD-01',
            'bio' => 'Demo consultancy for the EAD Facility MRV walkthrough. Not a real firm.',
            'emirates' => ['abu_dhabi'],
            'languages' => ['en', 'ar'],
            'specialties' => ['ghg_protocol'],
            'experience_years' => 9,
            'status' => 'draft',
            'is_active' => true,
        ]);

        ['user' => $user, 'company' => $org] = app(ConsultantAccountService::class)->ensureLinked($consultant);
        $this->user = $user;

        $subscriptions = app(ConsultantAgencySubscriptionService::class);
        $subscriptions->ensureFreeTrialSubscription($org);
        $subscription = $subscriptions->grantDepthSubscription($org, 'consultant_carbon', 2, $this->year, [
            'managed_client_package_code' => 'client_carbon',
            'client_package_code' => 'client_carbon',
            'provision_note' => 'EAD video demo',
            'seeded_by' => 'EadVideoDemoSeeder',
        ]);

        return [$org, $subscription];
    }

    private function client(ConsultantAgencyClientService $clients, Company $org, $subscription, array $firm): Company
    {
        $company = $clients->create($org, [
            'name' => $firm['name'],
            'display_name' => $firm['display'],
            'primary_reporting_year' => $this->year,
            'consultant_subscription_id' => $subscription->id,
            'country' => 'United Arab Emirates',
            'emirate' => 'Abu Dhabi',
            'sector' => $firm['sector'],
            'industry' => $firm['industry'],
            'contact_person' => $firm['contact'],
            'description' => 'Fictional company for the EAD MRV demo.',
        ])->managedCompany;

        $company->update(['license_no' => $firm['license_no'], 'phone' => '+971 2 000 0000']);

        return $company->fresh();
    }

    // --- Al Dhafra Steel Fabrication: below the threshold ----------------------

    private function seedDhafra(Company $company): void
    {
        $mussafah = $this->location($company, 'Mussafah Fabrication Yard', 'Plot M-26, Mussafah Industrial Area', 'Mussafah', 'Factory', true);
        $alAin = $this->location($company, 'Al Ain Steel Stockyard', 'Al Ain Industrial Area, Sanaiya', 'Al Ain', 'Warehouse');
        $dubai = $this->location($company, 'Dubai Sales Office', 'Office 704, Al Quoz', 'Dubai', 'Office');

        // Generators: monthly invoices to October. November's is the one uploaded live.
        foreach (range(1, 10) as $month) {
            [$from, $to] = $this->month($month);
            $this->invoice($mussafah, 'diesel', 16000 + ($month % 3) * 450, 'litres', $from, $to,
                'Diesel EN590 delivered to site tanks (generators)', 2.85);
        }
        foreach ([1, 2, 3] as $quarter) {
            $this->invoice($mussafah, 'lpg', 12000, 'litres', $this->month($quarter * 3 - 2)[0], $this->month($quarter * 3)[1],
                'LPG bulk refills (cutting and pre-heating)', 2.10);
        }
        // Forklifts are fuelled from the same tank; nobody kept the issue log, so no document.
        $this->manualFuel($mussafah, 'vehicle', 'Diesel', 40000, 'litres', 'Forklift fuel drawn from site tank, January to October (meter log not kept).');

        $this->electricity($alAin, 412000, 'Stockyard cranes, lighting and offices. Annual total from the utility account.');
        $this->electricity($dubai, 96000, 'Office electricity, annual total.');

        $this->facility($mussafah, [
            'facility_name' => 'Al Dhafra Steel Fabrication - Mussafah Yard (Demo)',
            'economic_licence_no' => 'CN-DEMO-118204',
            'environmental_permit_no' => 'EAD-EP-DEMO-0442',
            'facility_address' => 'Plot M-26, Mussafah Industrial Area, Abu Dhabi',
            'coordinates' => '24.3486, 54.5021',
            'description' => 'Structural steel fabrication: cutting, welding, blasting and painting of steel sections. '
                . 'Site power from two 500 kVA diesel generators; LPG for cutting and pre-heating; diesel forklifts.',
            'covered_sector' => 'industry',
            'operational_status' => 'operating',
            'operations_started_on' => '2014-03-01',
            'business_sector' => 'Energy',
            'primary_activity' => 'Combustion of fuels',
            'methane_occurs' => false,
            'products' => [[
                'category' => 'Other', 'process' => 'Fabricated structural steel', 'capacity' => 18000,
                'capacity_unit' => 't', 'actual' => 11200, 'actual_unit' => 't',
                'energy_emissions' => true, 'process_emissions' => false,
            ]],
            'primary_contact' => $this->contact('Mr', 'Khalid', 'Al Mansoori (Demo)', 'HSE Manager', '+971 50 000 0111', 'khalid.demo@example.com'),
            'alternative_contact' => $this->contact('Ms', 'Reem', 'Saeed (Demo)', 'Operations Engineer', '+971 50 000 0112', 'reem.demo@example.com'),
        ]);

        $alAinFacility = $this->facility($alAin, [
            'facility_name' => 'Al Dhafra Steel Fabrication - Al Ain Stockyard (Demo)',
            'economic_licence_no' => 'CN-DEMO-118204',
            'environmental_permit_no' => 'EAD-EP-DEMO-0517',
            'facility_address' => 'Sanaiya, Al Ain Industrial Area, Abu Dhabi',
            'coordinates' => '24.2075, 55.7447',
            'description' => 'Steel stockyard: storage and dispatch of steel sections and plate. Electric overhead cranes; no fuel is burned on site.',
            'covered_sector' => 'industry',
            'operational_status' => 'fully_electric',
            'operations_started_on' => '2019-09-01',
            'business_sector' => 'Energy',
            'primary_activity' => 'Other',
            'methane_occurs' => false,
            'electric_explanation' => 'All equipment runs on grid electricity from the Al Ain distribution network: two electric overhead cranes, '
                . 'electric forklifts charged on site, lighting and the site office. There are no generators, boilers or fuel tanks.',
            'primary_contact' => $this->contact('Mr', 'Khalid', 'Al Mansoori (Demo)', 'HSE Manager', '+971 50 000 0111', 'khalid.demo@example.com'),
        ]);

        $template = $this->template($company);
        if ($template) {
            $this->approved($alAinFacility, $alAin, $template);
        }
    }

    // --- Ruwais Power & Water: above the threshold -----------------------------

    private function seedRuwais(Company $company): void
    {
        $ruwais = $this->location($company, 'Ruwais Power & Desalination Plant', 'Plot 14, Ruwais Industrial City', 'Ruwais', 'Factory', true);

        // Gas turbines: monthly gas statements.
        foreach (range(1, 12) as $month) {
            [$from, $to] = $this->month($month);
            if ($to->isAfter(now())) {
                break;
            }
            $this->invoice($ruwais, 'natural_gas', 6900000 + ($month % 4) * 85000, 'm3', $from, $to,
                'Pipeline natural gas to gas turbines GT-1 and GT-2', 0.95, self::GAS_SUPPLIER);
        }
        // Black-start and fire-pump diesel. July to September invoices were never received.
        foreach (range(1, 12) as $month) {
            [$from, $to] = $this->month($month);
            if (in_array($month, [7, 8, 9], true) || $to->isAfter(now())) {
                continue;
            }
            $this->invoice($ruwais, 'diesel', 290000 + ($month % 2) * 12000, 'litres', $from, $to,
                'Diesel EN590 for black-start generators and fire pumps', 2.85);
        }
        foreach ([1, 2, 3] as $quarter) {
            $this->invoice($ruwais, 'lpg', 40000, 'litres', $this->month($quarter * 3 - 2)[0], $this->month($quarter * 3)[1],
                'LPG for workshop and staff canteen', 2.10);
        }

        // The year before, typed in from the plant's monthly reports.
        foreach (range(1, 12) as $month) {
            $this->manualFuel($ruwais, 'natural-gas', 'Natural gas', 6750000 + ($month % 3) * 60000, 'cubic metres',
                'Monthly plant report, gas turbine fuel.', $this->year - 1);
        }
        $this->manualFuel($ruwais, 'fuel', 'Diesel (100% mineral diesel)', 3350000, 'litres', 'Annual diesel, black-start and fire pumps.', $this->year - 1);

        // Permit number and coordinates are left blank on purpose: the checklist shows them.
        $this->facility($ruwais, [
            'facility_name' => 'Ruwais Power & Water - Independent Power and Desalination Plant (Demo)',
            'economic_licence_no' => 'CN-DEMO-207731',
            'facility_address' => 'Plot 14, Ruwais Industrial City, Al Dhafra Region, Abu Dhabi',
            'description' => 'Combined-cycle power and desalination plant: two gas turbines with heat recovery steam generators '
                . 'supplying power and multi-stage flash desalination. Diesel for black-start generators and fire pumps; LPG in the workshop and canteen.',
            'covered_sector' => 'power',
            'operational_status' => 'operating',
            'operations_started_on' => '2009-06-01',
            'business_sector' => 'Energy',
            'primary_activity' => 'Combustion of fuels',
            'methane_occurs' => true,
            'products' => [
                ['category' => 'Other', 'process' => 'Electricity exported to the grid', 'capacity' => 420000,
                    'capacity_unit' => 'MWh', 'actual' => 351000, 'actual_unit' => 'MWh', 'energy_emissions' => true, 'process_emissions' => false],
                ['category' => 'Other', 'process' => 'Desalinated water', 'capacity' => 21000000,
                    'capacity_unit' => 'm3', 'actual' => 17400000, 'actual_unit' => 'm3', 'energy_emissions' => true, 'process_emissions' => false],
            ],
            'primary_contact' => $this->contact('Ms', 'Aisha', 'Al Hammadi (Demo)', 'Environment Lead', '+971 50 000 0221', 'aisha.demo@example.com'),
            'alternative_contact' => $this->contact('Mr', 'Omar', 'Farouk (Demo)', 'Plant Chemist', '+971 50 000 0222', 'omar.demo@example.com'),
        ]);
    }

    // --- Building blocks --------------------------------------------------------

    private function location(Company $company, string $name, string $address, string $city, string $type, bool $headOffice = false): Location
    {
        return Location::create([
            'company_id' => $company->id,
            'name' => $name,
            'address' => $address,
            'city' => $city,
            'country' => 'United Arab Emirates',
            'location_type' => $type,
            'is_head_office' => $headOffice,
            'is_active' => true,
            'staff_count' => 40,
            'staff_work_from_home' => false,
            'work_from_home_percentage' => 0,
            'receives_utility_bills' => true,
            'pays_electricity_proportion' => false,
            'shared_building_services' => false,
            'fiscal_year_start' => 'January',
            'reporting_period' => $this->year,
            'measurement_frequency' => 'Annually',
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function month(int $month): array
    {
        $start = CarbonImmutable::create($this->year, $month, 1);

        return [$start, $start->endOfMonth()->startOfDay()];
    }

    private function contact(string $title, string $first, string $surname, string $job, string $phone, string $email): array
    {
        return ['title' => $title, 'first_name' => $first, 'surname' => $surname, 'job_title' => $job,
            'organisation' => null, 'phone' => $phone, 'email' => $email];
    }

    /**
     * A fictional invoice PDF, read as the AI would have read it, approved and
     * saved through the same writer an uploaded bill uses.
     */
    private function invoice(Location $location, string $category, float $quantity, string $unit, CarbonImmutable $from, CarbonImmutable $to, string $description, float $price, string $supplier = self::SUPPLIER): void
    {
        $bill = $this->billData($location, $category, $quantity, $unit, $from, $to, $description, $price, $supplier);
        $pdf = $this->pdf($bill, $unit === 'm3' ? 'm³' : 'L');

        $path = 'bills/' . now()->format('Y/m') . '/' . Str::uuid() . '.pdf';
        Storage::disk('local')->put($path, $pdf);

        $upload = BillUpload::create([
            'company_id' => $location->company_id,
            'user_id' => $this->user->id,
            'location_id' => $location->id,
            'fiscal_year' => $this->year,
            'original_name' => Str::slug($supplier) . '-' . $bill['invoice_number'] . '.pdf',
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($pdf),
            'sha256' => hash('sha256', $pdf),
            'uploaded_by' => $this->user->name,
            'status' => BillUpload::STATUS_APPROVED,
            'extraction' => $bill,
            'calculation' => $this->calculator->calculate($bill),
            'model' => 'demo-seed',
            'extracted_at' => $to->addDays(3),
            'reviewer_name' => $this->user->name,
            'reviewed_at' => $to->addDays(4),
        ]);

        $this->writer->save($upload, $location, $this->year, $this->user->id);
    }

    private function billData(Location $location, string $category, float $quantity, string $unit, CarbonImmutable $from, CarbonImmutable $to, string $description, float $price, string $supplier): array
    {
        $amount = round($quantity * $price, 2);
        $vat = round($amount * 0.05, 2);

        return [
            'document_type' => $category === 'natural_gas' ? 'gas_bill' : 'fuel_invoice',
            'supplier_name' => $supplier,
            'supplier_emirate' => 'Abu Dhabi',
            'customer_name' => $location->company->name,
            'service_address' => $location->address . ', ' . $location->city,
            'account_number' => 'DEMO-' . str_pad((string) $location->id, 5, '0', STR_PAD_LEFT),
            'premise_number' => '',
            'invoice_number' => 'INV-' . $this->year . '-' . $this->invoiceNo++,
            'issue_date' => $to->addDays(2)->toDateString(),
            'period_start' => $from->toDateString(),
            'period_end' => $to->toDateString(),
            'currency' => 'AED',
            'total_amount' => round($amount + $vat, 2),
            'vat_amount' => $vat,
            'lines' => [[
                'category' => $category,
                'description' => $description,
                'quantity' => $quantity,
                'unit' => $unit,
                'unit_as_printed' => $unit === 'm3' ? 'm³' : 'Litres',
                'meter_number' => '',
                'previous_reading' => null,
                'current_reading' => null,
                'is_estimated_reading' => false,
                'amount' => $amount,
                'confidence' => 'high',
            ]],
            'warnings' => [],
            'overall_confidence' => 'high',
        ];
    }

    private function pdf(array $bill, string $unitLabel): string
    {
        $e = fn ($v) => e((string) $v);
        $line = $bill['lines'][0];
        $net = number_format($line['amount'], 2);
        $html = '<html><head><style>
            body{font-family:Helvetica,sans-serif;font-size:11px;color:#222;margin:30px}
            h1{font-size:20px;margin:0;color:#7a4b00}.muted{color:#666}
            table{width:100%;border-collapse:collapse;margin-top:14px}
            th,td{border:1px solid #bbb;padding:6px;text-align:left}th{background:#f3eee6}
            .stamp{position:absolute;top:260px;left:70px;font-size:54px;color:rgba(200,0,0,0.18);transform:rotate(-24deg);font-weight:bold}
            .r{text-align:right}
        </style></head><body>
        <div class="stamp">SAMPLE - FICTIONAL</div>
        <h1>' . $e($bill['supplier_name']) . '</h1>
        <div class="muted">Fictional supplier for a software demonstration. Not a real company or a real invoice.</div>
        <table><tr><td><b>Tax invoice</b><br>No. ' . $e($bill['invoice_number']) . '<br>Date: ' . $e($bill['issue_date']) . '</td>
        <td><b>Bill to</b><br>' . $e($bill['customer_name']) . '<br>' . $e($bill['service_address']) . '<br>Account ' . $e($bill['account_number']) . '</td></tr></table>
        <p>Supply period: <b>' . $e($bill['period_start']) . '</b> to <b>' . $e($bill['period_end']) . '</b></p>
        <table><tr><th>Description</th><th class="r">Quantity</th><th>Unit</th><th class="r">Amount (AED)</th></tr>
        <tr><td>' . $e($line['description']) . '</td><td class="r">' . number_format($line['quantity'], 0) . '</td><td>' . $e($unitLabel) . '</td><td class="r">' . $net . '</td></tr>
        <tr><td colspan="3" class="r">VAT 5%</td><td class="r">' . number_format($bill['vat_amount'], 2) . '</td></tr>
        <tr><td colspan="3" class="r"><b>Total</b></td><td class="r"><b>' . number_format($bill['total_amount'], 2) . '</b></td></tr></table>
        <p class="muted">SAMPLE - fictional document generated for the MENetZero EAD MRV demo.</p>
        </body></html>';

        return Pdf::loadHTML($html)->setPaper('a4')->output();
    }

    /** The invoice left out on purpose, for uploading in the video. */
    private function spareInvoice(): string
    {
        $location = Location::where('name', 'Mussafah Fabrication Yard')->whereHas('company', fn ($q) => $q->where('name', 'like', 'Al Dhafra%(Demo)'))->firstOrFail();
        [$from, $to] = $this->month(11);
        $bill = $this->billData($location, 'diesel', 16300, 'litres', $from, $to, 'Diesel EN590 delivered to site tanks (generators)', 2.85, self::SUPPLIER);
        $path = 'ead-demo/upload-live-diesel-invoice.pdf';
        Storage::disk('local')->put($path, $this->pdf($bill, 'L'));

        return $path;
    }

    /** A typed-in entry with no document, calculated with the factor the form would use. */
    private function manualFuel(Location $location, string $slug, string $fuelType, float $quantity, string $unit, string $note, ?int $year = null): void
    {
        $year ??= $this->year;
        $source = EmissionSourceMaster::where('quick_input_slug', $slug)->where('is_active', true)->firstOrFail();
        $factor = EmissionFactor::where('emission_source_id', $source->id)
            ->where('is_active', true)
            ->where('fuel_type', 'like', $fuelType . '%')
            ->where('unit', $unit)
            ->orderByDesc('is_default')
            ->first();
        if (!$factor) {
            $this->command?->warn("No {$fuelType} factor per {$unit} for {$source->name}; entry skipped.");

            return;
        }

        $this->entry($location, $year, $source, $factor, $quantity, $note);
    }

    private function electricity(Location $location, float $kwh, string $note): void
    {
        $result = $this->calculator->calculate([
            'supplier_emirate' => app(\App\Services\GridRegionResolver::class)->emirateFor($location),
            'period_end' => "{$this->year}-12-31",
            'lines' => [['category' => 'electricity', 'quantity' => $kwh, 'unit' => 'kWh', 'description' => $note]],
        ]);
        $line = BillEmissionsWriter::savableLines($result)[0] ?? null;
        if (!$line) {
            $this->command?->warn("No electricity factor for {$location->name}; entry skipped.");

            return;
        }

        $source = EmissionSourceMaster::where('quick_input_slug', 'electricity')->where('is_active', true)->firstOrFail();
        $this->entry($location, $this->year, $source, EmissionFactor::findOrFail($line['factor']['id']), $kwh, $note);
    }

    private function entry(Location $location, int $year, EmissionSourceMaster $source, EmissionFactor $factor, float $quantity, string $note): void
    {
        $measurement = $this->measurements->getOrCreateMeasurement($location->id, $year, $this->user->id);
        $calc = $this->emissionCalculator->calculateCO2e($quantity, $factor, $factor->unit);
        $gas = fn (string $key) => isset($calc[$key]) && is_numeric($calc[$key]) ? $calc[$key] : null;

        MeasurementData::create([
            'measurement_id' => $measurement->id,
            'emission_source_id' => $source->id,
            'field_name' => 'quick_input',
            'field_value' => (string) $quantity,
            'quantity' => $quantity,
            'unit' => $factor->unit,
            'calculated_co2e' => $calc['co2e'],
            'co2_emissions' => $gas('co2'),
            'ch4_emissions' => $gas('ch4'),
            'n2o_emissions' => $gas('n2o'),
            'scope' => $source->scope,
            'scope2_method' => $source->scope === 'Scope 2' ? 'location' : null,
            'entry_date' => "{$year}-12-31",
            'emission_factor_id' => $factor->id,
            'gwp_version_used' => $factor->gwp_version ?? 'AR6',
            'calculation_method' => $factor->calculation_method,
            'fuel_type' => $factor->fuel_type,
            'notes' => $note,
            'created_by' => $this->user->id,
        ]);

        $this->measurements->updateMeasurementTotals($measurement->id);
    }

    private function facility(Location $location, array $details): EadFacility
    {
        return EadFacility::create(['company_id' => $location->company_id, 'location_id' => $location->id] + $details)
            ->setRelation('location', $location->load('company'));
    }

    private function template(Company $company): ?EadTemplateUpload
    {
        $file = env('EAD_DEMO_TEMPLATE');
        if (!$file || !is_file($file)) {
            $this->command?->warn('EAD_DEMO_TEMPLATE not set: no template for Al Dhafra and no Al Ain approval. Upload the template in the app instead.');

            return null;
        }

        $bytes = file_get_contents($file);
        $check = EadTemplateLayout::inspect($bytes);
        if (!$check['ok']) {
            $this->command?->warn('EAD_DEMO_TEMPLATE is not the EAD template layout: ' . implode(' ', $check['errors']));

            return null;
        }

        $path = "ead-templates/{$company->id}/" . Str::uuid() . '.xlsx';
        Storage::disk('local')->put($path, $bytes);

        return EadTemplateUpload::create([
            'company_id' => $company->id,
            'uploaded_by' => $this->user->id,
            'disk' => 'local',
            'path' => $path,
            'original_name' => basename($file),
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ]);
    }

    /** Sent and approved a week ago, through the same service the button uses. */
    private function approved(EadFacility $facility, Location $location, EadTemplateUpload $template): void
    {
        $facility = app(EadFacilityService::class)->facilityFor($location->fresh('company'));
        $emissions = app(EadEmissionsService::class)->forLocation($location, $this->year);

        $result = app(EadApprovalService::class)->request($facility, $location, $emissions, $template, [
            'name' => 'Khalid Al Mansoori (Demo)',
            'email' => 'khalid.demo@example.com',
            'job_title' => 'HSE Manager',
        ], $this->user->id, $this->user->name);

        $approval = $result['approval'];
        app(EadApprovalService::class)->decide($approval, true, 'Khalid Al Mansoori (Demo)', 'Checked against the stockyard meter readings.', '127.0.0.1', 'Demo seed');
        $approval->forceFill([
            'created_at' => now()->subDays(8),
            'decided_at' => now()->subDays(7),
        ])->save();
    }
}
