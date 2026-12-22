# Flutter ↔ API wiring

Status: first increment, 22 Dec 2026, branch `feature/flutter-api-wiring`.
The backend was read, not changed. Everything below about the server comes
from `backend/docs/15-flutter-api-handoff.md`, which is generated from the
Laravel code (`php tools/api-handoff.php`).

The app had no network layer at all: every screen read a mock repository.
This branch adds the network layer, the sign-in that produces a token, and
the customer money path as code. Screens are untouched, so no golden image
changes.

## 1. What is in the app now

| File | What it does |
|---|---|
| `lib/core/api/api_transport.dart` | The one interface that talks HTTP; request, response, and the three ways a call can fail (offline, timeout, unsupported). |
| `lib/core/api/api_transport_io.dart` | The real transport on Android, iOS and desktop (`dart:io`). |
| `lib/core/api/api_transport_stub.dart` | What a web build gets: the app compiles and starts, every call fails with `unsupported`. |
| `lib/core/api/api_client.dart` | Sets the headers the contract asks for (`Accept`, `Accept-Language`, `Authorization`, `X-Request-Id`, `Idempotency-Key`), puts the `{success, message, data}` envelope away and turns an error answer into an `ApiException`. |
| `lib/core/api/api_exception.dart` | Status plus machine `code`, with the status families the contract defines (401, 402, 403, 404, 409, 422, 423, 429). |
| `lib/core/api/json_read.dart` | Safe readers for decoded JSON (`asJsonMap`, `asInt`, `asLocalized`…), so one missing field cannot break a screen. |
| `lib/core/api/api_config.dart` | The base URL from `--dart-define`, and the audience each build signs in as. |
| `lib/shared/auth/data/api_connection.dart` | One client and one token per app, shared by every API repository. |
| `lib/shared/auth/data/api_auth_repository.dart` | OTP sign-in, sign-out, the staff second step, and the token for everything else. |
| `lib/shared/auth/data/auth_repository_factory.dart` | Picks the real sign-in or the demo one, per build. |
| `lib/shared/auth/domain/second_factor.dart` | The staff challenge the server answers with instead of a token. |
| `lib/apps/portak/wallet/domain/charges.dart` | Charge, deduction request, payment result, and the `ChargePaymentRepository` contract for the money path. |
| `lib/apps/portak/wallet/data/api_charge_payment_repository.dart` | The money path: approve a charge, start the payment, send the code, approve with the code and the request's hash, or reject. |
| `lib/apps/portak/wallet/data/api_wallet_repository.dart` | Balance and ledger from `/customer/wallet`. |
| `test/core/api/api_client_test.dart` | 10 tests over a fake transport: envelope, headers, idempotency, errors, 401, bad body, no connection. |
| `test/shared/auth/api_auth_repository_test.dart` | 8 tests: the two sign-in calls, failure mapping, second factor, sign-out, a restored session. |

Endpoints the app now calls: `/auth/otp/request`, `/auth/otp/verify`,
`/auth/second-factor/verify`, `/auth/logout`, `/customer/wallet`,
`/customer/wallet/ledger`, `/customer/charges`,
`/customer/charges/{id}/approve`, `/customer/charges/{id}/pay`,
`/customer/wallet/deduction-requests/{id}` (`/otp`, `/approve`, `/reject`).

## 2. Turning it on

Nothing changes until a build is pointed at a server:

```
flutter run -t lib/main_portak.dart --dart-define=PORTAK_API_BASE_URL=http://10.0.2.2:8000/api/v1
```

| Target | Base URL |
|---|---|
| Android emulator | `http://10.0.2.2:8000/api/v1` |
| iOS simulator, desktop, web | `http://127.0.0.1:8000/api/v1` |

The same switch decides the sign-in: without the define the demo sign-in and
the mock data stay exactly as they are, so screenshots and golden tests are
unaffected.

Local demo accounts come from `php artisan portak:local:seed-demo` (see
`backend/docs/15`, section 11); any phone in `PORTAK_OTP_TEST_PHONES` signs in
with `123456`.

## 3. What changed in existing files

| File | Change |
|---|---|
| `lib/shared/auth/domain/auth_session.dart` | `AuthSession` carries the API `token` (optional; a demo session has none). |
| `lib/shared/auth/data/preferences_session_store.dart` | Saves and restores the token with the session. |
| `lib/shared/auth/auth.dart` | Exports the new pieces. |
| `lib/apps/{portak,drivers,broker}/*_shell.dart` | One line each: `repositoryFactory: authRepositoryFactory(config.kind)`. |

## 4. What is still mock, and what it needs

The data behind the screens is still the mock. Wiring it needs the decisions
below, not just code.

| Area | The API | The app today | What wiring needs |
|---|---|---|---|
| Shipments and tracking | `/customer/shipments` has `tracking_number`, `country`, `services`, `charges`, `history` (status changes), `total_minor` | `TrackedShipment` shows a route (origin → destination city), a quote with lines, and a paid flag | **A decision:** the API carries no cities. Either the shipment gets `origin`/`destination`, or the card drops the route and shows the country. The quote also becomes a list of charges. |
| Quote accept / reject | `POST /customer/quotes/{id}/accept\|reject` | `TrackingRepository.decideQuote(shipmentId)` and `markPaid(shipmentId)` | The interface changes: decide by quote id, and payment is not a shipment call. |
| Paying | charge → deduction request → OTP → approve | `WalletRepository.deduct(DeductionApproval)` takes money in one step | A screen for the money path. `ApiChargePaymentRepository` has the calls; `deduct` cannot be implemented against this API and says so. |
| New shipment request | The office publishes a form per service; the app reads `GET /customer/services/{service}/form` (sections, fields, conditions) | A fixed wizard with its own fields | The wizard has to render the published form. Biggest remaining piece. |
| Files | `POST /files` with a `purpose`, then attach the id | `DocumentPicker` returns a name only | A real picker and a multipart upload. |
| Notifications | `/notifications`, `/notifications/unread-count`, in-app only, no push | No screen on `main` | A list screen and polling (or push later). |
| Driver and broker apps | `/driver/trips` (accept, reject, start, deliver); `/broker/cases` (review, duties, clear, hold) | Mock trips and cases | Two small repositories; the screens already match the status vocabulary. |
| Portals | Five audiences; storage partner is not issuable yet | One sign-in, no audience choice | An audience choice on sign-in, and a screen for the staff second factor. |
| Session | 30-day token, no refresh | — | Secure storage instead of shared preferences before release. |
| Web build | — | `dart:io` does not exist on web | A web transport. `package:http` would do it; that is a new dependency, so it is a decision. |
| Support and profile | No endpoints (`support`, `profile`, documents are not built server-side) | Mock screens exist | Nothing to wire until the API grows them. |

## 5. Notes from reading the backend

- Currency is `SDG` on the server and every amount is `amount_minor` plus a
  currency code. The app's `sampleCurrency` is now only a fallback: a real
  amount carries the server's currency.
- The sign-in request always answers `200`, even for an unknown phone, so the
  "no account for this number" message the demo shows cannot come from the
  server; a wrong code is all the person sees.
- `resend_too_soon` (60 s between codes) is reported to the screen as "too
  many attempts", because `AuthFailure` has no separate value for it. Adding
  one means a new text in both languages.
- The wallet approval needs `Idempotency-Key`, the request's `payload_hash`
  and the code. `ApiClient` sends all three; a retry must reuse the same key.
- `GET /customer/wallet` returns a list of accounts; the app takes the first
  one unless a currency is given.

## 6. Quality gates

| Gate | State |
|---|---|
| `dart analyze` over the new files | Clean. Run in a scratch package with stubs for the Flutter-only imports (`shared_preferences`, `AppKind`). |
| The two new test files | 18 tests, all passing under plain Dart against the same code. |
| `flutter analyze` / `flutter test` on the whole project | **Not run** (no Flutter SDK here). Run both before merging. |
| Golden tests | Untouched: no screen changed. |
