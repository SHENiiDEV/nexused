<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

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

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
    ],

    'corefy' => [
        'api_url' => env('COREFY_API_URL', 'https://api.sterling-pay.com'),
        'account_id' => env('COREFY_ACCOUNT_ID'),
        'api_key' => env('COREFY_API_KEY'),
        'webhook_secret' => env('COREFY_WEBHOOK_SECRET', env('COREFY_SECRET_KEY', 'your_webhook_secret')),
        'secret_key' => env('COREFY_SECRET_KEY', env('COREFY_WEBHOOK_SECRET', 'your_webhook_secret')),
        'service' => env('COREFY_SERVICE', 'payment_card_eur_hpp'),
        'currency' => env('COREFY_CURRENCY', 'EUR'),
        'test_mode' => filter_var(env('COREFY_TEST_MODE', false), FILTER_VALIDATE_BOOLEAN),
        'commerce_id' => env('COREFY_COMMERCE_ID'),
    ],

    'paytech' => [
        'api_url' => env('PAYTECH_API_URL', 'https://engine-sandbox.pay.tech'),
        'api_key' => env('PAYTECH_API_KEY'),
        'signing_key' => env('PAYTECH_SIGNING_KEY'),
        'payment_method' => env('PAYTECH_PAYMENT_METHOD', 'BASIC_CARD'),
        'currency' => env('PAYTECH_CURRENCY', 'EUR'),
        'sandbox' => filter_var(env('PAYTECH_SANDBOX', true), FILTER_VALIDATE_BOOLEAN),
    ],

];
