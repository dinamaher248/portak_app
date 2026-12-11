# PORTAK (بورتك) — Flutter client

Logistics platform for Sudan (hub: Port Sudan). This repository is the Flutter
side only. The Laravel backend lives on its own branch and is not touched here.

One repository builds **three apps** and **one web-only portals build**:

| Build | Entry point | Who uses it |
|---|---|---|
| Portak | `lib/main_portak.dart` | Customers: request a shipment, track it, quotes, wallet, account |
| Portak Drivers | `lib/main_drivers.dart` | Company and independent drivers: assigned tasks, trips, proof of delivery |
| Portak Broker | `lib/main_broker.dart` | Customs brokers: clearance requests, document review, duties |
| Portals (web) | `lib/main_portal.dart` | Admin (transport assignment, access), China partner, Storage partner, transport company |

There is no default entry point: always pass `-t`.

## Status

All data is **mock**: every screen goes through a repository interface with an
in-memory implementation, and nothing talks to a server. Behaviour the client
has not confirmed is isolated in `*_rules.dart` files and marked `SAMPLE` or
`OPEN`. See [docs/api_readiness_report.md](docs/api_readiness_report.md) for what
the API contract must cover, and [docs/build_targets.md](docs/build_targets.md)
for building each target.

## Run

```
flutter pub get
flutter gen-l10n
flutter run --flavor portak -t lib/main_portak.dart --dart-define=PORTAK_DEMO=true
```

`PORTAK_DEMO=true` turns on the mock sign-in (sample accounts, code `123456`).
Without it, sign-in has no working repository, which is how a production build
behaves until the real API is wired in. Web: `flutter run -d chrome -t lib/main_portal.dart --dart-define=PORTAK_DEMO=true`.
More commands and the sample accounts are in [QUICK_START.md](QUICK_START.md).

## Test

```
flutter analyze
flutter test
```

Tests live in `test/` and mirror `lib/`. `test/architecture/` enforces the
import rules below; `test/core/l10n_parity_test.dart` keeps Arabic and English
texts in step.

## Structure

```
lib/
  main_*.dart        one entry point per build
  core/              app shell, theme, layout, l10n, navigation, shared widgets
  shared/            auth, transport workflow, account page used by several builds
  apps/<name>/       portak, drivers, broker (feature-first)
  portals/           admin, china_partner, storage_partner, transport_company, access
```

Each feature has `domain/` (entities, rules, repository interface), `data/`
(mock repository) and `presentation/` (cubit, pages). Import rules, checked by
a test: `core` imports `core`; `shared` imports `core`, `shared`; `apps/x` and
`portals` import `core`, `shared` and themselves. Apps and portals never import
each other.

## Navigation

`go_router` with one routes function per build (`portakRoutes`, `driversRoutes`,
`brokerRoutes`, `portalRoutes`). Signed-in pages sit inside a shell with a
bottom bar or side rail (`AdaptiveShell`). Every page has an address, so links,
Back and refresh work on web and mobile; asking for a page before signing in
shows sign-in first. Data sources are optional parameters of these functions,
which is where the real API plugs in.

## Principles

- Arabic first with English, right-to-left aware; touch targets at least 44 px.
- State with `flutter_bloc` and `Equatable`; money in minor units.
- No button without an action. Every wallet deduction needs the customer's
  explicit approval.
- Business rules the client has not confirmed are never invented: they stay in
  a rules file as labelled samples.

## Older notes

`SETUP_GUIDE.md`, `PROJECT_STRUCTURE.md`, `IMPLEMENTATION_ROADMAP.md` and
`ANDROID_STUDIO_SETUP.md` predate the current structure and are kept only for
history.
