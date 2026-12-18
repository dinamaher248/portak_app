<?php

/*
| Path 1 sourcing (China Partner) and Path 2 Bill of Lading (Step 09). All values are PROPOSED defaults (docs/14); none is a business ruling.
*/
return [
    // Currencies a China Partner may quote in (D9-07). Portak staff set the customer price themselves; there is NO automatic conversion.
    'quotation_currencies' => ['CNY', 'USD'],

    // How long a partner quotation may stay valid at most, and the limits of its content.
    'quotation' => ['max_validity_days' => 60, 'max_items' => 20, 'max_lead_time_days' => 365],

    // Messages in a clarification thread.
    'clarification' => ['max_length' => 1000],

    // The only specification fields a partner ever sees (D9-04): never the customer's name, phone or organisation.
    'spec_fields' => ['product_name', 'product_description', 'quantity', 'delivery_city'],
    'spec_file_field' => 'specification_files',

    // Bill of Lading.
    'bl' => ['file_field' => 'bill_of_lading', 'max_containers' => 50],

    // Tracking events staff may record (manual source first, D9-17) and the ones the customer is told about.
    'tracking' => [
        'types' => ['departed', 'in_transit', 'transshipment', 'delay', 'eta_changed', 'arrived', 'other'],
        'notify' => ['departed' => 'shipment_departed', 'eta_changed' => 'shipment_eta_changed', 'arrived' => 'shipment_arrived'],
    ],
];
