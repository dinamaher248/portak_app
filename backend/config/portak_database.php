<?php

return [
    // The role the HTTP/queue runtime connects as (Step 03). RLS only protects when the runtime role is NOT a
    // superuser, NOT BYPASSRLS and NOT the table owner. Provisioned by database/provisioning/postgres-roles.sql.
    'runtime_role' => env('DB_RUNTIME_ROLE', 'portak_app'),
    'owner_role' => env('DB_OWNER_ROLE', 'portak_owner'),

    // Readiness fails when the connected role bypasses RLS. null = enforce everywhere except local/testing.
    'require_restricted_role' => env('PORTAK_REQUIRE_RESTRICTED_DB_ROLE'),
];
