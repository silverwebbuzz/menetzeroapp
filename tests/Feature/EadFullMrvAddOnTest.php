<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\EadFullMrvGrantController;
use App\Http\Controllers\EadMrvController;
use App\Mail\EadVerifierAccessMail;
use App\Models\Company;
use App\Models\EadFacility;
use App\Models\EadFullMrvAddOn;
use App\Models\EadTemplateUpload;
use App\Models\EadVerifierLink;
use App\Models\Location;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Ead\EadBoardService;
use App\Services\Ead\EadFullMrvAccess;
use App\Services\Ead\EadWorkbookBuilder;
use App\Services\PaymentCompletionService;
use App\Services\PlanEntitlementService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeEadTemplate as T;
use Tests\TestCase;

/**
 * The Full MRV add-on (sheets 3d1-4J per site and year) and the verifier
 * link. At or above 25,000 t nothing leaves the platform without the add-on;
 * below it, a saved plan is left out of the workbook unless it is held.
 */
class EadFullMrvAddOnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Mail::fake();
        $this->travelTo('2027-01-10 09:00');

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('emission_sources_master')->insert([
            'id' => 54, 'name' => 'Diesel', 'description' => '', 'scope' => 'Scope 1', 'subcategory' => null,
            'quick_input_slug' => 'diesel', 'is_quick_input' => 1, 'emission_type' => 'combustion',
        ]);
        DB::table('emission_factors')->insert([
            'id' => 77, 'emission_source_id' => 54, 'factor_value' => 2.68, 'unit' => 'litres', 'region' => 'UAE',
            'is_active' => 1, 'is_default' => 1, 'source_standard' => 'DEFRA', 'source_reference' => 'DESNZ 2025 diesel',
        ]);
        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Ruwais Power LLC', 'slug' => 'rp', 'email' => 'rp@example.test', 'emirate' => 'Abu Dhabi', 'company_type' => 'client', 'consultant_id' => null, 'is_direct_client' => 1],
            ['id' => 2, 'name' => 'Managed Steel LLC', 'slug' => 'ms', 'email' => 'ms@example.test', 'emirate' => 'Abu Dhabi', 'company_type' => 'client', 'consultant_id' => 9, 'is_direct_client' => 0],
            ['id' => 9, 'name' => 'Tatweer Consulting', 'slug' => 'tatweer', 'email' => 't@example.test', 'emirate' => 'Abu Dhabi', 'company_type' => 'consultant', 'consultant_id' => null, 'is_direct_client' => 1],
        ]);
        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'Ruwais plant', 'city' => 'Ruwais', 'is_active' => 1],
            ['id' => 12, 'company_id' => 1, 'name' => 'Mussafah yard', 'city' => 'Mussafah', 'is_active' => 1],
            ['id' => 21, 'company_id' => 2, 'name' => 'Al Ain mill', 'city' => 'Al Ain', 'is_active' => 1],
        ]);
        foreach ([[100, 11, 26000000], [101, 12, 500000], [102, 21, 30000000]] as [$measurement, $location, $kg]) {
            DB::table('measurements')->insert([
                'id' => $measurement, 'location_id' => $location, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31',
                'frequency' => 'annually', 'fiscal_year' => 2026, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
            ]);
            // 26,000 t at the plant (above), 500 t at the yard (below), 30,000 t at the managed client's mill.
            DB::table('measurement_data')->insert([
                'measurement_id' => $measurement, 'emission_source_id' => 54, 'scope' => 'Scope 1', 'field_name' => 'quick_input',
                'quantity' => $kg / 2.68, 'unit' => 'litres', 'fuel_type' => 'Diesel', 'calculated_co2e' => $kg, 'emission_factor_id' => 77,
                'co2_emissions' => $kg, 'ch4_emissions' => 0, 'n2o_emissions' => 0, 'entry_date' => '2026-12-31',
            ]);
        }
        DB::table('consultant_client_engagements')->insert([
            'id' => 1, 'consultant_company_id' => 9, 'managed_company_id' => 2, 'consultant_subscription_id' => 1,
            'primary_reporting_year' => 2026, 'status' => 'active',
        ]);
        DB::table('users')->insert(['id' => 999, 'name' => 'Layla Owner', 'email' => 'layla@example.test', 'password' => 'x']);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        Storage::disk('local')->put('ead-templates/1/t.xlsx', T::bytes());
        EadTemplateUpload::create([
            'company_id' => 1, 'disk' => 'local', 'path' => 'ead-templates/1/t.xlsx', 'original_name' => 'MRV v8.xlsx',
            'size_bytes' => 1, 'sha256' => str_repeat('a', 64),
        ]);
    }

    /**
     * Runs $action as if the plan allowed Excel exports. Bound only for the
     * call: page rendering needs the real entitlement service.
     */
    private function exporting(callable $action): mixed
    {
        $mock = $this->mock(PlanEntitlementService::class);
        $mock->shouldReceive('canExport')->andReturn(['allowed' => true, 'message' => null]);

        try {
            return $action();
        } finally {
            $this->app->forgetInstance(PlanEntitlementService::class);
        }
    }

    private function facility(int $locationId = 11, array $overrides = []): EadFacility
    {
        return EadFacility::create(array_merge([
            'company_id' => Location::find($locationId)->company_id, 'location_id' => $locationId, 'facility_name' => 'Ruwais Power Plant',
            'operational_status' => 'operating', 'methane_occurs' => false,
            'primary_contact' => ['first_name' => 'Omar', 'surname' => 'Haddad', 'email' => 'omar@example.test', 'job_title' => 'HSE Manager'],
        ], $overrides));
    }

    private function actAs(int $companyId = 1): void
    {
        $user = new class extends User {
            public static int $companyId = 1;

            public function getActiveCompany()
            {
                return Company::find(static::$companyId);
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
        $user::$companyId = $companyId;
        $user->id = 999;
        $user->name = 'Layla Owner';
        $this->actingAs($user);
    }

    private function controller(): EadMrvController
    {
        return app(EadMrvController::class);
    }

    private function grant(int $locationId = 11): void
    {
        app(EadFullMrvAccess::class)->grant(Location::find($locationId), 2026, null, 'test');
    }

    /** Runs a controller action that may refuse by throwing a redirect; returns the error flashed, if any. */
    private function refusal(callable $action): ?string
    {
        try {
            $action();
        } catch (HttpResponseException) {
            // Refused with a redirect back.
        }

        return session('error');
    }

    // --- Above the threshold ----------------------------------------------

    public function test_above_the_threshold_nothing_leaves_without_full_mrv(): void
    {
        $this->facility();
        $this->actAs();
        $request = new Request(['year' => 2026]);

        $download = $this->exporting(fn () => $this->refusal(fn () => $this->controller()->download($request, Location::find(11), app(EadWorkbookBuilder::class))));
        $this->assertStringContainsString('Add Full MRV for this site and year (AED 5,000)', $download);

        session()->forget('error');
        $this->assertNotNull($this->exporting(fn () => $this->refusal(fn () => $this->controller()->evidencePack($request, Location::find(11), app(EadWorkbookBuilder::class), app(\App\Services\Ead\EadEvidencePack::class)))));

        session()->forget('error');
        $this->assertNotNull($this->refusal(fn () => $this->controller()->requestApproval(Request::create('/', 'POST', [
            'year' => 2026, 'approver_name' => 'Omar', 'approver_email' => 'omar@example.test',
        ]), Location::find(11))));
        $this->assertSame(0, DB::table('ead_approvals')->count());

        session()->forget('error');
        $this->assertNotNull($this->exporting(fn () => $this->refusal(fn () => $this->controller()->createVerifierLink(Request::create('/', 'POST', [
            'year' => 2026, 'verifier_name' => 'Vera', 'verifier_email' => 'vera@example.test', 'days' => 60,
        ]), Location::find(11)))));
        $this->assertSame(0, EadVerifierLink::count());
    }

    public function test_the_site_page_offers_full_mrv_and_hides_the_downloads(): void
    {
        $this->facility();
        $this->actAs();

        $html = $this->controller()->edit(new Request(['year' => 2026]), Location::find(11))->render();

        $this->assertStringContainsString('Full MRV needed for 2026', $html);
        $this->assertStringContainsString('Add Full MRV · AED 5,000', $html);
        $this->assertStringNotContainsString('Download EAD workbook', $html);
        $this->assertStringContainsString('Add Full MRV for this site and year first', $html);
    }

    public function test_with_the_add_on_the_workbook_downloads_with_the_full_sheets(): void
    {
        $this->facility();
        $this->grant();
        $this->actAs();

        $response = $this->exporting(fn () => $this->controller()->download(new Request(['year' => 2026]), Location::find(11), app(EadWorkbookBuilder::class)));

        $this->assertSame(200, $response->getStatusCode());
        $html = $this->controller()->edit(new Request(['year' => 2026]), Location::find(11))->render();
        $this->assertStringContainsString('Full MRV added for 2026 · Granted by MENetZero', $html);
        $this->assertStringContainsString('Download EAD workbook', $html);
    }

    // --- Below the threshold ----------------------------------------------

    public function test_below_the_threshold_a_saved_plan_stays_out_of_the_workbook_without_the_add_on(): void
    {
        $facility = $this->facility(12, ['mrv' => ['verification' => 'Checked against invoices.', 'saved_at' => '2027-01-05T10:00:00+00:00']]);
        $emissions = app(\App\Services\Ead\EadEmissionsService::class)->forLocation(Location::find(12), 2026);
        $this->assertSame('below', $emissions['status']);

        $result = app(EadWorkbookBuilder::class)->build($facility->setRelation('location', Location::find(12)), $emissions, T::bytes());
        $this->assertStringContainsString('Full MRV is not added', implode(' ', $result['warnings']));

        // The short declaration still downloads.
        $this->actAs();
        $this->assertSame(200, $this->exporting(fn () => $this->controller()->download(new Request(['year' => 2026]), Location::find(12), app(EadWorkbookBuilder::class)))->getStatusCode());

        $this->grant(12);
        $result = app(EadWorkbookBuilder::class)->build($facility->fresh()->setRelation('location', Location::find(12)), $emissions, T::bytes());
        $this->assertStringNotContainsString('Full MRV is not added', implode(' ', $result['warnings']));
    }

    // --- Buying -------------------------------------------------------------

    public function test_a_paid_transaction_adds_it_once_even_if_completed_twice(): void
    {
        $transaction = PaymentTransaction::create([
            'company_id' => 1, 'transaction_type' => EadFullMrvAccess::TRANSACTION_TYPE, 'amount' => 5000, 'currency' => 'AED',
            'status' => 'pending', 'payment_method' => 'razorpay', 'description' => 'EAD Full MRV (sheets 3d1–4J): Ruwais plant, 2026',
            'metadata' => ['transaction_type' => EadFullMrvAccess::TRANSACTION_TYPE, 'location_id' => 11, 'year' => 2026, 'as_consultant' => false],
        ]);

        app(PaymentCompletionService::class)->complete($transaction, ['razorpay_payment_id' => 'pay_1']);
        app(EadFullMrvAccess::class)->completeTransaction($transaction->fresh());

        $this->assertSame(1, EadFullMrvAddOn::count());
        $addOn = EadFullMrvAddOn::first();
        $this->assertSame(EadFullMrvAddOn::PURCHASE, $addOn->source);
        $this->assertSame(1, (int) $addOn->paid_by_company_id);
        $this->assertSame('completed', $transaction->fresh()->status);
        $this->assertTrue(app(EadFullMrvAccess::class)->allows(Location::find(11), 2026));
        $this->assertFalse(app(EadFullMrvAccess::class)->allows(Location::find(11), 2025));
    }

    public function test_it_cannot_be_bought_twice_for_the_same_site_and_year(): void
    {
        $this->grant();

        $this->expectExceptionMessage('already added');
        app(EadFullMrvAccess::class)->startPurchase(Company::find(1), Location::find(11), 2026, false, app(\App\Services\PaymentService::class));
    }

    public function test_a_managed_client_is_sent_to_its_consultant(): void
    {
        $this->facility(21);
        $this->actAs(2);

        $html = $this->controller()->edit(new Request(['year' => 2026]), Location::find(21))->render();
        $this->assertStringContainsString('Your consultant adds Full MRV', $html);
        $this->assertStringNotContainsString('Add Full MRV · AED', $html);

        $this->controller()->buyFullMrv(Request::create('/', 'POST', ['year' => 2026]), Location::find(21), app(\App\Services\PaymentService::class));
        $this->assertStringContainsString('Your consultant adds Full MRV', session('error'));
    }

    public function test_the_board_offers_it_at_the_partner_price(): void
    {
        $this->facility(21);

        $row = app(EadBoardService::class)->forConsultant(Company::find(9), 2026)['rows']->first();
        $this->assertSame('required', $row['full_mrv']['state']);
        $this->assertSame(3750, $row['full_mrv']['partner_price']);

        $this->grant(21);
        $row = app(EadBoardService::class)->forConsultant(Company::find(9), 2026)['rows']->first();
        $this->assertSame('held', $row['full_mrv']['state']);
    }

    public function test_an_admin_grant_can_be_withdrawn_but_a_paid_one_cannot(): void
    {
        $controller = app(EadFullMrvGrantController::class);
        $controller->store(Request::create('/', 'POST', ['location_id' => 11, 'year' => 2026, 'note' => 'Pilot']), Company::find(1),
            app(\App\Services\Ead\EadFacilityService::class), app(EadFullMrvAccess::class));
        $granted = EadFullMrvAddOn::firstOrFail();
        $this->assertSame('Granted: Pilot', $granted->note);

        $paid = EadFullMrvAddOn::create(['company_id' => 1, 'location_id' => 12, 'year' => 2026, 'amount' => 5000, 'source' => EadFullMrvAddOn::PURCHASE]);
        $controller->destroy(Company::find(1), $paid);
        $this->assertNotNull($paid->fresh());

        $controller->destroy(Company::find(1), $granted);
        $this->assertNull($granted->fresh());
    }

    // --- Verifier link ------------------------------------------------------

    private function shareWithVerifier(): string
    {
        $this->actAs();
        $this->exporting(fn () => $this->controller()->createVerifierLink(Request::create('/', 'POST', [
            'year' => 2026, 'verifier_name' => 'Vera Verifier', 'verifier_email' => 'vera@example.test',
            'verifier_organisation' => 'Gulf Verification Co', 'days' => 60,
        ]), Location::find(11)));

        return basename(parse_url(session('ead_verifier_url'), PHP_URL_PATH));
    }

    public function test_verifier_link_is_emailed_shown_once_and_stored_as_a_hash(): void
    {
        $this->facility();
        $this->grant();
        $token = $this->shareWithVerifier();

        $link = EadVerifierLink::firstOrFail();
        $this->assertSame(hash('sha256', $token), $link->token_hash);
        $this->assertSame('2027-03-11', $link->expires_at->format('Y-m-d'));
        Mail::assertSent(EadVerifierAccessMail::class, fn ($mail) => $mail->hasTo('vera@example.test') && str_ends_with($mail->url, $token));
    }

    public function test_verifier_sees_the_report_downloads_and_every_visit_is_logged(): void
    {
        $this->facility();
        $this->grant();
        $token = $this->shareWithVerifier();

        $this->get(route('ead-verifier.show', $token))
            ->assertOk()
            ->assertSee('EAD MRV report for Ruwais plant, 2026')
            ->assertSee('Download current workbook')
            ->assertSee('Download evidence pack (.zip)');

        $this->exporting(fn () => $this->get(route('ead-verifier.workbook', $token))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));

        // A plan that no longer allows the Excel export gets no workbook.
        $this->mock(PlanEntitlementService::class)->shouldReceive('canExport')
            ->andReturn(['allowed' => false, 'message' => 'Upgrade']);
        $this->get(route('ead-verifier.workbook', $token))->assertNotFound();
        $this->app->forgetInstance(PlanEntitlementService::class);
        $this->get(route('ead-verifier.approved-workbook', $token))->assertNotFound();

        $actions = DB::table('ead_verifier_link_events')->orderBy('id')->pluck('action')->all();
        $this->assertSame(['viewed', 'workbook'], $actions);
        $this->assertNotNull(EadVerifierLink::first()->last_viewed_at);

        // The operator sees the activity.
        $this->actAs();
        $html = $this->controller()->edit(new Request(['year' => 2026]), Location::find(11))->render();
        $this->assertStringContainsString('Vera Verifier', $html);
        $this->assertStringContainsString('Downloaded the current workbook', $html);
    }

    public function test_withdrawn_and_expired_links_serve_nothing(): void
    {
        $this->facility();
        $this->grant();
        $token = $this->shareWithVerifier();
        $link = EadVerifierLink::firstOrFail();

        $this->controller()->revokeVerifierLink(Location::find(11), $link);
        $this->get(route('ead-verifier.show', $token))->assertOk()->assertSee('Access withdrawn')->assertDontSee('Download current workbook');
        $this->get(route('ead-verifier.workbook', $token))->assertNotFound();
        $this->get(route('ead-verifier.evidence', $token))->assertNotFound();

        $link->update(['revoked_at' => null, 'expires_at' => now()->subDay()]);
        $this->get(route('ead-verifier.show', $token))->assertSee('Link expired');
        $this->get(route('ead-verifier.workbook', $token))->assertNotFound();

        $this->get(route('ead-verifier.show', str_repeat('x', 48)))->assertNotFound();
        $this->assertSame(0, DB::table('ead_verifier_link_events')->count());
    }

    public function test_verifier_link_lengths_are_limited_to_the_configured_choices(): void
    {
        $this->facility();
        $this->grant();
        $this->actAs();

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->exporting(fn () => $this->controller()->createVerifierLink(Request::create('/', 'POST', [
            'year' => 2026, 'verifier_name' => 'Vera', 'verifier_email' => 'vera@example.test', 'days' => 365,
        ]), Location::find(11)));
    }
}
