<?php

namespace Tests\Feature;

use App\Http\Controllers\Consultant\Agency\WorkspaceController;
use App\Http\Controllers\EadMrvController;
use App\Mail\EadApprovalRequestMail;
use App\Models\Company;
use App\Models\ConsultantClientEngagement;
use App\Models\EadApproval;
use App\Models\EadFacility;
use App\Models\EadTemplateUpload;
use App\Models\Location;
use App\Models\User;
use App\Services\ConsultantAgencyWorkspaceService;
use App\Services\Ead\EadApprovalService;
use App\Services\Ead\EadBoardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeEadTemplate;
use Tests\TestCase;

/**
 * Operator sign-off by link, and the consultant's board across clients.
 */
class EadApprovalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Mail::fake();
        $this->travelTo('2027-01-10 09:00');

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
            ['id' => 2, 'name' => 'Desert Foods LLC', 'slug' => 'desert', 'email' => 'd@example.test', 'emirate' => 'Dubai', 'company_type' => 'client'],
            ['id' => 3, 'name' => 'Old Client LLC', 'slug' => 'old', 'email' => 'o@example.test', 'emirate' => 'Abu Dhabi', 'company_type' => 'client'],
            ['id' => 9, 'name' => 'Tatweer Consulting', 'slug' => 'tatweer', 'email' => 't@example.test', 'emirate' => 'Abu Dhabi', 'company_type' => 'consultant'],
        ]);
        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'Mussafah plant', 'city' => 'Mussafah', 'is_active' => 1],
            ['id' => 12, 'company_id' => 1, 'name' => 'Ruwais depot', 'city' => 'Ruwais', 'is_active' => 1],
            ['id' => 21, 'company_id' => 2, 'name' => 'Dubai bakery', 'city' => 'Dubai', 'is_active' => 1],
            ['id' => 31, 'company_id' => 3, 'name' => 'Al Ain store', 'city' => 'Al Ain', 'is_active' => 1],
        ]);
        DB::table('measurements')->insert([
            'id' => 100, 'location_id' => 11, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31',
            'frequency' => 'annually', 'fiscal_year' => 2026, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
        ]);
        DB::table('measurement_data')->insert([
            'id' => 1, 'measurement_id' => 100, 'emission_source_id' => 54, 'scope' => 'Scope 1', 'field_name' => 'quick_input',
            'quantity' => 4000, 'unit' => 'litres', 'fuel_type' => 'Diesel', 'calculated_co2e' => 10700, 'emission_factor_id' => 77,
        ]);

        foreach ([[1, 1, 'active'], [2, 2, 'active'], [3, 3, 'archived']] as [$id, $company, $status]) {
            DB::table('consultant_client_engagements')->insert([
                'id' => $id, 'consultant_company_id' => 9, 'managed_company_id' => $company, 'consultant_subscription_id' => 1,
                'primary_reporting_year' => 2026, 'status' => $status,
            ]);
        }

        DB::table('users')->insert(['id' => 999, 'name' => 'Sara Consultant', 'email' => 'sara@example.test', 'password' => 'x']);

        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        Storage::disk('local')->put('ead-templates/1/t.xlsx', FakeEadTemplate::bytes());
        EadTemplateUpload::create([
            'company_id' => 1, 'disk' => 'local', 'path' => 'ead-templates/1/t.xlsx', 'original_name' => 'MRV v8.xlsx',
            'size_bytes' => 1, 'sha256' => str_repeat('a', 64),
        ]);
    }

    private function facility(array $overrides = []): EadFacility
    {
        return EadFacility::create(array_merge([
            'company_id' => 1, 'location_id' => 11, 'facility_name' => 'Gulf Metals Mussafah Plant',
            'environmental_permit_no' => 'EAD-EP-1', 'operational_status' => 'operating',
            'primary_contact' => ['first_name' => 'Omar', 'surname' => 'Haddad', 'email' => 'omar@example.test', 'job_title' => 'HSE Manager'],
        ], $overrides));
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
        $user->name = 'Sara Consultant';
        $this->actingAs($user);
    }

    /** Sends a request through the controller and returns the one-time link. */
    private function sendForApproval(): string
    {
        $this->actAs();
        app(EadMrvController::class)->requestApproval(Request::create('/', 'POST', [
            'year' => 2026, 'approver_name' => 'Omar Haddad', 'approver_email' => 'omar@example.test', 'approver_job_title' => 'HSE Manager',
        ]), Location::find(11));

        return session('ead_approval_url');
    }

    private function tokenOf(string $url): string
    {
        return basename(parse_url($url, PHP_URL_PATH));
    }

    // --- Requesting ------------------------------------------------------

    public function test_request_stores_the_workbook_emails_the_approver_and_keeps_only_the_token_hash(): void
    {
        $this->facility();
        $url = $this->sendForApproval();
        $token = $this->tokenOf($url);

        $approval = EadApproval::sole();
        $this->assertSame('pending', $approval->status);
        $this->assertSame(10.7, $approval->total_tonnes);
        $this->assertSame(hash('sha256', $token), $approval->token_hash);
        $this->assertStringNotContainsString($token, json_encode($approval->toArray()));
        Storage::disk('local')->assertExists($approval->workbook_path);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($approval->workbook_path)), $approval->workbook_sha256);

        Mail::assertSent(EadApprovalRequestMail::class, fn ($mail) => $mail->hasTo('omar@example.test') && $mail->url === $url);
    }

    public function test_sending_again_withdraws_the_earlier_link(): void
    {
        $this->facility();
        $first = $this->tokenOf($this->sendForApproval());
        $this->sendForApproval();

        $this->assertSame(['cancelled', 'pending'], EadApproval::orderBy('id')->pluck('status')->all());
        $this->get(route('ead-approval.show', $first))->assertOk()->assertSee('Link withdrawn');
        $this->get(route('ead-approval.workbook', $first))->assertNotFound();
    }

    public function test_request_needs_the_facility_saved_first(): void
    {
        $this->actAs();
        app(EadMrvController::class)->requestApproval(Request::create('/', 'POST', [
            'year' => 2026, 'approver_name' => 'Omar', 'approver_email' => 'omar@example.test',
        ]), Location::find(11));

        $this->assertSame('Save the facility details before sending them for approval.', session('error'));
        $this->assertSame(0, EadApproval::count());
    }

    public function test_facility_page_shows_the_approval_and_the_link_once(): void
    {
        $this->facility();
        $this->actAs();

        $html = app(EadMrvController::class)->edit(new Request(['year' => 2026]), Location::find(11))->render();
        $this->assertStringContainsString('Not sent for approval', $html);
        $this->assertStringContainsString('value="Omar Haddad"', $html);
        $this->assertStringContainsString('Send for approval', $html);

        $url = $this->sendForApproval();
        $html = app(EadMrvController::class)->edit(new Request(['year' => 2026]), Location::find(11))->render();
        $this->assertStringContainsString('Waiting for client approval', $html);
        $this->assertStringContainsString($url, $html);
        $this->assertStringContainsString('Cancel request', $html);

        session()->forget('ead_approval_url');
        $html = app(EadMrvController::class)->edit(new Request(['year' => 2026]), Location::find(11))->render();
        $this->assertStringNotContainsString($url, $html);
    }

    // --- The approver's page ----------------------------------------------

    public function test_approver_can_download_the_exact_workbook_and_approve_once(): void
    {
        $this->facility();
        $token = $this->tokenOf($this->sendForApproval());
        $approval = EadApproval::sole();

        $this->get(route('ead-approval.show', $token))
            ->assertOk()
            ->assertSee('Mussafah plant')
            ->assertSee('10.70 t')
            ->assertSee('Submit decision');

        $file = $this->get(route('ead-approval.workbook', $token));
        $file->assertOk();
        $this->assertSame($approval->workbook_sha256, hash('sha256', $file->getContent()));

        $this->post(route('ead-approval.decide', $token), ['decision' => 'approve', 'typed_name' => 'Omar Haddad'])
            ->assertSessionHasErrors('confirm');

        $this->post(route('ead-approval.decide', $token), ['decision' => 'approve', 'typed_name' => 'Omar Haddad', 'confirm' => '1'])
            ->assertRedirect(route('ead-approval.show', $token));

        $approval->refresh();
        $this->assertSame('approved', $approval->status);
        $this->assertSame('Omar Haddad', $approval->decided_name);
        $this->assertNotNull($approval->decided_ip);

        // A decided link cannot be used again.
        $this->post(route('ead-approval.decide', $token), ['decision' => 'decline', 'typed_name' => 'Someone', 'note' => 'x']);
        $this->assertSame('approved', $approval->fresh()->status);
        $this->get(route('ead-approval.show', $token))->assertSee('Approved by Omar Haddad')->assertDontSee('Submit decision');
    }

    public function test_asking_for_changes_needs_a_comment(): void
    {
        $this->facility();
        $token = $this->tokenOf($this->sendForApproval());

        $this->post(route('ead-approval.decide', $token), ['decision' => 'decline', 'typed_name' => 'Omar'])
            ->assertSessionHasErrors('note');

        $this->post(route('ead-approval.decide', $token), ['decision' => 'decline', 'typed_name' => 'Omar', 'note' => 'Permit number is wrong.']);
        $this->assertSame('declined', EadApproval::sole()->status);
        $this->assertSame('Permit number is wrong.', EadApproval::sole()->decision_note);
    }

    public function test_unknown_and_expired_links(): void
    {
        $this->get(route('ead-approval.show', str_repeat('x', 48)))->assertNotFound();

        $this->facility();
        $token = $this->tokenOf($this->sendForApproval());
        $this->travel(31)->days();

        $this->get(route('ead-approval.show', $token))->assertSee('Link expired')->assertDontSee('Submit decision');
        $this->post(route('ead-approval.decide', $token), ['decision' => 'approve', 'typed_name' => 'Omar', 'confirm' => '1']);
        $this->assertSame('pending', EadApproval::sole()->status);
    }

    // --- Approval state ----------------------------------------------------

    public function test_approval_goes_out_of_date_when_the_data_changes(): void
    {
        $facility = $this->facility();
        $token = $this->tokenOf($this->sendForApproval());
        $this->post(route('ead-approval.decide', $token), ['decision' => 'approve', 'typed_name' => 'Omar', 'confirm' => '1']);

        $service = app(EadApprovalService::class);
        $state = fn () => app(EadBoardService::class)->forConsultant(Company::find(9), 2026)['rows']
            ->firstWhere('location.id', 11)['approval_state'];

        $this->assertSame('approved', $state());

        $facility->update(['environmental_permit_no' => 'EAD-EP-2']);
        $this->assertSame('outdated', $state());

        $facility->update(['environmental_permit_no' => 'EAD-EP-1']);
        $this->assertSame('approved', $state());

        // New fuel recorded after approval changes the emissions.
        DB::table('measurement_data')->insert([
            'id' => 2, 'measurement_id' => 100, 'emission_source_id' => 54, 'scope' => 'Scope 1', 'field_name' => 'quick_input',
            'quantity' => 10, 'unit' => 'litres', 'fuel_type' => 'Diesel', 'calculated_co2e' => 26.75, 'emission_factor_id' => 77,
        ]);
        $this->assertSame('outdated', $state());
        $this->assertInstanceOf(EadApprovalService::class, $service);
    }

    // --- Consultant board --------------------------------------------------

    public function test_board_lists_abu_dhabi_sites_of_active_clients_only(): void
    {
        $board = app(EadBoardService::class)->forConsultant(Company::find(9), 2026);

        $this->assertSame([11, 12], $board['rows']->pluck('location.id')->sort()->values()->all());
        $this->assertSame(['Desert Foods LLC'], $board['clients_without_sites']);
        $this->assertSame('2027-03-31', $board['deadline']->toDateString());
        $this->assertSame(80, $board['days_left']);
        $this->assertSame(2, $board['counts']['sites']);
        $this->assertSame(0, $board['counts']['approved']);

        $mussafah = $board['rows']->firstWhere('location.id', 11);
        $this->assertSame(10.7, $mussafah['emissions']['total_tonnes']);
        $this->assertSame('none', $mussafah['approval_state']);
        $this->assertGreaterThan(0, $mussafah['missing']);
    }

    public function test_board_page_renders(): void
    {
        $this->facility();
        $this->sendForApproval();

        // The agency hub runs with the consultant login signed in alongside its web user.
        $consultant = new \App\Models\Consultant(['name' => 'Sara Consultant', 'email' => 'sara@example.test', 'company_name' => 'Tatweer Consulting']);
        $consultant->id = 5;
        $this->actingAs($consultant, 'consultant');

        $html = view('consultant.agency.ead.index', [
            'board' => app(EadBoardService::class)->forConsultant(Company::find(9), 2026),
            'years' => [2027, 2026],
            'states' => EadApprovalService::STATES,
        ])->renderSections()['content'];

        $this->assertStringContainsString('Gulf Metals LLC', $html);
        $this->assertStringContainsString('Ruwais depot', $html);
        $this->assertStringContainsString('Waiting for client approval', $html);
        $this->assertStringContainsString('80 days left', $html);
        $this->assertStringContainsString('name="ead_location" value="11"', $html);
    }

    public function test_open_from_the_board_lands_on_the_site_page_in_the_client_workspace(): void
    {
        $this->actAs();
        $workspace = $this->mock(ConsultantAgencyWorkspaceService::class);
        $workspace->shouldReceive('enterWorkspaceFromEngagement')->andReturn(Company::find(1));

        $controller = app(WorkspaceController::class);

        $response = $controller->enter(Request::create('/', 'POST', ['ead_location' => 11, 'year' => 2026]), 1);
        $this->assertSame(route('reports.ead.facility', ['location' => 11, 'year' => 2026]), $response->getTargetUrl());

        // A location of another company falls back to the dashboard.
        $response = $controller->enter(Request::create('/', 'POST', ['ead_location' => 21]), 1);
        $this->assertSame(route('client.dashboard'), $response->getTargetUrl());

        $this->assertInstanceOf(ConsultantClientEngagement::class, ConsultantClientEngagement::find(1));
    }
}
