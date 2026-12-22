<?php

/*
| Step 10 (D10-05 / D10-06). Operations settings; none of it changes business behaviour.
*/
return [
    // One line per API request in the log (method, route TEMPLATE, status, duration, request id, user id). Never the query
    // string, headers or body, so no token/OTP/phone can reach the log through it.
    'access_log' => env('PORTAK_ACCESS_LOG', true),

    // Requests slower than this are logged at warning level (ms).
    'slow_request_ms' => (int) env('PORTAK_SLOW_REQUEST_MS', 1500),

    // A scheduled command is STALE when it has not succeeded for longer than this many minutes. About 3x its schedule
    // interval, so one missed run is not an alert but two are. Keys are the artisan command names.
    'schedule' => [
        'portak:transport:expire' => 10,   // every minute
        'portak:wallet:expire' => 20,      // every 5 minutes
        'portak:quotes:expire' => 45,      // every 15 minutes
        'portak:sourcing:sync' => 180,     // hourly
        'portak:wallet:reconcile' => 1560, // daily 03:00, +2h slack
    ],

    // After a deploy the first runs have not happened yet: "never run" is only an alert once the table is older than this.
    'schedule_grace_minutes' => (int) env('PORTAK_SCHEDULE_GRACE_MINUTES', 30),
];
