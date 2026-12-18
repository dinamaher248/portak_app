<?php

return [
    'types' => [
        'quote_issued' => ['title' => 'Your quotation is ready', 'body' => 'Quotation :reference is waiting for your decision.'],
        'shipment_status_changed' => ['title' => 'Shipment update', 'body' => 'Shipment :tracking_number has a new status.'],
        'request_info_needed' => ['title' => 'More information needed', 'body' => 'Request :reference needs more information from you.'],
        'transport_offer_received' => ['title' => 'New transport job', 'body' => 'Shipment :tracking_number is offered to your company.'],
        'transport_trip_assigned' => ['title' => 'New trip assigned', 'body' => 'You were assigned a trip for shipment :tracking_number. Please accept or reject it.'],
        'transport_trip_rejected' => ['title' => 'Driver rejected the trip', 'body' => 'The driver rejected the trip for shipment :tracking_number. Assign another driver.'],
        'clearance_case_assigned' => ['title' => 'New clearance case', 'body' => 'Shipment :tracking_number was assigned to your office for customs clearance.'],
        'clearance_documents_needed' => ['title' => 'Documents needed', 'body' => 'Shipment :tracking_number needs customs documents from you.'],
        'clearance_duties_assessed' => ['title' => 'Customs duties assessed', 'body' => 'Customs duties were assessed for shipment :tracking_number.'],
        'wallet_credited' => ['title' => 'Wallet credited', 'body' => ':amount :currency was added to your wallet.'],
        'payment_completed' => ['title' => 'Payment completed', 'body' => 'Payment of :amount :currency for shipment :tracking_number was completed.'],
        'settlement_paid' => ['title' => 'Settlement paid', 'body' => 'Settlement :settlement_id was paid. Reference: :reference.'],
        'bl_verified' => ['title' => 'Bill of Lading verified', 'body' => 'The Bill of Lading of request :reference was verified.'],
        'bl_rejected' => ['title' => 'Bill of Lading needs correction', 'body' => 'The Bill of Lading of request :reference was rejected. Please correct it and resubmit.'],
        'shipment_departed' => ['title' => 'Shipment departed', 'body' => 'Shipment :tracking_number has departed :location.'],
        'shipment_eta_changed' => ['title' => 'Arrival date changed', 'body' => 'The expected arrival of shipment :tracking_number is now :eta.'],
        'shipment_arrived' => ['title' => 'Shipment arrived', 'body' => 'Shipment :tracking_number has arrived :location.'],
        'sourcing_assigned' => ['title' => 'New sourcing job', 'body' => 'Sourcing job :reference was assigned to your organisation.'],
        'sourcing_clarification_asked' => ['title' => 'Question from Portak', 'body' => 'Portak asked a question on sourcing job :reference.'],
    ],
];
