<?php

return [
    // PROPOSAL (O72): minutes a deduction request stays approvable. After that it expires and a new one is needed.
    'deduction_ttl_minutes' => 10,
    // Customers may hold a wallet in these currencies only (SDG for Sudan; more come with country packs).
    'currencies' => ['SDG'],
    // Deposit methods staff may record today. Gateways / cards are OPEN (O73): hidden until decided.
    'deposit_methods' => ['bank_transfer', 'cash', 'other'],
    'max_amount_minor' => 1_000_000_000_000,
];
