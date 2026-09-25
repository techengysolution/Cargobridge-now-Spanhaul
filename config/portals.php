<?php

return [
    'owner_domain' => env('PORTAL_OWNER_DOMAIN', 'control.techengysolutions.com'),
    // The staff portal answers on the service address itself. The owner asked for
    // the separate freight subdomain to go: one address for the company, with the
    // owner console and the importer portal still on their own hosts.
    'staff_domain' => env('PORTAL_STAFF_DOMAIN', 'spanhaul.techengysolutions.com'),
    // Hosts the staff portal used to answer on. They still answer — with a permanent
    // redirect carrying the path and query — so a bookmark on a warehouse phone or a
    // home-screen shortcut keeps working instead of dying at a dead address.
    'staff_retired_domains' => array_values(array_filter(array_map('trim', explode(
        ',',
        (string) env('PORTAL_STAFF_RETIRED_DOMAINS', 'freight.techengysolutions.com,staff.techengysolutions.com')
    )))),
    'customer_domain' => env('PORTAL_CUSTOMER_DOMAIN', 'track.techengysolutions.com'),
    // Service domain (app entry, redirects). Moving from cargo to spanhaul.
    'legacy_domain' => env('PORTAL_LEGACY_DOMAIN', 'spanhaul.techengysolutions.com'),
    // The previous service address, kept forwarding during the switch.
    'old_domain' => env('PORTAL_OLD_DOMAIN', 'cargo.techengysolutions.com'),
];
