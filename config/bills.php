<?php

/*
 * AI bill reading: a utility bill, fuel invoice or receipt goes in, its
 * consumption lines come out, and our own emission factors turn them into
 * a scope and kg CO2e. The model only reads the document; it never chooses
 * a factor.
 */
return [

    // claude-sonnet-5-5 reads messy scans and Arabic/English bills well. Try
    // claude-haiku-5-5 (about 20x cheaper) once a set of real bills has been
    // checked against it.
    'model' => env('BILL_AI_MODEL', 'claude-sonnet-5-5'),

    // Reading a bill is extraction, not reasoning; low keeps thinking short.
    'effort' => env('BILL_AI_EFFORT', 'low'),

    'max_tokens' => (int) env('BILL_AI_MAX_TOKENS', 16000),

    // On a safety decline the API re-runs the bill on another model inside
    // the same call instead of returning nothing.
    'fallbacks' => (bool) env('BILL_AI_FALLBACKS', true),

    // US$ per million tokens, for the per-bill cost we store. Cache writes are
    // the 5-minute TTL rate (1.25x input).
    'prices' => [
        'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00, 'cache_write' => 2.50, 'cache_read' => 0.10],
        'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50, 'cache_write' => 0.125, 'cache_read' => 0.01],
        'claude-opus-5-5' => ['input' => 4.00, 'output' => 20.00, 'cache_write' => 5.00, 'cache_read' => 0.20],
    ],

    // The API refuses images over 5 MB; PDFs may be larger.
    'max_pdf_kb' => 10240,
    'max_image_kb' => 5120,

    /*
     * The no-login test page at /bill_test/{token}. Off unless enabled; each
     * link is created with `php artisan bill-test:link`.
     */
    'test' => [
        'enabled' => (bool) env('BILL_TEST_ENABLED', false),
        'daily_limit' => (int) env('BILL_TEST_DAILY_LIMIT', 30),
    ],

    /*
     * The public demo at /smart-inputs: a visitor verifies their email with
     * a one-time code and can then have a small number of bills read. Off
     * unless enabled, like the test page.
     */
    'smart_inputs' => [
        'enabled' => (bool) env('SMART_INPUTS_ENABLED', false),

        // Per email address, ever. Removed bills still count.
        'bills_per_lead' => (int) env('SMART_INPUTS_BILLS_PER_LEAD', 2),

        // Across all visitors, so a burst of sign-ups cannot run up the bill.
        'daily_limit' => (int) env('SMART_INPUTS_DAILY_LIMIT', 100),

        // Who hears about each new lead and each bill they upload.
        'notify' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'SMART_INPUTS_NOTIFY', 'bhavik@menetzero.com,menetzero@gmail.com'
        ))))),

        'contact_email' => env('SMART_INPUTS_CONTACT_EMAIL', 'bhavik@menetzero.com'),
        'website_url' => env('SMART_INPUTS_WEBSITE_URL', 'https://menetzero.com'),

        'otp_minutes' => 10,
        'otp_max_attempts' => 5,
        'otp_resend_seconds' => 60,

        // How long a verified browser stays signed in to the demo.
        'session_days' => 7,
    ],

    /*
     * "Upload bill" inside the app: a signed-in company uploads a bill,
     * checks what was read and saves it into its emissions. Off unless
     * enabled, so it can go live together with the pricing pages that
     * advertise the allowances below.
     */
    'app' => [
        'enabled' => (bool) env('BILLS_APP_ENABLED', false),
    ],

    /*
     * Bills a company can have read per subscription year, by package. The
     * pricing pages show these and the in-app upload enforces them, so this
     * is the one place to change them. -1 is unlimited (fair use). A bill
     * counts once it has been read; a failed read does not count.
     *
     * At about US$0.05 a bill at most, a full allowance costs 2-4% of the
     * package price.
     */
    'allowances' => [
        'client_free' => 3,
        'client_essential' => 60,
        'client_carbon' => 600,
        'client_esg' => 1200,
        'client_enterprise' => -1,
        // Retired packages that existing companies may still be on.
        'client_esg_starter' => 600,
        'client_esg_complete' => 1200,
    ],

    // Extra bills on top of the package allowance, valid until the end of the
    // subscription term they were bought in. Sold to paid packages only: a
    // Free company is better served by upgrading.
    'top_up' => [
        'bills' => (int) env('BILL_TOP_UP_BILLS', 500),
        'price_aed' => (int) env('BILL_TOP_UP_PRICE_AED', 199),
    ],

];
