<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BillUpload;
use App\Models\SmartInputLead;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The super admin screens for /smart-inputs leads and their bills. */
class AdminSmartInputLeadsTest extends TestCase
{
    private Admin $admin;
    private SmartInputLead $lead;
    private BillUpload $upload;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->put('bills/2026/12/a.pdf', '%PDF-1.4 bill');

        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@menetzero.com', 'password' => Hash::make('x'), 'is_active' => true]);

        $this->lead = SmartInputLead::create([
            'name' => 'Sara', 'company_name' => 'Acme LLC', 'email' => 'sara@acme.ae', 'phone' => '+971 50 123 4567',
            'email_verified_at' => now(), 'utm_source' => 'linkedin',
        ]);
        SmartInputLead::create(['name' => 'Omar', 'company_name' => '=HYPERLINK("x")', 'email' => 'omar@beta.ae']);

        $line = ['category' => 'electricity', 'description' => 'Electricity', 'unit' => 'kWh', 'unit_as_printed' => 'kWh', 'confidence' => 'high'];
        $this->upload = BillUpload::create([
            'smart_input_lead_id' => $this->lead->id, 'original_name' => 'dewa.pdf', 'disk' => 'local', 'path' => 'bills/2026/12/a.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => 2048, 'sha256' => str_repeat('a', 64), 'status' => 'approved',
            'extraction' => ['supplier_name' => 'DEWA', 'total_amount' => 1018.36, 'lines' => [$line + ['quantity' => 1814]], 'warnings' => ['Total includes arrears']],
            'reviewed_data' => ['supplier_name' => 'DEWA', 'total_amount' => 1118.36, 'lines' => [$line + ['quantity' => 1814]]],
            'calculation' => ['lines' => [], 'totals' => ['total_kg' => 695.3]],
            'cost_usd' => 0.0213, 'reviewer_name' => 'Sara', 'review_notes' => 'Total was wrong',
            'removed_by_uploader_at' => now(),
        ]);
    }

    public function test_only_super_admins_get_in(): void
    {
        $this->get(route('admin.smart-inputs.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.smart-inputs.bill', $this->upload))->assertRedirect(route('admin.login'));
        $this->get(route('admin.smart-inputs.file', $this->upload))->assertRedirect(route('admin.login'));
    }

    public function test_the_list_shows_leads_totals_and_search(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.smart-inputs.index'))
            ->assertOk()
            ->assertSee('Acme LLC')
            ->assertSee('omar@beta.ae')
            ->assertSee('not verified')
            ->assertSee('https://wa.me/971501234567', false)
            ->assertSee('$0.02')
            ->assertSee('linkedin');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.smart-inputs.index', ['q' => 'acme']))
            ->assertSee('Acme LLC')
            ->assertDontSee('omar@beta.ae');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.smart-inputs.index', ['show' => 'uploaded']))
            ->assertSee('Acme LLC')
            ->assertDontSee('omar@beta.ae');
    }

    public function test_a_lead_shows_every_bill_including_removed_ones(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.smart-inputs.show', $this->lead))
            ->assertOk()
            ->assertSee('dewa.pdf')
            ->assertSee('removed by visitor')
            ->assertSee('corrected');
    }

    public function test_a_bill_compares_what_the_ai_read_with_the_correction(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.smart-inputs.bill', $this->upload))
            ->assertOk()
            ->assertSee('1,018.36')
            ->assertSee('1,118.36')
            ->assertSee('Total includes arrears')
            ->assertSee('Total was wrong')
            ->assertSee('$0.0213');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.smart-inputs.file', $this->upload))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_the_csv_export_lists_leads_and_defuses_formulas(): void
    {
        $csv = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.smart-inputs.export'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('sara@acme.ae', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }
}
