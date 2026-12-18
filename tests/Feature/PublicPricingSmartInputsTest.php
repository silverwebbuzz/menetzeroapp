<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Smart inputs on the public pages: the pricing page leads with the bill
 * allowance from config/bills.php, carries the reports table moved from the
 * home page, and links appear only while the feature is switched on.
 */
class PublicPricingSmartInputsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['bills.smart_inputs.enabled' => true]);
        DB::table('subscription_plans')->insert([
            ['plan_code' => 'client_essential', 'plan_name' => 'Essential', 'plan_category' => 'client', 'price_annual' => 499, 'is_active' => 1],
            ['plan_code' => 'client_carbon', 'plan_name' => 'Carbon', 'plan_category' => 'client', 'price_annual' => 3000, 'is_active' => 1],
        ]);
    }

    public function test_pricing_shows_prices_allowances_and_the_reports_table(): void
    {
        $this->get(route('pricing'))
            ->assertOk()
            ->assertSee('AED 499')
            ->assertSee('AED 3,000')
            ->assertSee('Smart inputs: bills read by AI')
            ->assertSee('60 bills / year')
            ->assertSee('600 bills / year')
            ->assertSee('1,200 bills / year')
            ->assertSee('Reports &amp; exports by package', false)
            ->assertSee('AED 199')
            ->assertSee(route('smart-inputs.index'));
    }

    public function test_allowances_follow_config(): void
    {
        config(['bills.allowances.client_essential' => 80]);

        $this->get(route('pricing'))->assertSee('80 bills / year')->assertDontSee('60 bills / year');
    }

    public function test_the_home_page_points_to_smart_inputs_and_no_longer_has_the_table(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('We fill in your carbon data.')
            ->assertSee(route('smart-inputs.index'))
            ->assertDontSee('Reports &amp; exports by package</h2>', false);
    }

    public function test_links_disappear_while_smart_inputs_is_off(): void
    {
        config(['bills.smart_inputs.enabled' => false]);

        $this->get(route('pricing'))->assertOk()->assertDontSee(route('smart-inputs.index'));
        $this->get(route('home'))->assertOk()->assertDontSee(route('smart-inputs.index'));
    }
}
