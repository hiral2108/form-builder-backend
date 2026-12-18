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
        'webhook_url' => env('SLACK_WEBHOOK_URL'),
        'channel' => env('SLACK_CHANNEL', '#dev-updates'),
        'test_message' => env('TEST_MESSAGE', true),
        'test_mail' => env('TEST_MAIL', true),
    ],

    'shopify' => [
        'key' => env('SHOPIFY_APP_KEY'),
        'secret' => env('SHOPIFY_APP_SECRET_KEY'),
        'scope' => env('SHOPIFY_APP_SCOPE'),
        'name' => env('SHOPIFY_APP_NAME'),
        'version' => env('API_VERSION'),
        'graphic_version' => env('GRAPHICVERSION'),
        'auth_url' => env('SHOPIFY_AUTH_URL'),
        'extension_id' => env('EXTENSION_ID'),
        'test_mode' => env('TEST_MODE'),
        'trial_days' => env('TRIAL_DAYS'),
        'frontend_url' => env('FRONTEND_URL'),
        'image_url' => env('APP_IMAGE_URL'),
        'logo_url' => env('LOGO_URL'),
    ],

];
