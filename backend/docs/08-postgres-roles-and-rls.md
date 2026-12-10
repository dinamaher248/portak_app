# 08 – PostgreSQL roles and row-level security (Step 03)

Status: implemented on branch `feature/step-03-rls-tenancy` (decisions D3-01…D3-08, see doc 07). RLS is a **second wall**
behind the application checks (`ActingContext`, `OrganizationScoped`, policies): if application code forgets a filter, the
database still refuses to return or change another tenant's rows.

## 1. Two roles

| Role | Purpose | Attributes |
|---|---|---|
| `portak_owner` | Owns every object; runs migrations, seeders and `php artisan portak:*` console commands | LOGIN, NOSUPERUSER, **BYPASSRLS** |
| `portak_app` | HTTP and queue runtime | LOGIN, NOSUPERUSER, **NOBYPASSRLS**, not the owner, DML only, no DDL |

A superuser or any `BYPASSRLS` role ignores RLS even with `FORCE ROW LEVEL SECURITY`; the runtime must never use one.
`/api/v1/health/ready` reports `degraded` (503) outside local/testing when the runtime role bypasses RLS.

## 2. Provisioning (local or server)

```powershell
# 1. As a PostgreSQL superuser, once per database (idempotent):
psql -h localhost -U postgres -d portak_backend `
  -v owner_password="CHANGE_ME_OWNER" -v app_password="CHANGE_ME_APP" `
  -f database/provisioning/postgres-roles.sql
```

`.env` for a real run:

```
DB_CONNECTION=pgsql
DB_USERNAME=portak_app          # runtime: HTTP + queue
DB_PASSWORD=CHANGE_ME_APP
DB_SYSTEM_USERNAME=portak_owner # migrations + console (the "system" connection)
DB_SYSTEM_PASSWORD=CHANGE_ME_OWNER
```

Run `php artisan migrate`, `portak:*` commands and seeders as `portak_owner` (override `DB_USERNAME`/`DB_PASSWORD` for
that command, or run them with a second `.env`). **Re-run the provisioning script after the first migrate**: it
re-assigns ownership, re-applies grants and revokes the `migrations` ledger from the runtime role.

## 3. Test database

The automated suite needs a user that bypasses RLS (a superuser, or `portak_owner`): it truncates tables and inserts
fixtures without context. `InteractsWithAuth::setUpAuth` fails loudly if the test user is subject to RLS. The RLS tests
switch to `portak_app` with `SET ROLE` inside the test transaction; the role is created if missing. CI uses a superuser
(`portak_ci`) and runs the provisioning script first.

## 4. How the context reaches the database

`rls.session` (after `account.active`, before `acting.organization`) opens ONE transaction per authenticated request and
`ResolveActingOrganization` writes five transaction-local settings (`set_config(..., true)`): `app.current_user`,
`app.current_org`, `app.audience`, `app.platform_access` (`on` only for a live platform-scope membership on
`staff_dashboard`) and `app.subject_user` (set by the server only, to evaluate one user's own authority: login,
eligibility, reconciliation). Nothing comes from headers, query or body. Settings vanish at COMMIT/ROLLBACK, so a pooled
connection never leaks context. Deliberate refusals (4xx domain/auth/validation errors) COMMIT, because they may persist
cleanup; unexpected errors and 5xx ROLL BACK. On SQLite everything is a no-op.

## 5. Adding a tenant table

Call one `TenantRls` helper in the migration (`organizationOwned`, `userOwned`, `organizationOrUserOwned`, `custom`) and
`TenantRls::disable` in `down()`. `RlsCoverageTest` fails the build for any table with `organization_id` or
`owner_user_id` that lacks RLS, FORCE and a policy, unless it is listed in `config/portak_rls.php` `exempt` with a reason.

## 6. `organization_memberships` policies (D3-07)

Read: own rows (current or subject user), the acting organisation's rows, or platform access. Write (insert/update/delete):
acting organisation's rows or platform access only; a user can never write their own membership through their own identity.

## 7. Organisation-side member management (D3-06, D3-08)

`/api/v1/org/members` (list), `POST …/{id}/suspend|reactivate`, `DELETE …/{id}`, `PUT …/{id}/role` with body `role_key`.
Permissions `org.member.read` / `org.member.manage` belong to the owner role of each organisation type only
(`transport_owner`, `china_partner_admin`, `customs_broker`). Foreign ids are 404. No self-change (403). A role change
grants the new role first and revokes the old one in the same transaction. The last active owner of an organisation cannot
be suspended or revoked by an actor (409 `last_organization_owner`), nor through suspending the user. Internal callers
without an actor (console, reconcilers) are not blocked by the owner guard; the `super_admin` guard stays universal.
No invitations or user creation (open: O47, O38).
