<?php

return [
    'sales_enquiry_recipient' => env('SALES_ENQUIRY_TO', 'info@techengysolutions.com'),

    // GA4 is dormant until the owner supplies a Measurement ID. The dataLayer
    // is always initialised so events are captured by any future tag.
    'ga_id' => env('GA_MEASUREMENT_ID'),
];
