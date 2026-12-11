<?php

/*
| Private file storage (Step 04). The registry of PURPOSES is deliberately empty of business purposes: each business
| module registers its own (B/L, customs papers, proof of delivery ... see O14/O23). A purpose defines what may be
| uploaded for it:
|
|   'purpose_key' => [
|       'max_kb'    => 5120,                              // required
|       'mimes'     => ['application/pdf', 'image/png'],  // required, matched against the SNIFFED type
|       'audiences' => ['customer_app'],                  // optional; empty/missing = any authenticated audience
|   ]
*/
return [
    'disk' => env('PORTAK_FILES_DISK', 'portak_files'),

    // Signed download links are valid for this many seconds (D4-04: 2 minutes).
    'signed_url_ttl' => (int) env('PORTAK_FILES_URL_TTL', 120),

    'purposes' => [],
];
