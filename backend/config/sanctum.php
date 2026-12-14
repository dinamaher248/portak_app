<?php

/*
| Bearer-token authentication only: no SPA/cookie (stateful) mode and no session guard fallback.
| Tokens are created exclusively by App\Modules\Auth\Services\TokenIssuer, which sets the expiry
| and the exact abilities. Do not publish Sanctum's own migration: the table is created by
| app/Modules/Auth/Database/Migrations.
*/
return [
    'stateful' => [],
    'guard' => [],
    'expiration' => null,
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),
];
