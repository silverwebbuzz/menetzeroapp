<?php

namespace Tests\Feature;

use App\Http\Controllers\EadMrvController;
use App\Models\Company;
use App\Models\EadTemplateUpload;
use App\Models\Location;
use App\Models\User;
use App\Services\Ead\EadBoardService;
use App\Services\Ead\EadEmissionsService;
use App\Services\Ead\EadEvidenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeEadTemplate;
use Tests\TestCase;
use ZipArchive;

/**
 * Fuel invoices as EAD evidence: which counted entries are backed by a
 * document, invoices placed in the year by their own billing period, and the
 * evidence pack an operator keeps for EAD and a verifier.
 */
class EadEvidenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        DB::table('emission_sources_master')->insert([
            ['id' => 54, 'name' => 'Diesel', 'description' => '', 'scope' => 'Scope 1', 'subcategory' => null, 'quick_input_slug' => 'diesel', 'is_quick_input' => 1, 'emission_type' => 'combustion'],
        ]);
        DB::table('emission_factors')->insert([
            'id' => 77, 'emission_source_id' => 54, 'factor_value' => 1, 'unit' => 'litres', 'region' => 'UAE',
            'is_active' => 1, 'is_default' => 1, 'source_standard' => 'DEFRA', 'source_reference' => 'DESNZ 2025 diesel',
        ]);
        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Gulf Metals LLC', 'slug' => 'gulf', 'email' => 'g@example.test', 'emirate' => 'Abu Dhabi', 'company_type' => 'client'],
            ['id' => 9, 'name' => 'Tatweer Consulting', 'slug' => 'tatweer', 'email' => 't@example.test', 'emirate' => 'Abu Dhabi', 'company_type' => 'consultant'],
        ]);
        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'Mussafah plant', 'city' => 'Mussafah', 'is_active' => 1],
        ]);
        foreach ([[100, '2026-01-01', '2026-12-31', 2026], [101, '2027-01-01', '2027-12-31', 2027]] as [$id, $start, $end, $fy]) {
            DB::table('measurements')->insert([
                'id' => $id, 'location_id' => 11, 'period_start' => $start, 'period_end' => $end,
                'frequency' => 'annually', 'fiscal_year' => $fy, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
            ]);
        }

        DB::table('bill_uploads')->insert([
            'id' => 500, 'company_id' => 1, 'location_id' => 11, 'original_name' => 'Fuel invoice.pdf', 'disk' => 'local',
            'path' => 'bills/500.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10, 'sha256' => str_repeat('b', 64),
            'status' => 'approved',
            'extraction' => json_encode(['supplier_name' => '=HYPERLINK("http://x")', 'invoice_number' => 'INV-77']),
            'reviewed_data' => json_encode(['supplier_name' => 'ADNOC Distribution', 'invoice_number' => 'INV-77']),
        ]);

        Storage::disk('local')->put('measurement-documents/1/invoice.pdf', '%PDF invoice');
        Storage::disk('local')->put('measurement-documents/2/other.pdf', '%PDF other company');

        // A December-January invoice saved into FY 2027: half of it belongs to 2026.
        $this->entry(1, 101, 1000, 2675, '2027-01-31', [['filename' => 'Fuel invoice.pdf', 'path' => 'measurement-documents/1/invoice.pdf']],
            ['import_source' => 'bill_upload', 'bill_upload_id' => 500, 'period_start' => '2026-12-01', 'period_end' => '2027-01-31']);
        // Typed, no document.
        $this->entry(2, 100, 1870, 5000, '2026-06-30');
        // Points into another company's folder: not evidence for this one.
        $this->entry(3, 100, 374, 1000, '2026-08-31', [['filename' => 'x.pdf', 'path' => 'measurement-documents/2/other.pdf']]);

        DB::table('users')->insert(['id' => 999, 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'x']);

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function entry(int $id, int $measurement, float $litres, float $kg, string $date, array $docs = [], array $extra = []): void
    {
        DB::table('measurement_data')->insert([
            'id' => $id, 'measurement_id' => $measurement, 'emission_source_id' => 54, 'scope' => 'Scope 1', 'field_name' => 'quick_input',
            'quantity' => $litres, 'unit' => 'litres', 'fuel_type' => 'Diesel', 'calculated_co2e' => $kg, 'emission_factor_id' => 77,
            'entry_date' => $date,
            'supporting_docs' => $docs ? json_encode($docs) : null,
            'additional_data' => $extra ? json_encode($extra) : null,
        ]);
    }

    private function actAs(): void
    {
        $user = new class extends User {
            public function getActiveCompany()
            {
                return Company::find(1);
            }

            public function isCompanyAdmin($companyId = null)
            {
                return true;
            }

            public function isAdmin()
            {
                return false;
            }

            public function hasModulePermission($module, $action, $companyId = null)
            {
                return true;
            }
        };
        $user->id = 999;
        $user->name = 'Owner';
        $this->actingAs($user);
    }

    public function test_an_invoice_counts_in_the_year_its_own_billing_period_falls_in(): void
    {
        $emissions = app(EadEmissionsService::class);

        // 31 of the invoice's 62 days are in 2026, though it was saved into FY 2027.
        $this->assertEqualsWithDelta(1.3375 + 5 + 1, $emissions->forLocation(Location::find(11), 2026)['total_tonnes'], 0.0001);
        $this->assertEqualsWithDelta(1.3375, $emissions->forLocation(Location::find(11), 2027)['total_tonnes'], 0.0001);
    }

    public function test_coverage_is_weighted_by_tonnes_and_counts_only_reachable_files(): void
    {
        $evidence = app(EadEvidenceService::class)->forLocation(Location::find(11), 2026);

        $this->assertSame(['entries' => 3, 'with_document' => 1, 'missing' => 2, 'from_bill' => 1, 'warnings' => 2], $evidence['counts']);
        $this->assertSame(round(1337.5 / 7337.5 * 100, 1), $evidence['coverage_percent']);

        // In date order.
        [$typed, $foreign, $invoice] = $evidence['entries'];
        $this->assertSame([2, 3, 1], [$typed['id'], $foreign['id'], $invoice['id']]);

        $this->assertSame('ADNOC Distribution', $invoice['supplier']);
        $this->assertSame('INV-77', $invoice['invoice_number']);
        $this->assertTrue($invoice['from_bill']);
        $this->assertSame('2026-12-01 to 2027-01-31', $invoice['period']);
        $this->assertSame(1.3375, $invoice['tonnes']);
        $this->assertSame(['Invoice period runs outside 2026; 50% of it is counted in 2026.'], $invoice['warnings']);
        $this->assertSame('Fuel invoice.pdf', $invoice['documents'][0]['filename']);

        $this->assertSame([], $typed['documents']);
        $this->assertSame([], $typed['warnings']);
        $this->assertSame([], $foreign['documents']);
        $this->assertSame(['The attached file x.pdf can no longer be found; attach it again.'], $foreign['warnings']);
    }

    public function test_evidence_pack_holds_the_workbook_the_invoices_and_an_index(): void
    {
        $this->actAs();
        Storage::disk('local')->put('ead-templates/1/t.xlsx', FakeEadTemplate::bytes());
        EadTemplateUpload::create([
            'company_id' => 1, 'disk' => 'local', 'path' => 'ead-templates/1/t.xlsx', 'original_name' => 'MRV v8.xlsx',
            'size_bytes' => 1, 'sha256' => str_repeat('a', 64),
        ]);

        $response = app()->call([app(EadMrvController::class), 'evidencePack'], [
            'request' => new Request(['year' => 2026]),
            'location' => Location::find(11),
        ]);

        $this->assertStringContainsString('EAD-MRV-2026-mussafah-plant-evidence.zip', $response->headers->get('Content-Disposition'));

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($response->getFile()->getPathname()) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);
        $this->assertSame(['EAD-MRV-2026-mussafah-plant.xlsx', 'README.txt', 'evidence/1-1-fuel-invoice.pdf', 'index.csv'], $names);
        $this->assertSame('%PDF invoice', $zip->getFromName('evidence/1-1-fuel-invoice.pdf'));

        $csv = $zip->getFromName('index.csv');
        $this->assertStringContainsString('INV-77', $csv);
        $this->assertStringContainsString('evidence/1-1-fuel-invoice.pdf', $csv);
        $this->assertSame(2, substr_count($csv, 'NO DOCUMENT'));
        $this->assertStringContainsString('Upload bill', $csv);

        $readme = $zip->getFromName('README.txt');
        $this->assertStringContainsString('Entries counted: 3. With a document: 1. Without: 2.', $readme);
        $this->assertStringContainsString('five years', $readme);
        $zip->close();
    }

    public function test_csv_neutralises_formulas_from_bill_text(): void
    {
        DB::table('bill_uploads')->where('id', 500)->update(['reviewed_data' => null]);
        $this->actAs();

        $response = app()->call([app(EadMrvController::class), 'evidencePack'], [
            'request' => new Request(['year' => 2026]),
            'location' => Location::find(11),
        ]);

        $zip = new ZipArchive();
        $zip->open($response->getFile()->getPathname());
        $csv = $zip->getFromName('index.csv');
        $zip->close();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        // No template uploaded: the pack still comes, and says why the workbook is absent.
        $this->assertStringNotContainsString('.xlsx', $csv);
    }

    public function test_facility_page_and_board_show_evidence(): void
    {
        $this->actAs();
        $html = app(EadMrvController::class)->edit(new Request(['year' => 2026]), Location::find(11))->render();

        $this->assertStringContainsString('18.2% of tonnes backed by a document', $html);
        $this->assertStringContainsString('Download evidence pack (.zip)', $html);
        $this->assertStringContainsString('Inv. INV-77', $html);
        $this->assertStringContainsString('No document', $html);
        $this->assertStringContainsString(route('quick-input.documents.download', ['id' => 1, 'index' => 0]), $html);

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('consultant_client_engagements')->insert([
            'id' => 1, 'consultant_company_id' => 9, 'managed_company_id' => 1, 'consultant_subscription_id' => 1,
            'primary_reporting_year' => 2026, 'status' => 'active',
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $row = app(EadBoardService::class)->forConsultant(Company::find(9), 2026)['rows']->first();
        $this->assertSame(18.2, $row['evidence_percent']);
        $this->assertSame(2, $row['evidence_missing']);
    }
}
