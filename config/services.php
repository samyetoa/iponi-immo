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

    'sms' => [
        // 'log' writes codes to storage/logs/laravel.log. Add a real provider before production.
        'driver' => env('SMS_DRIVER', 'log'),
        // For now everyone's sign-in code is 123456 and nothing is sent, until the new SMS provider is connected.
        // Before real use: set LOGIN_CODE_FIXED=off (or drop the default) to get random codes, sent to the user.
        'fixed_code' => env('LOGIN_CODE_FIXED', '123456'),
    ],

    // Used when SMS_DRIVER=telnyx. TELNYX_FROM: a Telnyx number (+1...) or an alphanumeric sender ID.
    'telnyx' => [
        'key' => env('TELNYX_API_KEY'),
        'from' => env('TELNYX_FROM'),
        'messaging_profile_id' => env('TELNYX_MESSAGING_PROFILE_ID'),
    ],

    // Cloudflare Turnstile CAPTCHA on the login form. Leave the secret empty to switch it off (local dev, tests).
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'payment_mail_test_to' => env('PAYMENT_MAIL_TEST_TO'),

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

];
