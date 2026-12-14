# Modules (Modular Monolith)

One deployable Laravel app, organised into independent modules under
`app/Modules/<Module>` (namespace `App\Modules\<Module>`).

Only `System` (health checks) is implemented in Phase 1 / Step 01. The other
folders are empty placeholders: Auth, Users, Roles, Services, Shipments,
Quotes, Payments, Finance, Documents, Drivers, Brokers, Storage, Notifications,
plus the modules added by the Portak Addendum: Organizations, ChinaPartners,
Transport, Forms, Wallet, Audit.

Architecture, ERD, permissions matrix, API contracts and roadmap: see
[`../../docs/README.md`](../../docs/README.md).

## Layout of a module

```
app/Modules/<Module>/
  Routes/api.php            # auto-loaded under /api/v1 (see routes/api.php)
  Http/Controllers/         # thin: validate -> call service -> return resource
  Http/Requests/            # Form Requests extending App\Support\Http\Requests\ApiFormRequest
  Http/Resources/           # API Resources (response shape)
  Services/                 # business logic (constructor-injected)
  Models/  Policies/  Events/  ...
  Database/Migrations/      # auto-loaded by ModulesServiceProvider
```

## Rules

- No business logic in controllers; use services via dependency injection.
- Validation only through Form Requests; responses only through API Resources
  and `App\Support\Api\ApiResponse`.
- Modules talk to each other through services/contracts, not by reaching into
  another module's models or controllers.
- Schema changes only through migrations.
- User-facing strings go in `lang/{en,ar}`.
