# 09 – Audit trail, private files, notifications, reference data (Step 04)

Status: implemented on branch `feature/step-04-audit-files-notifications` (decisions D4-01…D4-10, doc 07).

## 1. Audit trail (`audit_logs`)
- Append-only. No foreign keys (a row must outlive what it describes). The runtime role has INSERT/SELECT only
  (the provisioning script re-applies this after its blanket grant) and a trigger rejects UPDATE/DELETE for every role.
  An owner/superuser can still TRUNCATE or DROP: this protects against the application, not against a database
  administrator. A retention/purge procedure waits for O19.
- RLS: INSERT from any context (failed logins have none), SELECT only with live platform access.
- Two recorders, both writing through `AuditLogWriter` (allow-listed scalar keys only; raw phone numbers, codes, tokens
  and proofs are never stored; `X-Request-Id` is stored as `request_id`):
  - `AuditRecorder` (membership, user/organisation administration, context switches): CRITICAL. If the row cannot be
    written the action fails (it shares the request transaction).
  - `AuthEventRecorder` (OTP and login events, stored as `auth.<event>`; file events): INFORMATIONAL. Written inside a
    savepoint; on failure it logs `audit.write_failed` and the request continues.
- API: `GET /api/v1/admin/audit-logs` (`audit.read`, held by `super_admin` and `admin`). Filters `event`, `event_prefix`,
  `actor_user_id`, `subject_user_id`, `organization_id`, `from`, `to`; keyset paging with `limit` and `before_id`
  (`meta.next_before_id`). No write route exists.
- Not stored until O51 is decided: IP address and user agent.

## 2. Private files (`stored_files`)
- Bytes on the private disk `portak_files` (`PORTAK_FILES_DISK`, local `storage/app/portak-files`, never served, no
  `storage:link`) under a random key without the client's name or extension. Metadata in `stored_files` (uuid), RLS:
  uploader, the file's organisation, or live platform staff.
- Purposes are registered in `config/portak_files.php` (`max_kb`, `mimes`, `audiences`); none is shipped. The type is
  decided by sniffing the content, never from the client's MIME or file name. `FileScanner` is a contract with a no-op
  default (O50).
- API (authenticated): `POST /api/v1/files` (multipart `purpose`, `file`), `GET /files/{id}`, `DELETE /files/{id}`
  (uploader only; soft delete, bytes stay until O19), `GET /files/{id}/download-url`.
- Download (D4-04): `GET /api/v1/files/{id}/download?...` is protected by the signature alone, valid 120 seconds
  (`PORTAK_FILES_URL_TTL`). Access is checked when the URL is issued; the URL carries the issuing user, organisation and
  platform flag under the signature so the download can open the same database context, and the user must still be
  active. Responses are `attachment`, `nosniff`, `private, no-store`. Do not log full signed URLs. Whoever holds the URL
  can download for two minutes: that is the accepted trade-off of D4-04.
- Failure window: the blob is written before the row; if the row cannot be saved the blob is deleted. A failure at COMMIT
  can still leave an unreferenced blob (a purge command is future work).

## 3. Notifications (`user_notifications`)
- Stored as `type` + `params` (flat scalars); text is rendered at read time from `lang/<locale>/notifications.php`
  (`types.<type>.title` / `.body`) in the request language; `title`/`body` are null when a type has no text.
  Type keys: lowercase letters, digits, underscores. Registry: `config/portak_notifications.php` (empty of business types).
- RLS: a user reads/updates/deletes only their own rows (platform staff do not read inboxes); INSERT needs an
  authenticated context but may target another user (D4-06).
- `NotificationDispatcher::notify()` must run inside an authenticated request. Queued or unauthenticated dispatch has no
  database context for the worker yet: a mechanism is required before any queued job writes tenant data (open design item).
- API: `GET /api/v1/notifications` (`unread`, `per_page`), `GET /notifications/unread-count`,
  `POST /notifications/{id}/read`, `POST /notifications/read-all`. External channels: `NotificationChannel` contract only (O38).

## 4. Reference data
`countries` and `currencies` (no tenant column; runtime role read-only; seeded by migration with SD / SDG, 2 minor-unit
digits). Public: `GET /api/v1/reference/countries`, `GET /api/v1/reference/currencies` (`Cache-Control: public, max-age=3600`).

## 5. Test notes
- Audit rows written by truncation-based tests are never removed, so audit tests filter by their own event names.
- The two `DatabaseTruncation` classes exclude `countries` and `currencies` (seeded by migrations).
- `InteractsWithRuntimeRole` grants the runtime role exactly the production privileges on `audit_logs`, `countries`
  and `currencies`.
