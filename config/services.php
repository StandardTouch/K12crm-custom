<?php

return [

    'ai' => [
        'default_spend_cap_usd' => (float) env('AI_DEFAULT_SPEND_CAP_USD', 25),
    ],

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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 20),
    ],
    // OpenRouter gives access to many models through one key. The model is chosen per school in Settings > AI.
    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'base' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'default_model' => env('OPENROUTER_MODEL', 'anthropic/claude-haiku-4.5'),
    ],

    // Hermes is installed at deploy. Details can also be entered per school in Settings > AI > Hermes.
    'hermes' => [
        'base_url' => env('HERMES_BASE_URL'),
        'admin_key' => env('HERMES_ADMIN_KEY'),
        'route_pattern' => env('HERMES_ROUTE_PATTERN', '/p/school-{id}/v1'),
        // Hermes school ids for the demo schools, by CRM slug. Any other school uses its slug unless set in Settings.
        'school_refs' => ['al-basma' => 'pilot-a', 'tarbiyah-al-islamiyah' => 'pilot-b'],
        'cf_access_client_id' => env('HERMES_CF_ACCESS_CLIENT_ID'),
        'cf_access_client_secret' => env('HERMES_CF_ACCESS_CLIENT_SECRET'),
    ],
];
