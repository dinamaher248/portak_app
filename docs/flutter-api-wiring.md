# Flutter ↔ API wiring

Status: 22 Dec 2026, branch `feature/flutter-api-wiring`, two commits.
The backend was read, not changed. Everything below about the server comes
from `backend/docs/15-flutter-api-handoff.md`, which is generated from the
Laravel code (`php tools/api-handoff.php`).

Before this branch the app had no network layer at all: every screen read a
mock repository. Now the network layer, the sign-in that produces the token,
the published-form request flow, the wallet payment flow, file upload,
notifications, and the driver and broker data all talk to the server when a
build is pointed at one. A build with no server keeps the demo repositories,
so demos, screenshots and golden tests are unchanged.

## 1. Turning it on

```
flutter run -t lib/main_portak.dart --dart-define=PORTAK_API_BASE_URL=http://10.0.2.2:8000/api/v1
```

| Target | Base URL |
|---|---|
| Android emulator | `http://10.0.2.2:8000/api/v1` |
| iOS simulator, desktop, web | `http://127.0.0.1:8000/api/v1` |

Without the define nothing changes: `ApiConfig.isConfigured` is false, every
shell keeps its mock repositories and the demo sign-in.

Local demo accounts come from `php artisan portak:local:seed-demo` (see
`backend/docs/15`, section 11); any phone in `PORTAK_OTP_TEST_PHONES` signs in
with `123456`.

## 2. The network layer (`lib/core/api/`)

| File | What it does |
|---|---|
| `api_transport.dart` | The one interface that talks HTTP, plus the three ways a call can fail (offline, timeout, unsupported). |
| `api_transport_io.dart` / `api_transport_stub.dart` | The `dart:io` transport for mobile and desktop; a stub for web that lets the app start and fails calls clearly. |
| `api_client.dart` | Contract headers (`Accept`, `Accept-Language`, `Authorization`, `X-Request-Id`, `Idempotency-Key`), the `{success, message, data}` envelope, multipart upload, and a 401 hook. |
| `api_exception.dart` | Status plus machine `code`, with the families the contract defines (401, 402, 403, 404, 409, 422, 423, 429). |
| `json_read.dart` | Safe readers for decoded JSON. |
| `api_config.dart` | Base URL from `--dart-define`, and the audience each build signs in as. |

## 3. What is wired, area by area

| Area | Files | Endpoints |
|---|---|---|
| Sign-in | `shared/auth/data/api_auth_repository.dart`, `api_connection.dart`, `auth_repository_factory.dart`, `domain/second_factor.dart` | `/auth/otp/request`, `/auth/otp/verify`, `/auth/second-factor/verify`, `/auth/logout` |
| New request, published form | `apps/portak/shipment_request/domain/service_form.dart`, `data/api_service_form_repository.dart`, `presentation/service_request_page.dart` | `/customer/import-paths`, `/customer/services`, `/customer/services/{service}/form`, `/customer/shipment-requests`, `…/services`, `…/forms`, `…/submit`, `/customer/services/{service}/submissions` |
| Paying a charge | `apps/portak/wallet/domain/charges.dart`, `data/api_charge_payment_repository.dart`, `presentation/charge_payment_page.dart` | `/customer/charges`, `…/approve`, `…/pay`, `/customer/wallet/deduction-requests/{id}` (`/otp`, `/approve`, `/reject`) |
| Wallet balance and ledger | `apps/portak/wallet/data/api_wallet_repository.dart` | `/customer/wallet`, `/customer/wallet/ledger` |
| Files | `shared/files/` (`ApiFileRepository`, `FilePickerPort`, `DeviceFilePicker`) | `POST /files` (multipart, purposes `form_attachment`, `clearance_document`, `delivery_proof`) |
| Notifications | `shared/notifications/` | `/notifications`, `/notifications/unread-count`, `/notifications/{id}/read`, `/notifications/read-all` |
| Driver trips | `apps/drivers/trip/data/api_trip_repository.dart` | `/driver/trips`, `…/accept`, `…/start`, `…/deliver` |
| Broker cases | `apps/broker/clearance/data/api_clearance_repository.dart` | `/broker/cases`, `…/documents/{id}/review`, `…/duties`, `…/clear` |

Where the screens reach them: the Portak home's new-request action opens the
published-form flow, and the drawer carries "Charges to pay" and
"Notifications" when a server is configured. The drivers and broker shells
swap their trip and clearance repositories for the API ones under the same
switch.

### The published-form flow

Path → service → the form the office published → submit. The page renders
whatever the server sends: `text`, `textarea`, `number`, `date`, `boolean`,
`select`, `multi_select`, `file`, `country`, `currency`, `email`, `phone`,
with the field's own label, help, limits and options. Show/hide conditions are
evaluated locally with the server's expression grammar (D5-06) so the form
reacts as the person types; the server validates everything again.

A submission is created for the service, its files are uploaded first
(`form_attachment`), then the submission is attached to the request and the
request is submitted. Nothing is stored on the device.

### The money path

`Charge` → `POST /charges/{id}/approve` (only when it is still `proposed`) →
`POST /charges/{id}/pay` creates the pending deduction request →
`POST …/otp` sends the code → `POST …/approve` with `{auth:{method:otp, code}}`,
the request's `payload_hash` and an `Idempotency-Key` (generated once per
attempt and reused on retry). `402` means not enough money and nothing was
taken; `409 payload_changed` means the amount moved and the customer has to
look again. `WalletRepository.deduct` stays unimplemented on purpose: this API
never lets the app take money directly.

## 4. Still open

**Needs a decision from you or the client**

1. **The tracking card's route.** `GET /customer/shipments` carries
   `country`, `services`, `charges`, `history` and `total_minor`, but no
   origin or destination city, and the tracking card shows a route. Either the
   shipment gains `origin`/`destination`, or the card drops the route and
   shows the country. Until then the tracking tab stays on the mock.
2. **Quote lines vs charges.** The card shows a quote with priced lines; the
   API gives a total plus a list of charges. Same decision: map charges as the
   lines, or add a quote object to the shipment read.
3. **A web transport.** `dart:io` does not exist on web, so a web build
   compiles and starts but cannot call the server. `package:http` would fix
   it; that is a new dependency, so it is your call.

**Known, no decision needed (mine to do next)**

- `TrackingRepository.decideQuote`/`markPaid` need reshaping: quotes are
  decided by quote id, and payment is the charge path above.
- The portal build is four audiences plus a staff second factor; it needs an
  audience choice on sign-in and a screen for the challenge
  (`ApiAuthRepository.verifySecondFactor` is ready).
- The token sits in shared preferences (development only) and there is no
  refresh; a release build needs secure storage.
- `resend_too_soon` (60 s between codes) is reported as "too many attempts",
  because `AuthFailure` has no separate value for it.
- Support messages, profile editing and document download have no endpoints
  server-side yet, so their screens stay mock.
- Driver trip steps map onto the server's four statuses in the same order;
  a cancelled trip is left out of the list. The broker's duties are sent as
  one line until the client says how duties are itemised.

## 5. Notes from reading the backend

- Money is `amount_minor` plus a currency; the only live currency is `SDG`.
  The app's `sampleCurrency` is now only a fallback.
- The sign-in request always answers `200`, even for an unknown phone, so the
  "no account for this number" message cannot come from the server.
- `GET /customer/wallet` returns a list of accounts; the app takes the first
  unless a currency is given.
- Notifications are in-app only: there is no push channel, so the unread count
  is polled when a screen opens.

## 6. Quality gates

| Gate | State |
|---|---|
| `dart analyze` over the new pure-Dart files | Clean, in a scratch package with stubs for the Flutter-only imports. |
| The two API test files | 18 tests, all passing under plain Dart against the same code. |
| `flutter analyze` / `flutter test` on the whole project | **Not run** (no Flutter SDK in the workspace that produced this branch). The new screens are written, not compiled; run both before merging. |
| Golden tests | Untouched: no existing screen changed, and the new pages are only reachable on a build with a server. |
