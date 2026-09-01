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

    'notifications' => [
        'simulate' => env('NOTIFICATION_SIMULATION', true),
    ],

    'customer_portal' => [
        // Keep false in production until the WhatsApp OTP sender is connected.
        'preview_code' => env('CUSTOMER_OTP_PREVIEW', false),
    ],

    'paystack' => [
        'enabled' => env('PAYSTACK_ENABLED', false),
        'live_approved' => env('PAYSTACK_LIVE_APPROVED', false),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
        // With no platform fee, the shipping-company subaccount bears Paystack's processing fee.
        'fee_bearer' => env('PAYSTACK_FEE_BEARER', 'subaccount'),
    ],

    'whatsapp' => [
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v23.0'),
        'token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'waba_id' => env('WHATSAPP_WABA_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en_US'),
        'templates' => [
            'login_code' => env('WHATSAPP_TEMPLATE_LOGIN_CODE', 'cargobridge_login_code'),
            'shipment_update' => env('WHATSAPP_TEMPLATE_SHIPMENT_UPDATE', 'shipment_update'),
            'payment_update' => env('WHATSAPP_TEMPLATE_PAYMENT_UPDATE', 'payment_update'),
        ],
    ],

];
