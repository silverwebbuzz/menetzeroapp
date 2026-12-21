<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Consultant;
use App\Models\ConsultantClientEngagement;
use App\Models\ConsultantSubscription;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Services\ConsultantAgencyRenewalService;
use App\Services\ConsultantAgencySubscriptionService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * What a consultant pays for and what they get: packs add up, next year's
 * capacity can be bought before 31 Dec, and the public pages quote the prices
 * the checkout charges.
 */
class ConsultantPortalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'order_1'])]);
        $this->travelTo('2026-07-02 10:00');
        $this->seed(SubscriptionPlanSeeder::class);

        PaymentGateway::where('gateway', 'razorpay')->delete();
        (new PaymentGateway())->forceFill([
            'gateway' => 'razorpay', 'label' => 'Razorpay', 'is_enabled' => true, 'mode' => 'test',
            'test_key_id' => 'key', 'test_key_secret' => 'secret',
        ])->save();
    }

    public function test_a_second_pack_keeps_the_first_pack_and_its_clients(): void
    {
        $this->register();
        $carbon = $this->buy('consultant_carbon');
        $client = $this->addClient('Carbon client', $carbon);

        $esg = $this->buy('consultant_esg');

        $this->assertSame(['active', 5], [$carbon->fresh()->status, $carbon->fresh()->slot_limit]);
        $this->assertSame(['active', 5], [$esg->status, $esg->slot_limit]);
        $this->assertSame($carbon->id, $client->fresh()->consultant_subscription_id);

        // More of the same depth is extra room, not a swap.
        $this->buy('consultant_carbon');
        $this->assertSame(16, app(ConsultantAgencySubscriptionService::class)->slotSummary($this->org()->id)['limit']);

        $this->portal('get', '/consultant/packs')->assertOk()
            ->assertSee('Consultant — Carbon: 1 of 5 used')->assertSee('Consultant — ESG: 0 of 5 used');
    }

    public function test_a_pack_bought_during_the_year_costs_only_the_days_left(): void
    {
        $this->register();
        $this->buy('consultant_carbon');

        // 2 July to 31 December is 183 of 365 days.
        $this->assertSame(round(9000 * 183 / 365, 2), (float) PaymentTransaction::sole()->amount);
    }

    public function test_near_year_end_the_default_is_a_full_next_year(): void
    {
        $this->register();
        $old = $this->buy('consultant_carbon');
        $client = $this->addClient('Client', $old);
        $this->portal('post', '/consultant/packs/checkout', ['plan_id' => $old->subscription_plan_id, 'quantity' => 5, 'contract_year' => 2027])
            ->assertSessionHasErrors('contract_year');

        $this->travelTo('2026-12-21 10:00');
        $this->portal('get', '/consultant/packs')->assertOk()->assertSeeInOrder(['value="2027"', 'value="2026"'], false);
        $next = $this->buy('consultant_carbon');

        $this->assertSame(9000.0, (float) PaymentTransaction::latest('id')->first()->amount);
        $this->assertSame([2027, '2027-12-31'], [(int) $next->contract_year, $next->expires_at->toDateString()]);
        $this->assertSame('active', $old->fresh()->status);

        // The renewal board can now move the client onto it.
        $targets = app(ConsultantAgencyRenewalService::class)->continueTargetsFor($client->fresh());
        $this->assertContains($next->id, array_column($targets, 'subscription_id'));

        // This year is still on sale for someone who needs it.
        $this->assertSame(2026, (int) $this->buy('consultant_esg', 2026)->contract_year);
    }

    public function test_the_public_pages_quote_the_prices_the_checkout_charges(): void
    {
        foreach (['consultant.landing', 'consultant.getting-started'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('AED 1,800')->assertSee('AED 3,600')->assertSee('AED 9,000')->assertSee('AED 18,000')
                ->assertDontSee('No public AED')->assertDontSee('MenetZero');
        }
    }

    public function test_the_help_guide_opens_and_names_only_packages_on_sale(): void
    {
        $this->register();
        $this->portal('get', '/consultant/help')->assertOk()
            ->assertSee('AED 9,000')->assertDontSee('Basic')->assertDontSee('one entry per category');
    }

    /** Each request signs in from the session, as a browser does. */
    private function portal(string $method, string $uri, array $data = []): \Illuminate\Testing\TestResponse
    {
        foreach (['web', 'consultant'] as $guard) {
            auth()->guard($guard)->forgetUser();
        }

        return $method === 'get' ? $this->get($uri) : $this->post($uri, $data);
    }

    private function register(): void
    {
        $this->portal('post', '/consultant/register', [
            'name' => 'Consultant', 'email' => 'c@example.test', 'company_name' => 'Practice',
            'password' => 'Passw0rd!x', 'password_confirmation' => 'Passw0rd!x',
        ])->assertRedirect(route('consultant.profile.edit'));
        $this->portal('get', '/consultant/packs')->assertOk();
        $this->portal('get', '/consultant/clients')->assertOk();
    }

    private function org(): Company
    {
        return Company::findOrFail(Consultant::sole()->agency_company_id);
    }

    private function buy(string $planCode, ?int $year = null): ConsultantSubscription
    {
        $this->portal('post', '/consultant/packs/checkout', array_filter([
            'plan_id' => DB::table('subscription_plans')->where('plan_code', $planCode)->value('id'),
            'quantity' => 5,
            'contract_year' => $year,
        ]))->assertSessionHasNoErrors();

        $transaction = PaymentTransaction::latest('id')->first();
        $this->portal('post', '/consultant/packs/payment/razorpay', [
            'transaction_id' => $transaction->id, 'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_1',
            'razorpay_signature' => hash_hmac('sha256', 'order_1|pay_1', 'secret'),
        ]);
        $this->assertSame('completed', $transaction->fresh()->status);

        return ConsultantSubscription::latest('id')->first();
    }

    private function addClient(string $name, ConsultantSubscription $pack): ConsultantClientEngagement
    {
        $this->portal('post', '/consultant/clients', [
            'name' => $name, 'primary_reporting_year' => 2026, 'country' => 'United Arab Emirates',
            'emirate' => 'Dubai', 'consultant_subscription_id' => $pack->id,
        ])->assertSessionHasNoErrors();

        return ConsultantClientEngagement::latest('id')->first();
    }
}
