<?php

return [
    'owner_domain' => env('PORTAL_OWNER_DOMAIN', 'control.techengysolutions.com'),
    'staff_domain' => env('PORTAL_STAFF_DOMAIN', 'freight.techengysolutions.com'),
    'staff_legacy_domain' => env('PORTAL_STAFF_LEGACY_DOMAIN', 'staff.techengysolutions.com'),
    'customer_domain' => env('PORTAL_CUSTOMER_DOMAIN', 'track.techengysolutions.com'),
    // Service domain (app entry, redirects). Moving from cargo to spanhaul.
    'legacy_domain' => env('PORTAL_LEGACY_DOMAIN', 'spanhaul.techengysolutions.com'),
    // The previous service address, kept forwarding during the switch.
    'old_domain' => env('PORTAL_OLD_DOMAIN', 'cargo.techengysolutions.com'),
];
