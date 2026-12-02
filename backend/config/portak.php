<?php

return [
    // Current public API version (matches the /api/v1 prefix).
    'api_version' => 'v1',

    // Locales accepted through the Accept-Language header.
    'supported_locales' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('APP_SUPPORTED_LOCALES', 'en,ar'))
    ))),
];
