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

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'fcm' => [
        'server_key' => env('FCM_SERVER_KEY'),
    ],

    'app_config' => [
        'min_supported_version' => env('APP_MIN_SUPPORTED_VERSION', '1.0.0'),
        'latest_version' => env('APP_LATEST_VERSION', '1.0.0'),
        'force_update' => (bool) env('APP_FORCE_UPDATE', false),
        'android_store_url' => env('APP_ANDROID_STORE_URL', 'https://play.google.com/store/apps/details?id=com.peerssports.app'),
        'ios_store_url' => env('APP_IOS_STORE_URL', 'https://apps.apple.com/app/peers-sports'),
        'maintenance' => (bool) env('APP_MAINTENANCE_MODE', false),
        'online_payments_enabled' => (bool) env('ONLINE_PAYMENTS_ENABLED', false),
    ],

];
