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

    'anthropic' => ['key' => env('ANTHROPIC_API_KEY')],
    'groq' => ['key' => env('GROQ_API_KEY')],
    'chat' => [
        'model_prices' => [
            'groq' => [
                'openai/gpt-oss-20b' => ['input' => 0.075, 'cache_read' => 0.075, 'cache_write' => 0.075, 'output' => 0.30],
                'openai/gpt-oss-120b' => ['input' => 0.15, 'cache_read' => 0.15, 'cache_write' => 0.15, 'output' => 0.60],
            ],
            'anthropic' => [
                'claude-opus-5-5' => ['input' => 4, 'cache_read' => 0.20, 'cache_write' => 5, 'output' => 20],
            ],
        ],
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    'whatsapp' => [
        'api_url' => env('WA_API_URL', 'https://api-wa.greenenergiutama.cloud/api/v1'),
        'api_key' => env('WA_API_KEY'),
        'session_id' => env('WA_SESSION_ID', 'Test'),
        'group_id' => env('WA_GROUP_ID'),
        'agency_review_mode' => env('PARTNER_REVIEW_NOTIFICATION_MODE', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true) ? 'log' : 'live'),
        'agency_review_test_recipient' => env('PARTNER_REVIEW_TEST_RECIPIENT'),
    ],

    'doku' => [
        'enabled' => env('DOKU_ENABLED', false),
        'environment' => env('DOKU_ENVIRONMENT', 'sandbox'),
        'client_id' => env('DOKU_CLIENT_ID'),
        'secret_key' => env('DOKU_SECRET_KEY'),
        'timeout' => (int) env('DOKU_TIMEOUT', 15),
        'connect_timeout' => (int) env('DOKU_CONNECT_TIMEOUT', 5),
    ],

    'xendit' => [
        'secret_key' => env('XENDIT_SECRET_KEY'),
        'public_key' => env('XENDIT_PUBLIC_KEY'),
        'webhook_token' => env('XENDIT_WEBHOOK_TOKEN'),
    ],

];
