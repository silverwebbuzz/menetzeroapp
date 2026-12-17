<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'google_analytics' => [
        'measurement_id' => env('GOOGLE_ANALYTICS_ID', 'G-WRVEYERGZL'),
    ],

    /*
     * ElevenLabs conversational help widget ("Misi").
     * The agent id is public by design — it ships in client-side markup. Abuse is
     * prevented by the host allowlist in the ElevenLabs dashboard, not by secrecy.
     * Leave ELEVENLABS_AGENT_ID unset to disable the widget entirely.
     */
    'elevenlabs' => [
        'agent_id' => env('ELEVENLABS_AGENT_ID'),
    ],

    /*
     * Claude API (platform.claude.com). The key belongs to the
     * "menetzero-bill-extraction" workspace, whose spend limit caps what the
     * bill reader can cost. Leave it unset and AI features report that they
     * are not configured instead of calling out.
     */
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        // A two-page PDF takes 10-40 s; shared hosting kills requests past ~3 min.
        'timeout' => (float) env('ANTHROPIC_TIMEOUT', 150),
    ],

];
