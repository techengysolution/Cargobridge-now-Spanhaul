<?php

return [
    'sales_enquiry_recipient' => env('SALES_ENQUIRY_TO', 'info@techengysolutions.com'),

    // GA4 is dormant until the owner supplies a Measurement ID. The dataLayer
    // is always initialised so events are captured by any future tag.
    'ga_id' => env('GA_MEASUREMENT_ID'),

    /*
    |----------------------------------------------------------------------------
    | Public FAQ (marketing.faq) and the landed-cost estimator assumptions
    |----------------------------------------------------------------------------
    | Kept server-side so /faq, its JSON-LD and future email templates all
    | quote the same answers, and so a copy change never needs a JS rebuild.
    */
    'faq_groups' => [
        [
            'id' => 'getting-started',
            'title' => 'Getting started',
            'items' => [
                ['question' => 'What does it take to start using Spanhaul?', 'answer' => 'Your cargo-cutoff rhythm, the staff roles that touch each shipment, and a phone number per importer. Setup is done with you on a call; there is no software to install — the whole system runs in the browser on any phone.'],
                ['question' => 'Do my importers need accounts and passwords?', 'answer' => 'No. Importers are linked by their Ghana phone number. They sign in with an SMS code, and can add a 4-digit PIN for faster return visits. Invite links expire on their own after 24 hours.'],
                ['question' => 'Can we use it for both air and sea cargo?', 'answer' => 'Yes — every shipment record carries its method, and loading schedules, cutoffs and chargeable-weight rules are tracked per lane for both air consolidation and sea LCL.'],
                ['question' => 'What happens to our data if we stop?', 'answer' => 'Your operating record stays yours: packages, charges and documents remain exportable for your company. Nothing is locked in, and nothing is sold on.'],
            ],
        ],
        [
            'id' => 'tracking',
            'title' => 'Tracking for importers',
            'items' => [
                ['question' => 'How does an importer get their tracking number?', 'answer' => 'The shipping company assigns it when the package is booked — usually the courier or container reference. Share that number, or the tracking link from any update, and the importer sees live status without installing anything.'],
                ['question' => 'How accurate are the estimated dates?', 'answer' => 'Dates come from the shipping company’s published loading schedule and every status update your team enters — cutoff, departure, arrival, clearing, ready for collection. They change honestly when the cargo changes; there is no third-party guesswork in between.'],
                ['question' => 'What if a package is delayed or held?', 'answer' => 'Delays are a status like any other: your team logs it, every linked importer sees it immediately in the portal and by SMS. Raising a problem from the portal sends it to the right desk at the shipping company.'],
                ['question' => 'Can I share tracking with someone else?', 'answer' => 'Yes. The tracking link is read-only and opens on the package it belongs to — send it to a relative collecting on your behalf.'],
            ],
        ],
        [
            'id' => 'billing',
            'title' => 'Charges and payments',
            'items' => [
                ['question' => 'Why doesn’t Spanhaul publish a price list?', 'answer' => 'Because a fair quote depends on the operation: volume, roles, lanes and rollout support. You get one clear scope after a short workflow review, not an invented tier.'],
                ['question' => 'Does Spanhaul take a cut of importer payments?', 'answer' => 'No platform percentage is taken from importer payments at launch. Where online payment is activated, the payment provider’s own fees apply — settled straight to the named shipping company.'],
                ['question' => 'How do shipping companies bill importers?', 'answer' => 'Confirmed charges live on the shipment record; a consolidated bill can be sent with a due date, and reminders follow until it is paid. Both the China and Ghana teams see the same balance.'],
            ],
        ],
        [
            'id' => 'notifications',
            'title' => 'Notifications and privacy',
            'items' => [
                ['question' => 'How will I be notified?', 'answer' => 'Every status change lands in the importer portal and goes out by SMS to the linked phone number. WhatsApp updates join automatically once Meta approves the business templates — no action needed from you when that happens.'],
                ['question' => 'Is my shipment data private?', 'answer' => 'Yes. Each company sees only its own cargo, staff and importers; importers see only their own packages. There is no public leaderboard, no advertising trackers on the customer portal, and staff sign-in lives on a separate host that search engines never index.'],
                ['question' => 'Can our team export reports?', 'answer' => 'Package and billing exports are built in for staff and owner roles — schedules, usage and consolidated bills export cleanly for your own record-keeping.'],
            ],
        ],
    ],

    'estimator' => [
        // Basis: AFTER DEPARTURE, Guangzhou/Yiwu → Tema.
        //
        // These were realistic placeholders (gap item T16) that disagreed with
        // the rest of the product: they claimed 5–9 air / 32–42 sea door-to-port,
        // while the importer assistant and both chatbots say 7–12 / 35–45 after
        // departure. Door-to-port cannot be shorter than departure-to-port, so
        // the two sets could not both be true. The numbers below are the ones
        // corroborated in three independent places (PortalAssistant, AiChatbot,
        // CustomerAiChatbot) and in the zh translation, and every public surface
        // now states the same basis. Operations should still confirm the real
        // lane windows before any paid campaign (T16 remains open for sign-off).
        'air' => ['label' => 'Air consolidation', 'volumetric_divisor' => 167, 'transit_days_min' => 7, 'transit_days_max' => 12],
        'sea' => ['label' => 'Sea (LCL container)', 'volumetric_divisor' => 1000, 'transit_days_min' => 45, 'transit_days_max' => 50],
        'note' => 'Chargeable weight follows the industry IATA/CMS convention (1 m³ = 167 kg by air, 1 m³ = 1000 kg by sea). Transit days are counted after departure from Guangzhou/Yiwu to Tema, the same basis the importer portal states; your shipping company quotes the real money — this tool only sizes the shipment.',
    ],
];
