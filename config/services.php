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
        // Channels used when a customer has not chosen their own. SMS first:
        // it reaches any handset with zero airtime and needs no Meta approval.
        'default_channels' => array_values(array_filter(array_map('trim', explode(',', env('NOTIFICATION_DEFAULT_CHANNELS', 'sms'))))),
    ],

    'sms' => [
        'provider' => env('SMS_PROVIDER', 'arkesel'),
        'api_key' => env('ARKESEL_API_KEY'),
        'sender_id' => env('SMS_SENDER_ID', 'TECHENGY'),
        'base_url' => env('ARKESEL_BASE_URL', 'https://sms.arkesel.com/sms/api'),

        // Message credits left in the account before somebody is warned. One
        // credit sends one update to a Ghanaian number, so these are "how many
        // more customer updates can go out" — not money. The warning line is
        // set high enough to act on: a quiet week can still use a few hundred.
        'balance_warning' => (float) env('SMS_BALANCE_WARNING', 200),
        'balance_critical' => (float) env('SMS_BALANCE_CRITICAL', 50),
        // How often the balance is asked of the provider (the monitor runs far
        // more often than this on purpose, and reads the stored figure).
        'balance_refresh_minutes' => (int) env('SMS_BALANCE_REFRESH_MINUTES', 180),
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
