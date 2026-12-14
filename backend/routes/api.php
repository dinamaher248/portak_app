<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| API routes (served under /api/v1 - see bootstrap/app.php)
|--------------------------------------------------------------------------
| Each module owns its routes in app/Modules/<Module>/Routes/api.php.
| They are loaded here so they inherit the `api` middleware group and the
| /api/v1 prefix. Do not define business routes in this file.
*/

foreach (glob(app_path('Modules/*/Routes/api.php')) ?: [] as $moduleRoutes) {
    require $moduleRoutes;
}
