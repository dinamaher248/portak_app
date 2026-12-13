# 10 – Service catalogue and dynamic form engine (Step 05)

Status: **implemented, awaiting the project owner's closure**. Decisions D5-01…D5-16 were taken by the implementer on the owner's instruction of 2026-12-12 ("settle what is needed, choosing the safest option consistent with RLS and tenancy") and are listed in doc 07. Confirmed / proposed / open is marked throughout.

## 1. Scope and boundary
Built: `services` (+ entry-path rules), form definitions/versions/sections/fields/options/conditions/file requirements, the condition and validation engine, submissions with revisions and file links, staff and customer APIs, the PROPOSED Sudan catalogue as inactive drafts.
Not built (by design): shipment requests, quotations, any price/fee/wallet logic, B/L verification, notifications of submissions. A submission has an unused `subject_type/subject_id` pair for the module that will own it (Step 06).

## 2. Data model
| Table | Notes |
|---|---|
| `services` | `key`, `kind` (`request_type` \| `fulfilment_service`), `country_code` (FK `countries`), `status` (`draft` → `active` → `retired`), bilingual `name`. Unique (`key`, `country_code`). |
| `service_entry_paths` | per service and entry path: `selectable`, `default_included`, `derived`, `not_available`. Absent row = not available. |
| `form_definitions`, `form_versions` | a definition has numbered versions: `draft` → `published` → `archived`. `schema_checksum` (sha256 of the canonical content) is set at publish. **At most one published version per definition** (partial unique index). |
| `form_sections`, `form_fields`, `form_field_options`, `form_conditions`, `form_file_requirements` | the content of one version. |
| `service_form_bindings` | one form definition per service. |
| `form_submissions` | `draft` / `submitted`; `form_version_id` (RESTRICT) + `schema_checksum`, both immutable once submitted; `answers` JSON; `revision`. |
| `form_submission_revisions` | append-only history (revision 1 = the submission as first submitted). |
| `form_submission_files` | links a stored file to a submission field. A file is linked **once** (`UNIQUE(file_id)`). |

None of the catalogue/definition tables has a foreign key to users or organisations (so test truncation can never cascade into them) and none carries a tenant column: they are platform configuration, written only by staff through audited endpoints.

## 3. Immutability (D5-04) – enforced twice
* PostgreSQL triggers: a published version can only change to `archived`; an archived one never changes; sections, fields, options, conditions and file requirements refuse INSERT/UPDATE/DELETE unless their version is a draft; a submitted submission cannot change version or checksum, nor return to draft; revisions are append-only.
* `FormAuthoringService` refuses the same operations first (this is what protects SQLite runs and gives the proper 409 `form_version_immutable`).

## 4. Condition grammar (D5-06)
JSON AST, closed operator set: `eq neq gt lt in filled and or not`; operands are `{"field": key}` or scalars. Depth ≤ 6, ≤ 40 nodes. Effects: `show`, `hide`, `require`, `optional` (target `field:<key>` or `section:<key>`; `require/optional` only for fields).
* A condition may only reference fields that come **earlier** in the form, so one ordered pass evaluates everything exactly (no cycles, no self reference). Enforced when a draft is saved.
* `hide` wins over `show`; with several `show` conditions any one suffices; `require` wins over `optional`.
* Answers for hidden fields/sections are **discarded**, never stored, and a hidden answer counts as absent for later conditions.

## 5. Field types and validation (D5-07, D5-08)
`text textarea number date boolean select multi_select file country currency email phone` (`port` waits for ports master data, O54). Rules per type are whitelisted (`min_length max_length pattern` for text, `min max decimals` for number, `min max` (ISO date or `today`) for date, `min_items max_items` for multi-select). Patterns have a fixed delimiter, ≤ 200 chars, must compile, and fail closed on backtracking errors. Numbers are stored as numbers, countries/currencies must exist and be active, files are checked against the stored file's **sniffed** type and size. Errors are keyed by field key and translated (`lang/*/forms.php`).

## 6. Submissions (D5-12, D5-13)
* `draft: true` saves leniently (types, limits and unknown keys still enforced; no required checks). Submit validates strictly.
* A submission is bound to the exact published version it was made against. If a newer version is published, submit/update answers `409 form_version_outdated`; a draft moves to the new version only by sending `form_version` of the current one with its answers.
* Files: the caller's own, available, purpose `form_attachment`, not linked elsewhere; the file cannot then be deleted (`409 file_in_use`).
* Editing after submission = `FormSubmissionService::revise()` (appends a revision, keeps version and checksum). **No HTTP route yet**: when a submitted form may change depends on the subject's state, which is Step 06's rule (O55).
* Staff read submissions through `forms.submission.read`; fields marked `sensitivity: restricted` are masked (`***`) for staff.
* Answers are inputs only: nothing reads a price, fee, approval or balance from them.

## 7. Security model
* Customer routes: `customer_app` audience; visibility by RLS on `form_submissions` (submitter, acting organisation, live platform access) and by service code (`submission_not_found` 404 for anything not yours, never 403).
* Staff routes: `staff_dashboard`; reads need the permission only; every mutation also needs a **verified second factor**. Publishing/archiving has its own permission `forms.version.publish`.
* Every authority-relevant change is a **critical** audit event: `forms.definition.created`, `forms.version.drafted|edited|discarded|published|archived`, `services.service.created|updated|status_changed|form_bound|path_changed`, `forms.submission.submitted|revised`.

## 8. Seeded catalogue (D5-03, PROPOSED)
`CatalogueSeeder` (run by a migration and by `php artisan portak:catalogue:sync {country=SD}`) creates, only if missing: three request types (`import_new_importer`, `import_already_shipped`, `import_already_purchased`) and five fulfilment services (`sea_freight`, `customs_clearance`, `inland_transport`, `shipment_insurance`, `shipment_follow_up`), each **inactive** with an **unpublished draft v1** form derived from the Flutter sample rules in `docs/api_readiness_report.md` (origin/destination/goods; factory name and invoice number for customs clearance; documents per service). Entry-path modes: path 1 `derived` for every service; path 2 offers follow-up, customs, transport and insurance; path 3 offers sea freight, customs, transport and insurance. Prices, fees and currencies are deliberately absent. Nothing reaches customers until staff review, **publish** and **activate** (O24, O28).

## 9. API summary
Customer (`customer_app`): `GET /customer/services?country&path`, `GET /customer/import-paths?country`, `GET /customer/services/{key}/form?country`, `POST /customer/services/{key}/submissions` (`{form_version, answers, files, draft?}`), `GET /customer/submissions?status`, `GET|PUT|DELETE /customer/submissions/{id}`, `POST /customer/submissions/{id}/submit`.
Staff (`staff_dashboard`): `GET /admin/services`, `POST /admin/services`, `PATCH /admin/services/{id}`, `POST …/{id}/activate|retire`, `PUT …/{id}/form`, `PUT …/{id}/paths/{path}`; `GET /admin/forms`, `POST /admin/forms`, `POST /admin/forms/{id}/drafts`, `GET|PUT|DELETE /admin/form-versions/{id}`, `POST …/{id}/publish|archive|preview`; `GET /admin/form-submissions/{id}`.
Error codes: `form_not_available` (404), `form_not_found` (404), `form_definition_exists` (409), `form_draft_exists` (409), `form_version_immutable` (409), `form_version_outdated` (409), `submission_not_found` (404), `submission_not_editable` (409), `service_not_found` (404), `service_exists` (409), `service_not_ready` (409), `service_active` (409), `file_in_use` (409); validation failures are 422 with `errors` keyed by field key (customer) or by structural path such as `sections.0.fields.1.options` with a machine code (staff drafts).

## 10. Mapping to `docs/api_readiness_report.md`
| Flutter need | Covered by |
|---|---|
| Choose one of three import paths | `GET /customer/import-paths` |
| Path 3: pick services; customs clearance asks factory + invoice | `GET /customer/services?path=already_purchased`, customs-clearance form fields `factory_name`, `invoice_number` |
| Per-service document upload | `file` fields + `POST /files` purpose `form_attachment` |
| Save a draft and continue | `draft: true`, `PUT /customer/submissions/{id}`, `…/submit` |
| Server-side validation messages in Arabic/English | `errors` keyed by field key, `lang/en|ar/forms.php` |
| The Flutter sample lists *storage* as a service | **not seeded** (O34: storage is a partner service); staff can add it with `POST /admin/services` once decided |
| Shipments, quotations, wallet, tracking | **out of scope** (Phases 3–4) |

## 11. Debts carried forward
* Retention/cleanup of uploaded files that never get linked.
* `FileService::delete` reads `form_submission_files` directly; a generic attachment registry is the clean fix once a second consumer exists.
* Seeded field sets are proposals; the client's real rules replace them through new versions (never by editing a published one).

Step 06 note: submissions attached to a shipment request are locked by the request (`submission_locked`) outside `draft` / `awaiting_customer`; see [doc 11](11-shipments-and-quotes.md) §3.1 (settles O55 for requests).
