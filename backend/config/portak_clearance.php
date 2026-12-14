<?php

return [
    // PROPOSAL (O35): document kinds the customer may upload, and which of them must be present before review starts.
    'document_kinds' => ['commercial_invoice', 'packing_list', 'bill_of_lading', 'certificate_of_origin', 'import_licence', 'other'],
    'required_kinds' => ['commercial_invoice', 'packing_list', 'bill_of_lading'],
    'max_duty_lines' => 30,
];
