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

];
