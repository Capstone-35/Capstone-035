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
    ],

    'whatsapp' => [
        'driver' => strtolower(trim((string) env('WHATSAPP_DRIVER', 'mock'), " \t\n\r\0\x0B\"'")),
        'sender' => trim((string) env('WHATSAPP_SENDER', '083128848371'), " \t\n\r\0\x0B\"'"),
        'api_url' => trim((string) env('WHATSAPP_API_URL', 'https://api.fonnte.com/send'), " \t\n\r\0\x0B\"'"),
        'token' => trim((string) env('WHATSAPP_API_TOKEN', ''), " \t\n\r\0\x0B\"'"),
        'country_code' => trim((string) env('WHATSAPP_COUNTRY_CODE', '62'), " \t\n\r\0\x0B\"'"),
    ],

];
