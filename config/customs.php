<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Customs clearance stages
    |--------------------------------------------------------------------------
    |
    | The stages a consignment passes through at the port, written the way the
    | people at the port talk about them rather than the way a database would.
    | Spanhaul does not have a feed from ICUMS (Ghana's customs single-window);
    | the clearing agent and the Ghana team record each stage as it happens,
    | and the importer is told from here.
    |
    | The order matters: a stage can only move forward, except that a mistake
    | can be corrected by recording an earlier stage with a note, which is
    | logged like everything else.
    */
    'stages' => [
        'lodged' => 'Declaration lodged',
        'valued' => 'Being valued',
        'duty_assessed' => 'Duty assessed',
        'duty_paid' => 'Duty paid',
        'examination' => 'Under examination',
        'released' => 'Released by customs',
        'ready_for_collection' => 'Ready for collection',
    ],

    /*
    |--------------------------------------------------------------------------
    | Who is told, and how
    |--------------------------------------------------------------------------
    |
    | The owner's rule: an importer is not shouted at through every stage of
    | clearing. The working stages of customs are quiet — the importer sees
    | them in their portal whenever they look, but no SMS is sent. Only the
    | two moments they can act on are sent as a text message.
    |
    | 'app' is always included whatever the list says, because a quiet stage
    | still has to be visible in the portal. Removing it here would leave an
    | importer with no record of the stage at all.
    |
    | The same shape governs the older package status 'customs_clearance',
    | which is the moment a package enters clearing: see
    | 'package_status_channels' below.
    */
    'channels' => [
        'lodged' => ['app'],
        'valued' => ['app'],
        'duty_assessed' => ['app'],
        'duty_paid' => ['app'],
        'examination' => ['app'],
        'released' => ['app', 'sms'],
        'ready_for_collection' => ['app', 'sms'],
    ],

    /*
    | Package status changes that carry their own channel rule. Anything not
    | listed keeps the customer's own preference, exactly as before.
    */
    'package_status_channels' => [
        'customs_clearance' => ['app'],
    ],

    /*
    |--------------------------------------------------------------------------
    | ICUMS
    |--------------------------------------------------------------------------
    |
    | The official customs declaration-tracking page. There is no API behind
    | it and it refuses automated requests, so Spanhaul links to it rather
    | than reading it: the importer or a staff member opens the official page
    | in one tap, and Spanhaul never presents an unverified status as if it
    | came from customs.
    */
    'icums' => [
        'tracking_url' => 'https://external.unipassghana.com/cl/dl/declaration/tracking/selectDeclarationTrackingList.do?decorator=popup&MENU_ID=II',
        'label' => 'Check on ICUMS',
    ],

    /*
    | The risk colour customs assigns to a consignment. Red means the
    | container is physically examined, which is what importers want to know
    | early because it adds days.
    */
    'risk_channels' => [
        'green' => 'Green — no examination',
        'yellow' => 'Yellow — documentary check',
        'red' => 'Red — physical examination',
    ],
];
