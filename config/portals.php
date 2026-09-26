<?php

return [
    'owner_domain' => env('PORTAL_OWNER_DOMAIN', 'control.techengysolutions.com'),
    // The staff portal has a host of its own, and answers for nothing else.
    //
    // 25 Sep 2026: it moved onto the service address (one address to remember).
    // 26 Sep 2026: the owner reversed that — *"It seems the staff portal is now
    // hosted on the public domain, that and it alone is supposed to be on the
    // freight.techengysolutions.com."* The service address is the company's
    // public address (business card, invoice, email signature), so a staff
    // sign-in there is the wrong thing for a visitor to meet; and each portal
    // having its own host is what keeps the host boundaries honest. Staff
    // bookmarks from the day it lived on the service address still work: that
    // host forwards a staff path to this one, path and query intact.
    'staff_domain' => env('PORTAL_STAFF_DOMAIN', 'freight.techengysolutions.com'),
    // Hosts the staff portal used to answer on. They still answer — with a permanent
    // redirect carrying the path and query — so a bookmark on a warehouse phone or a
    // home-screen shortcut keeps working instead of dying at a dead address.
    // freight… left this list on 26 September: it is the staff address again.
    'staff_retired_domains' => array_values(array_filter(array_map('trim', explode(
        ',',
        (string) env('PORTAL_STAFF_RETIRED_DOMAINS', 'staff.techengysolutions.com')
    )))),
    'customer_domain' => env('PORTAL_CUSTOMER_DOMAIN', 'track.techengysolutions.com'),
    // Service domain (app entry, redirects). Moving from cargo to spanhaul.
    'legacy_domain' => env('PORTAL_LEGACY_DOMAIN', 'spanhaul.techengysolutions.com'),
    // The previous service address, kept forwarding during the switch.
    'old_domain' => env('PORTAL_OLD_DOMAIN', 'cargo.techengysolutions.com'),
];
