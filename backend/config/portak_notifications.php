<?php

/*
| Notification TYPE registry (Step 04). Shipped empty of business types: each business module registers its own.
| Stored as type + parameters; text is rendered at read time from lang/<locale>/notifications.php
| (`types.<type>.title` / `types.<type>.body`, placeholders :name), so Arabic and English clients both work.
|
|   'shipment_quote_ready' => ['channels' => ['in_app']]   // keys: lowercase letters, digits, underscores
|
| Only the in-app channel exists in Step 04 (D4-07). SMS / WhatsApp / e-mail channels implement
| App\Modules\Notifications\Contracts\NotificationChannel once O38 and the queue-context mechanism are decided.
*/
return [
    'types' => [
        // Step 06: a quotation is ready; the status of a shipment changed; staff need more information.
        'quote_issued' => ['channels' => ['in_app']],
        'shipment_status_changed' => ['channels' => ['in_app']],
        'request_info_needed' => ['channels' => ['in_app']],
        // Step 07: transport and clearance events.
        'transport_offer_received' => ['channels' => ['in_app']],
        'transport_trip_assigned' => ['channels' => ['in_app']],
        'transport_trip_rejected' => ['channels' => ['in_app']],
        'clearance_case_assigned' => ['channels' => ['in_app']],
        'clearance_documents_needed' => ['channels' => ['in_app']],
        'clearance_duties_assessed' => ['channels' => ['in_app']],
        'wallet_credited' => ['channels' => ['in_app']],
        'payment_completed' => ['channels' => ['in_app']],
        'settlement_paid' => ['channels' => ['in_app']],
        // Step 09: Bill of Lading, international tracking, China Partner jobs.
        'bl_verified' => ['channels' => ['in_app']],
        'bl_rejected' => ['channels' => ['in_app']],
        'shipment_departed' => ['channels' => ['in_app']],
        'shipment_eta_changed' => ['channels' => ['in_app']],
        'shipment_arrived' => ['channels' => ['in_app']],
        'sourcing_assigned' => ['channels' => ['in_app']],
        'sourcing_clarification_asked' => ['channels' => ['in_app']],
    ],
];
