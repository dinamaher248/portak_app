<?php

/*
| Shipments, requests and quotations (Step 06). All values are PROPOSED defaults (docs/11); none is a business ruling.
*/
return [
    // Entry paths a customer may START today. Step 09 (D9-01) opened Path 1 (China Partner) and Path 2 (B/L).
    'enabled_paths' => ['already_purchased', 'new_importer', 'already_shipped'],

    // Currency a request is priced in, per country (D6-10). Customers never choose the currency.
    'country_currency' => ['SD' => 'SDG'],

    'quote' => [
        // Staff review the draft and issue it (O24 proposal). true = the system issues the built quote on submission.
        'auto_issue' => (bool) env('PORTAK_QUOTE_AUTO_ISSUE', false),
        // How long an issued quote stays acceptable (O26 proposal).
        'validity_days' => (int) env('PORTAK_QUOTE_VALIDITY_DAYS', 7),
        'max_lines' => 30,
    ],

    // Stages whose owning module does not exist yet: refused with `stage_requires_module`. Step 07 cleared the transport
    // and clearance stages; Step 08 cleared `closed` (it now needs every charge paid or voided: `charges_outstanding`).
    'gated_stages' => [],

    // Stages written ONLY by their owning module (transport trips, customs clearance) through
    // ShipmentLifecycleService::advanceBySystem(): staff cannot set them by hand (`409 stage_managed_by_module`).
    'module_stages' => ['customs_hold', 'customs_released', 'transport_assigned', 'inland_in_transit', 'delivered'],

    // Which fulfilment service owns which lifecycle stages (docs/06). `shipment_insurance` is an overlay: no stage.
    'stage_owners' => [
        'international_transit' => ['sea_freight', 'shipment_follow_up'],
        'arrived' => ['sea_freight', 'shipment_follow_up'],
        'in_clearance' => ['customs_clearance'],
        'customs_hold' => ['customs_clearance'],
        'customs_released' => ['customs_clearance'],
        'transport_assigned' => ['inland_transport'],
        'inland_in_transit' => ['inland_transport'],
        'delivered' => ['inland_transport'],
    ],
];
