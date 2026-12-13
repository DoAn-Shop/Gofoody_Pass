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

    // Cấu hình công khai của Firebase Web SDK cho trang /admin/chat; khóa bí mật (service account) không nằm ở đây.
    // Web OAuth Client ID (công khai, không phải secret) – giá trị `aud` bắt buộc của Google ID token.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'firebase_web' => [
        'apiKey' => env('FIREBASE_WEB_API_KEY'),
        'appId' => env('FIREBASE_WEB_APP_ID'),
        'messagingSenderId' => env('FIREBASE_MESSAGING_SENDER_ID'),
        'projectId' => env('FIREBASE_PROJECT_ID'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
