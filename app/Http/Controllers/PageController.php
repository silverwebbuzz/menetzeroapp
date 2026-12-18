<?php

namespace App\Http\Controllers;

use App\Models\SitePage;
use App\Models\SiteSetting;
use App\Services\CurrencyService;
use Illuminate\Http\Request;

/**
 * Public marketing + policy pages (Contact, Terms, Refunds, Privacy) and the
 * Explore Free page (route name `pricing` for back-compat).
 */
class PageController extends Controller
{
    /** Render an editable policy page by slug. */
    public function show(string $slug)
    {
        $page = SitePage::where('slug', $slug)->where('is_published', true)->firstOrFail();
        $settings = SiteSetting::allSettings();

        return view('public.page', compact('page', 'settings'));
    }

    /** Contact page renders the editable intro + structured contact details. */
    public function contact()
    {
        $page = SitePage::where('slug', 'contact')->first();
        $settings = SiteSetting::allSettings();

        return view('public.contact', compact('page', 'settings'));
    }

    /**
     * Public pricing page: package cards with the live prices checkout
     * charges, and the reports and exports each package includes.
     */
    public function pricing()
    {
        $settings = SiteSetting::allSettings();

        // Prices come from the plans checkout uses, so the page cannot quote
        // a figure the payment page does not charge. A missing plan simply
        // shows without a price.
        $plans = \App\Models\SubscriptionPlan::query()
            ->whereIn('plan_code', \App\Data\CommercialPlanComparison::PLAN_COLUMNS)
            ->get()
            ->keyBy('plan_code');

        return view('public.pricing', compact('settings', 'plans'));
    }

    /** Switch the display currency and return to the previous page. */
    public function switchCurrency(Request $request, string $code)
    {
        CurrencyService::setDisplayCurrency($code);

        return redirect()->back();
    }
}
