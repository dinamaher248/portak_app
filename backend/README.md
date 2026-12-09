# Portak Logistics – Laravel Backend (Phase 1, Step 01: Foundation)

Modular-monolith Laravel API for the Portak Logistics platform. It lives in
`backend/` next to the Flutter app and the legacy Node.js server (`server/`),
neither of which is touched by this backend.

> Only the foundation is implemented: configuration, API conventions, a health
> check and test infrastructure. No business modules yet.

## Architecture documentation

The proposed architecture (China Partner, transport companies & fleet, dynamic
form engine, individual wallet-deduction approvals, tenant isolation, import
lifecycle, ERD, permissions, API contracts, roadmap and open decisions) is in
[`docs/`](docs/README.md). These are proposals; no business module is implemented.

## How this folder is organised

This folder contains **our** files (config, middleware, response conventions,
health module, tests, scripts). The Laravel **framework skeleton** (`artisan`,
`composer.json`, `public/`, `app/Models/User.php`, default migrations, …) is
installed into it by `scripts/bootstrap.*` using Composer, and **never
overwrites** any file that already exists here. After bootstrapping, commit the
generated skeleton and `composer.lock` so the backend is fully reproducible.

## Requirements

- PHP **8.2+** with extensions: `mbstring openssl pdo_pgsql pgsql fileinfo curl tokenizer xml ctype json` and `pdo_sqlite` (used by the test suite)
- Composer 2.x
- PostgreSQL 14+ (local install or Docker)

On Windows, enable the extensions by uncommenting them in your `php.ini`
(e.g. `extension=pdo_pgsql`, `extension=pgsql`, `extension=pdo_sqlite`,
`extension=mbstring`, `extension=fileinfo`, `extension=curl`, `extension=openssl`),
then verify with `php -m`.

## Setup (Windows PowerShell)

```powershell
git fetch origin
git checkout feature/laravel-backend-foundation
cd backend

# 1) Install Laravel skeleton + dependencies, create .env, generate APP_KEY
powershell -ExecutionPolicy Bypass -File .\scripts\bootstrap.ps1

# 2) Create the PostgreSQL role and database (see "PostgreSQL" below), then edit .env

# 3) Run migrations, tests and the dev server
php artisan migrate
php artisan test
php artisan serve
```

Open <http://127.0.0.1:8000/api/v1/health>.

macOS/Linux: `bash scripts/bootstrap.sh` instead of step 1.

<details><summary>Manual alternative to the bootstrap script</summary>

```powershell
cd backend
composer create-project laravel/laravel:^12.0 $env:TEMP\portak-skeleton --no-install --no-scripts
# copy every file from the skeleton that does NOT already exist in backend\ (keep ours)
composer install
Copy-Item .env.example .env
php artisan key:generate
```
</details>

## PostgreSQL

Using `psql` (edit the placeholder password in the SQL file first):

```powershell
psql -U postgres -f .\scripts\setup-database.sql
```

Then set the same values in `backend/.env`:

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=portak_backend
DB_USERNAME=portak_user
DB_PASSWORD=<the password you chose>
```

Quick connectivity check: `php artisan migrate:status`, or call
`GET /api/v1/health/ready` (returns HTTP 503 if the database is unreachable).

`.env` is git-ignored. Only `.env.example` (placeholders) is tracked.

## API conventions

- All routes are served under **`/api/v1`**.
- Success: `{ "success": true, "message": "...", "data": ..., "meta": {...}? }`
- Error: `{ "success": false, "message": "...", "code": "validation_failed", "errors": {...}? }`
  (422 validation, 401, 403, 404, 405, 429, 500 – all JSON for `/api/*`; internals are
  only included when `APP_DEBUG=true`).
- Language: send `Accept-Language: ar` or `en`; the response carries `Content-Language`.
  Messages live in `lang/{en,ar}/api.php`.
- Every response has an `X-Request-Id` header (client-supplied valid ids are echoed);
  the id is added to the log context.
- Default rate limit: 60 requests/minute per user/IP (`api` limiter).
- CORS: no browser origin is allowed unless listed in `CORS_ALLOWED_ORIGINS`.
- Logging: `daily` files in `storage/logs` (`LOG_STACK`, `LOG_DAILY_DAYS`).

### Endpoints (Step 01)

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/v1/health` | Liveness (no database access) |
| GET | `/api/v1/health/ready` | Readiness incl. PostgreSQL check (503 when down) |
| GET | `/up` | Laravel's built-in framework health route |

## Architecture

See [`app/Modules/README.md`](app/Modules/README.md). Business logic goes in module
services (dependency-injected), validation in Form Requests extending
`App\Support\Http\Requests\ApiFormRequest` (deny-by-default `authorize()`), responses
in API Resources via `App\Support\Api\ApiResponse`.

```
app/
  Http/Middleware/          AssignRequestId, SetLocale
  Providers/                ModulesServiceProvider (rate limiter, per-module migrations)
  Support/Api/              ApiResponse, ApiExceptionRenderer
  Support/Http/Requests/    ApiFormRequest
  Modules/System/           health checks (implemented)
  Modules/<Others>/         Auth, Users, Roles, Services, Shipments, Quotes, Payments,
                            Finance, Documents, Drivers, Brokers, Storage, Notifications (empty)
routes/api.php              loads app/Modules/*/Routes/api.php
config/{cors,portak}.php    CORS policy, API version, supported locales
lang/{en,ar}/api.php        translatable API messages
scripts/                    bootstrap.ps1 / bootstrap.sh / setup-database.sql
```

## Tests

```powershell
php artisan test
```

The suite uses **in-memory SQLite** (see `phpunit.xml`), so it needs no PostgreSQL
database; it covers the health endpoints, JSON error envelopes, locale selection,
request ids, validation/authorization conventions and CORS defaults.

## Notes

- The Laravel skeleton ships default `users`, `cache`, `jobs` and `sessions` migrations;
  they are left as-is and will be replaced by the Auth/Users modules in later steps.
- Never commit `.env`, keys, tokens or database passwords.
