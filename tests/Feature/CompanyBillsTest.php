<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Models\BillTopUp;
use App\Models\BillUpload;
use App\Models\Company;
use App\Models\MeasurementData;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Bills\BillAllowance;
use App\Services\PaymentCompletionService;
use App\Support\PlanGate;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * Upload bill inside the app: the yearly allowance, saving an approved bill
 * into the company's emissions, and top-up packs. A fake transport answers
 * the Anthropic SDK, and Razorpay is faked, so nothing is billed.
 */
class CompanyBillsTest extends TestCase
{
    /** @var list<ResponseInterface> */
    private array $replies = [];

    private int $calls = 0;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bills.app.enabled' => true, 'services.anthropic.key' => 'test-key']);
        Storage::fake('local');
        Mail::fake();

        $transport = new class($this) implements ClientInterface {
            public function __construct(private CompanyBillsTest $test) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                return $this->test->answer();
            }
        };
        $this->app->instance(Client::class, new Client(
            apiKey: 'test-key',
            requestOptions: ['transporter' => $transport, 'maxRetries' => 0],
        ));

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('emission_sources_master')->insert([
            'id' => 57, 'name' => 'Electricity', 'description' => '', 'scope' => 'Scope 2',
            'quick_input_slug' => 'electricity', 'is_active' => 1, 'is_quick_input' => 1,
        ]);
        DB::table('emission_factors')->insert([
            'id' => 10001, 'emission_source_id' => 57, 'factor_value' => '0.404100', 'unit' => 'kWh',
            'region' => 'Dubai', 'valid_from' => 2023, 'is_default' => 1, 'source_reference' => 'DEWA 2023',
            'is_active' => 1, 'source_standard' => 'UAE',
        ]);
        foreach ([1 => 'Acme', 2 => 'Other'] as $id => $name) {
            DB::table('companies')->insert([
                'id' => $id, 'name' => $name, 'slug' => strtolower($name), 'email' => "{$id}@example.test",
                'country' => 'UAE', 'sector' => 'Services', 'industry' => 'Offices', 'company_type' => 'client',
            ]);
        }
        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'Abu Dhabi branch', 'city' => 'Abu Dhabi'],
            ['id' => 12, 'company_id' => 1, 'name' => 'Head office', 'city' => 'Dubai'],
            ['id' => 21, 'company_id' => 2, 'name' => 'Elsewhere', 'city' => 'Dubai'],
        ]);
        foreach (['client_free' => 1, 'client_essential' => 2, 'client_carbon' => 3, 'client_enterprise' => 4] as $code => $id) {
            DB::table('subscription_plans')->insert([
                'id' => $id, 'plan_code' => $code, 'plan_name' => $code, 'plan_category' => 'client', 'price_annual' => 1, 'is_active' => 1,
            ]);
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->owner = $this->user(1);
        $this->subscribe(1, 'client_essential');
    }

    public function answer(): ResponseInterface
    {
        $this->calls++;

        return array_shift($this->replies) ?? new Response(500, [], '{"type":"error","error":{"type":"api_error","message":"down"}}');
    }

    public function test_approving_a_bill_saves_it_into_emissions_once_with_the_bill_as_evidence(): void
    {
        $bill = $this->uploadedBill();

        $this->get(route('bills.show', $bill))->assertOk()
            ->assertSee('Approve and save')
            // The bill is from Dubai, so the Dubai site is preselected.
            ->assertSeeInOrder(['value="12"', 'selected', 'Head office'], false);

        $this->approve($bill)->assertSessionHasNoErrors()->assertSessionHas('success');

        $entry = MeasurementData::with('measurement')->sole();
        $this->assertSame('Scope 2', $entry->scope);
        $this->assertEqualsWithDelta(404.1, (float) $entry->calculated_co2e, 0.001);
        $this->assertSame('2026-03-31', $entry->entry_date->toDateString());
        $this->assertSame([12, 2026], [(int) $entry->measurement->location_id, (int) $entry->measurement->fiscal_year]);
        $this->assertEqualsWithDelta(404.1, (float) $entry->measurement->scope_2_co2e, 0.001);
        $this->assertSame('bill_upload', $entry->additional_data['import_source']);
        Storage::disk('local')->assertExists($entry->supporting_docs[0]['path']);
        $this->get(route('quick-input.documents.download', [$entry->id, 0]))->assertOk();

        $this->approve($bill);
        $this->assertSame(1, MeasurementData::count());
        $this->get(route('bills.show', $bill))->assertOk()->assertSee('Saved to your emissions')->assertDontSee('Approve and save');
    }

    public function test_a_bill_for_an_account_already_saved_goes_to_the_same_site(): void
    {
        $this->approve($this->uploadedBill('march'), ['location_id' => 11])->assertSessionHasNoErrors();

        // Same account, so the site its last bill went to, not the Dubai one the supplier's emirate suggests.
        $this->get(route('bills.show', $this->uploadedBill('april')))->assertOk()
            ->assertSeeInOrder(['value="11"', 'selected', 'Abu Dhabi branch'], false);
    }

    public function test_a_bill_is_not_saved_to_another_companys_location_or_a_locked_year(): void
    {
        $bill = $this->uploadedBill();

        $this->approve($bill, ['location_id' => 21])->assertSessionHasErrors('location_id');
        $this->approve($bill, ['location_id' => null])->assertSessionHasErrors('location_id');
        $this->approve($bill, ['fiscal_year' => 2020])->assertSessionHas('error');

        $this->assertSame(0, MeasurementData::count());
        $this->assertFalse($bill->fresh()->isSaved());
    }

    public function test_a_bill_with_nothing_to_save_stays_unapproved(): void
    {
        $bill = $this->uploadedBill();

        $this->approve($bill, ['lines' => [['category' => 'water', 'quantity' => 1000, 'unit' => 'IG']]])->assertSessionHasErrors('save');

        $this->assertSame(BillUpload::STATUS_EXTRACTED, $bill->fresh()->status);
    }

    public function test_deleting_the_saved_entries_lets_the_bill_be_approved_again(): void
    {
        $bill = $this->uploadedBill();
        $this->approve($bill, ['location_id' => 11]);
        MeasurementData::query()->delete();

        $this->get(route('bills.show', $bill))->assertOk()->assertSee('Approve and save');
        $this->approve($bill)->assertSessionHas('success');

        $this->assertSame(12, (int) MeasurementData::with('measurement')->sole()->measurement->location_id);
    }

    public function test_a_bill_whose_file_is_gone_is_not_saved_without_evidence(): void
    {
        $bill = $this->uploadedBill();
        Storage::disk('local')->delete($bill->path);

        $this->approve($bill)->assertSessionHasErrors('save');

        $this->assertSame(0, MeasurementData::count());
        $this->assertSame(BillUpload::STATUS_EXTRACTED, $bill->fresh()->status);
    }

    public function test_the_allowance_stops_uploads_and_a_top_up_reopens_them(): void
    {
        config(['bills.allowances.client_essential' => 1]);
        $this->uploadedBill('one');

        // The same file again is free and opens the first result.
        $this->upload('one')->assertRedirect(route('bills.show', BillUpload::first()));
        $this->assertSame(1, $this->calls);

        $this->upload('two')->assertSessionHasErrors('bill');
        $this->assertSame(1, $this->calls, 'a blocked upload must not reach the model');
        $this->get(route('bills.index'))->assertOk()->assertSee('You have used all your bills')->assertSee('AED 199')
            // The buy button must not sit inside the upload form.
            ->assertDontSee('id="upload-form"', false);

        BillTopUp::create(['company_id' => 1, 'bills' => 5, 'expires_at' => now()->addMonth()]);
        $this->uploadedBill('two');
        $this->assertSame(4, $this->allowance()['remaining']);
    }

    public function test_failed_reads_do_not_count_and_old_terms_and_expired_packs_drop_out(): void
    {
        $this->upload('unreadable');
        $this->assertSame(BillUpload::STATUS_FAILED, BillUpload::sole()->status);
        $this->assertSame(60, $this->allowance()['remaining']);

        $old = $this->uploadedBill('last year');
        $old->forceFill(['created_at' => now()->subMonths(3)])->save();
        BillTopUp::create(['company_id' => 1, 'bills' => 5, 'expires_at' => now()->subDay()]);

        $this->assertSame([0, 0, 60], [$this->allowance()['used'], $this->allowance()['top_up'], $this->allowance()['remaining']]);
    }

    public function test_free_gets_three_bills_ever_and_enterprise_is_unlimited(): void
    {
        DB::table('client_subscriptions')->delete();
        BillUpload::create($this->row(['created_at' => null]))->forceFill(['created_at' => now()->subYears(2)])->save();
        $free = $this->allowance();
        $this->assertSame([3, 2, false], [$free['included'], $free['remaining'], $free['can_buy_top_up']]);

        $this->subscribe(1, 'client_enterprise');
        $this->assertTrue($this->allowance()['unlimited']);
        $this->assertNull(PlanGate::forCompany(1)->usageMeters()['bills']['limit']);
    }

    public function test_other_companies_and_staff_without_permission_cannot_use_a_bill(): void
    {
        $bill = $this->uploadedBill();

        $this->subscribe(2, 'client_essential');
        $this->actingAs($this->user(2));
        $this->get(route('bills.show', $bill))->assertNotFound();
        $this->get(route('bills.file', $bill))->assertNotFound();
        $this->approve($bill)->assertNotFound();

        DB::table('company_custom_roles')->insert(['id' => 5, 'company_id' => 1, 'role_name' => 'No access']);
        $this->actingAs($this->user(1, 5));
        $this->get(route('bills.index'))->assertForbidden();
        $this->post(route('bills.top-up'))->assertForbidden();
    }

    public function test_a_paid_top_up_adds_the_pack_once_until_the_term_ends(): void
    {
        $this->gateway();
        Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'order_1'])]);

        $this->actingAs($this->owner)->post(route('bills.top-up'));
        $transaction = PaymentTransaction::sole();
        $this->assertSame(['199.00', 'AED', 'pending'], [$transaction->amount, $transaction->currency, $transaction->status]);
        $this->assertSame(0, BillTopUp::count(), 'nothing is added before payment');

        $this->get(route('subscriptions.checkout', $transaction))->assertOk()->assertSee('500 bills');

        $this->post(route('subscriptions.payment.razorpay'), [
            'transaction_id' => $transaction->id, 'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_1',
            'razorpay_signature' => hash_hmac('sha256', 'order_1|pay_1', 'secret'),
        ])->assertRedirect(route('bills.index'));
        // The webhook arrives afterwards with the same payment.
        app(PaymentCompletionService::class)->complete($transaction->fresh(), ['razorpay_payment_id' => 'pay_1']);

        $topUp = BillTopUp::sole();
        $this->assertSame(500, $topUp->bills);
        $this->assertTrue($topUp->expires_at->equalTo(DB::table('client_subscriptions')->value('expires_at')));
        $this->assertSame('completed', $transaction->fresh()->status);
        $this->assertSame(560, $this->allowance()['remaining']);
        // The package itself is untouched.
        $this->assertSame(2, (int) DB::table('client_subscriptions')->value('subscription_plan_id'));
    }

    public function test_the_page_and_menu_item_are_off_until_enabled(): void
    {
        $this->actingAs($this->owner)->get(route('bills.index'))->assertOk()->assertSee('Upload bill');

        config(['bills.app.enabled' => false]);
        $this->get(route('bills.index'))->assertNotFound();
        $this->assertArrayNotHasKey('bills', PlanGate::forCompany(1)->usageMeters());
    }

    public function test_granting_bills_is_a_dry_run_unless_forced(): void
    {
        $this->artisan('bills:grant', ['company' => 1, 'bills' => 50])->assertSuccessful();
        $this->assertSame(0, BillTopUp::count());

        $this->artisan('bills:grant', ['company' => 1, 'bills' => 50, '--force' => true])->assertSuccessful();
        $this->assertSame(110, $this->allowance()['remaining']);
    }

    private function allowance(): array
    {
        return app(BillAllowance::class)->forCompany(Company::find(1));
    }

    private function user(int $companyId, ?int $roleId = null): User
    {
        $user = new User();
        $user->forceFill(['name' => 'User', 'email' => uniqid() . '@example.test', 'password' => 'secret'])->save();
        DB::table('user_company_roles')->insert([
            'user_id' => $user->id, 'company_id' => $companyId, 'company_custom_role_id' => $roleId, 'is_active' => 1,
        ]);

        return $user;
    }

    private function subscribe(int $companyId, string $code): void
    {
        DB::table('client_subscriptions')->insert([
            'company_id' => $companyId, 'subscription_plan_id' => DB::table('subscription_plans')->where('plan_code', $code)->value('id'),
            'status' => 'active', 'started_at' => now()->subMonth(), 'expires_at' => now()->addMonths(11), 'reporting_year' => 2026,
        ]);
    }

    private function gateway(): void
    {
        \App\Models\PaymentGateway::where('gateway', 'razorpay')->delete();
        $gateway = new \App\Models\PaymentGateway();
        $gateway->forceFill([
            'gateway' => 'razorpay', 'label' => 'Razorpay', 'is_enabled' => true, 'mode' => 'test',
            'test_key_id' => 'key', 'test_key_secret' => 'secret',
        ])->save();
    }

    private function row(array $overrides = []): array
    {
        return array_filter($overrides + [
            'company_id' => 1, 'original_name' => 'a.pdf', 'disk' => 'local', 'path' => 'a.pdf', 'mime_type' => 'application/pdf',
            'size_bytes' => 1, 'sha256' => str_repeat('a', 64), 'status' => BillUpload::STATUS_EXTRACTED,
        ]);
    }

    private function upload(string $body): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->post(route('bills.upload'), [
            'bill' => UploadedFile::fake()->createWithContent('dewa.pdf', "%PDF-1.4\n% {$body}\n"),
        ]);
    }

    private function uploadedBill(string $body = 'bill one'): BillUpload
    {
        $this->replies[] = new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'text', 'text' => json_encode([
                'document_type' => 'utility_bill', 'supplier_name' => 'DEWA', 'supplier_emirate' => 'Dubai',
                'customer_name' => 'Acme LLC', 'service_address' => '', 'account_number' => '2001234567',
                'premise_number' => '', 'invoice_number' => '', 'issue_date' => '2026-04-05',
                'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'currency' => 'AED',
                'total_amount' => 512.4, 'vat_amount' => 24.4,
                'lines' => [[
                    'category' => 'electricity', 'description' => 'Electricity', 'quantity' => 1000, 'unit' => 'kWh',
                    'unit_as_printed' => 'kWh', 'meter_number' => '', 'previous_reading' => null, 'current_reading' => null,
                    'is_estimated_reading' => false, 'amount' => null, 'confidence' => 'high',
                ]],
                'warnings' => [], 'overall_confidence' => 'high',
            ])]],
            'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 3000, 'output_tokens' => 800, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
        ]));
        $this->upload($body)->assertSessionHasNoErrors();

        $bill = BillUpload::latest('id')->first();
        $this->assertSame(BillUpload::STATUS_EXTRACTED, $bill->status);

        return $bill;
    }

    private function approve(BillUpload $bill, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('bills.review', $bill), $overrides + [
            'action' => 'approve', 'supplier_name' => 'DEWA', 'supplier_emirate' => 'Dubai', 'account_number' => '2001234567',
            'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'total_amount' => 512.4,
            'lines' => [['category' => 'electricity', 'quantity' => 1000, 'unit' => 'kWh']],
            'location_id' => 12, 'fiscal_year' => 2026,
        ]);
    }
}
