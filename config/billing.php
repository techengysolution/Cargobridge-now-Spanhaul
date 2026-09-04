<?php

return [
    // Usage-based platform billing (v2 pricing): companies pay for what moves.
    'currency' => env('BILLING_CURRENCY', 'GHS'),

    'units' => [
        'shipment' => (float) env('BILLING_SHIPMENT_UNIT', 1.00),
        'sms' => (float) env('BILLING_SMS_UNIT', 0.10),
        'whatsapp' => (float) env('BILLING_WHATSAPP_UNIT', 0.20),
    ],

    // Monthly shipment volume => discounted per-shipment unit price.
    'shipment_rebates' => [
        2000 => 0.75,
        5000 => 0.50,
    ],

    // Annual/top-up credit bonus.
    'topup_bonus' => (float) env('BILLING_TOPUP_BONUS', 0.10),
];
