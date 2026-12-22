# API readiness report (Flutter side)

Status after Stage 5. Everything here describes the Flutter client only. No
call to a server exists yet: every screen reads and writes through a
repository interface that has a mock implementation. No endpoint, field name
or error code in this document is a decision; the rows say what the client
needs, so the contract can be written against it.

Verification legend: **checked by the project owner** (analyze and tests run
on Windows) · **written, not run** · **documented only**.

## 1. How the real API plugs in

Each build exposes one routes function. Every data source is an optional
named parameter; the default is the mock.

| Build | Routes function | Replaceable sources |
|---|---|---|
| Portak | `portakRoutes` in `lib/apps/portak/portak_routes.dart` | auth, shipments, document picker, tracking, wallet, account |
| Portak Drivers | `driversRoutes` in `lib/apps/drivers/drivers_routes.dart` | auth, transport, trips |
| Portak Broker | `brokerRoutes` in `lib/apps/broker/broker_routes.dart` | auth, clearance |
| Portals (web) | `portalRoutes` in `lib/portals/shell/portal_routes.dart` | auth, portal access, transport, access admin, China jobs, Storage jobs |

Wiring a real repository means passing it in the matching `lib/main_*.dart`
entry. Tests `test/apps/data_source_override_test.dart` show the screens use
whatever is passed (written, not run).

Rules the real implementations must keep:

- Money is an integer in minor units with a currency code. The currency is
  OPEN; `sampleCurrency` (wallet) and `sampleTransportCurrency` (transport
  price) are placeholders.
- Phone numbers are E.164. A sign-in code is 6 digits, valid 5 minutes, 5
  attempts per code, 30 s between resends. Sessions persist locally and are
  restored on start. There is no self-registration.
- A wallet deduction needs a `DeductionApproval.approvedByCustomer`; the
  repository must refuse anything else, and the server must too.
- Portal access is decided by the server. The client only hides what is not
  granted and refuses an address typed without a grant; this is not security.
- Demo sign-in (`MockAuthRepository`, code `123456`) works only with
  `--dart-define=PORTAK_DEMO=true`. A production build never sets it.

## 2. Data sources and what each needs from the server

| Interface | File | Operations the client calls | Notes for the contract |
|---|---|---|---|
| `AuthRepository` | `lib/shared/auth/domain/auth_repository.dart` | `requestCode`, `verifyCode`, `signOut` per identifier (phone or email) and app | Failures the UI distinguishes: unknown identifier, wrong code, expired code, too many attempts, offline, server error. Session expiry may be null. |
| `SessionStore` | `lib/shared/auth/domain/session_store.dart` | `load`, `save`, `clear` | Local only (`PreferencesSessionStore`). Move the token to secure storage before release (OPEN). |
| `AuthDemoControls` | same file as `AuthRepository` | demo accounts, sample code, scenario switch | Demo only. A real repository must not implement it. |
| `ShipmentRepository` | `lib/apps/portak/shipment_request/domain/shipment_repository.dart` | `drafts`, `saveDraft`, `deleteDraft`, `submit` (returns a reference) | Request shape: direction, import path, services, details, documents. Catalog, path rules and the Path 3 factory/invoice rule are OPEN (`shipment_rules.dart`). |
| `DocumentPicker` | same file | `pick` returns a file name | Mock only. Real upload (storage, size, types, virus scan) is undecided. |
| `TrackingRepository` | `lib/apps/portak/tracking/domain/tracking.dart` | `shipments`, `shipment`, `decideQuote`, `markPaid` | Statuses are SAMPLE; the real list comes with the contract. A quote must be accepted and unpaid before payment. |
| `WalletRepository` | `lib/apps/portak/wallet/domain/wallet.dart` | `balance`, `transactions`, `deduct` | Two-step payment in the UI: request, then explicit approval. The server must be atomic and idempotent per approval. |
| `AccountRepository` | `lib/apps/portak/account/domain/account.dart` | `documents`, `supportMessages`, `sendSupport` | Support message limit (500 characters) is SAMPLE. Profile editing, document download and replies are not built. |
| `TransportRepository` | `lib/shared/transport/domain/transport_repository.dart` | office: `offer`, `acceptCounter`, `modifyPrice`, `declineCounter`, `setAssignmentDeadline`; company: `companyRespond`, `assignDriver`; driver: `driverRespond`; reads: `tasks`, `parties`, `assignmentDeadline` | Targeted one-at-a-time offers, no bidding. Company acceptance is final, with no counter price. Assignment is not acceptance. A company deadline expiring sends the task to the office queue; a company driver's rejection returns it to the company. |
| `TripRepository` | `lib/apps/drivers/trip/domain/trip.dart` | `trips(driverId)`, `advance`, `deliver(proof)` | Steps are SAMPLE. The last step needs a proof of delivery (recipient name; note and photo optional). Photo upload undecided. |
| `ClearanceRepository` | `lib/apps/broker/clearance/domain/clearance.dart` | `cases`, `reviewDocument`, `assessDuties`, `markCleared` | Rules in `clearance_rules.dart` (OPEN): a rejected document returns the case to the customer; duties only after every document is accepted. |
| `PortalAccessRepository` | `lib/portals/access/domain/portal_access_repository.dart` | `grantsFor(granteeId)` | Portals: admin, China partner, storage partner, transport company. Status active or withdrawn. |
| `AccessAdminRepository` | `lib/portals/admin/access/access_admin.dart` | `grants`, `withdraw`, `grantAgain` | Withdrawing keeps the record. Adding a new person is not built: how a person is identified is OPEN. |
| `PartnerJobsRepository` | `lib/portals/partners/domain/partner_jobs.dart` | `jobs`, `advance`, `decline` | One shape for China and Storage; each portal's stages and whether decline exists are SAMPLE (`china_rules.dart`, `storage_rules.dart`). |
| `ChargePaymentRepository` | `lib/apps/portak/wallet/domain/charges.dart` | `charges`, `approveCharge`, `startPayment`, `deductionRequest`, `sendCode`, `approveWithCode`, `reject` | The money path of the real API: approve the charge, start the payment, send the code, approve with the code and the request's `payload_hash`. Implemented by `ApiChargePaymentRepository`. |
| `ApiTransport` | `lib/core/api/api_transport.dart` | one method, `send` | The only place that speaks HTTP. `dart:io` on mobile and desktop, a stub that reports `unsupported` on web. |
| `ServiceFormRepository` | `lib/apps/portak/shipment_request/domain/service_form.dart` | `importPaths`, `services`, `form`, `createRequest`, `chooseServices`, `saveSubmission`, `attachSubmission`, `submitRequest` | The published form of a service, rendered by the app instead of a fixed field list. Implemented by `ApiServiceFormRepository`. |
| `FilePickerPort` | `lib/shared/files/domain/picked_file.dart` | `pick` | The system file picker; a web build gets one that returns nothing. Upload goes through `ApiFileRepository` (`POST /files`, multipart). |
| `NotificationRepository` | `lib/shared/notifications/domain/app_notification.dart` | `list`, `unreadCount`, `markRead`, `markAllRead` | In-app notifications. No push channel exists, so the app polls the count. Implemented by `ApiNotificationRepository`. |

## 3. Open decisions that block or shape the contract

1. Currency of prices, the wallet and duties.
2. Real status lists: shipments, trips, clearance, partner jobs.
3. Shipment catalog, Import Path rules and Path 3 conditional fields.
4. Transport: assignment deadline (30 min is a sample), reviewer of a
   company driver's counter price, replacement limits and deadlines, the
   "no driver available" case, driver response deadline.
5. File upload: storage, limits, accepted types, photo of delivery.
6. How a new person or partner is identified and invited by an admin.
7. Where the session token is kept and how it is refreshed.
8. Admin screens beyond transport assignment and access: not defined.
9. Payment methods other than the wallet (cash, card, bank transfer are
   hidden until decided).
10. Support: replies, attachments, response times.

## 4. Quality gates

| Gate | State |
|---|---|
| `flutter analyze` | 0 issues after Stage 4, run by the project owner. Stage 5 changes are not run. |
| `flutter test` | 303 passed after Stage 4, run by the project owner. Stage 5 adds tests, not run. |
| Import boundaries | Enforced by `test/architecture/`. |
| Arabic and English texts | Same keys and placeholders, enforced by `test/core/l10n_parity_test.dart`. |
| Touch targets 44 px, RTL | Covered in the widget tests of each flow. |
| Android, iOS and web builds | **Not built by Claude** (no SDK in its workspace). See `docs/build_targets.md`. |

## 5. Not built on purpose

- ~~Any network client, token handling or caching.~~ The network layer, the
  token and the customer money path were added on 22 Dec 2026; see
  `docs/flutter-api-wiring.md` and section 6 below.
- Push notifications, deep links from outside the app (web addresses work),
  analytics, crash reporting.
- Native splash screens, release signing, store listings, iOS schemes.
- Real file picking and upload.

## 6. The API layer (22 Dec 2026)

`lib/core/api/` is the network layer the report above asked for: an
`ApiTransport` (one interface, a `dart:io` implementation, a web stub), an
`ApiClient` that sets the contract headers and unwraps the
`{success, message, data}` envelope into an `ApiException`, safe JSON readers,
and the base URL from `--dart-define=PORTAK_API_BASE_URL`.

Sign-in now has a real implementation (`ApiAuthRepository`) behind the same
`AuthRepository` interface, chosen per build by `authRepositoryFactory`. The
token is carried in `AuthSession` and shared through `ApiConnection`, so a
restored session keeps working. Staff sign-in answers with a challenge
instead of a token; `SecondFactorRequiredException` is what the caller sees
until a screen for that step exists.

Still open, unchanged: secure token storage (the token is in shared
preferences today), token refresh (there is none; a 30-day token), a web
transport, and every screen that has to render server data. The full list is
in `docs/flutter-api-wiring.md`.
