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

    // Nilai dari panel admin (Integrations) mengatasi nilai .env di bawah.
    'chip' => [
        'url' => 'https://gate.chip-in.asia/api/v1',
        'brand_id' => env('CHIP_BRAND_ID'),
        'secret' => env('CHIP_SECRET_KEY'),
        // Halaman bayaran ujian apabila CHIP belum disambungkan. Tidak pernah aktif dalam production.
        'simulate' => env('CHIP_SIMULATE', false),
        // Diisi oleh panel apabila webhook didaftarkan dengan CHIP.
        'webhook_id' => null,
        'webhook_key' => null,
    ],

    'whatsapp' => [
        'url' => 'https://graph.facebook.com/v26.0',
        'phone_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_TOKEN'),
    ],

];
