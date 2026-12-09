<?php

return [
    // Current public API version (matches the /api/v1 prefix).
    'api_version' => 'v1',

    // Multi-country readiness: Sudan is the first launch country.
    'default_country' => env('PORTAK_DEFAULT_COUNTRY', 'SD'),
    'default_currency' => env('PORTAK_DEFAULT_CURRENCY', 'SDG'),
    'supported_countries' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('PORTAK_SUPPORTED_COUNTRIES', 'SD'))
    ))),

    // Locales accepted through the Accept-Language header.
    'supported_locales' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('APP_SUPPORTED_LOCALES', 'en,ar'))
    ))),
];
