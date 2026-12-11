# Build targets

One repository builds three apps and one web-only portal build. IDs and names
below are **working values**; change them here, in
`android/app/build.gradle.kts`, in `web_targets/*/manifest.json` and in the
ARB files together (a test checks they agree).

| Build | Entry point | Android flavor and ID | Name |
|---|---|---|---|
| Portak | `lib/main_portak.dart` | `portak`, `com.portak.app` | Portak |
| Portak Drivers | `lib/main_drivers.dart` | `drivers`, `com.portak.drivers` | Portak Drivers |
| Broker | `lib/main_broker.dart` | `broker`, `com.portak.broker` | Portak Broker |
| Portals (web only) | `lib/main_portal.dart` | none | Admin and partner portals |

"Portak Broker" and `com.portak.broker` were confirmed as official by the
project owner on 7 Dec 2026, so `releasable` is true in
`lib/apps/broker/broker_config.dart`. Its artwork is still the Figma icon and
stays marked unapproved until the owner approves it as final. Release signing
for every flavor still uses the debug key (the existing TODO in
`build.gradle.kts`); a real keystore is not part of this stage.

## Android

Flavors are now required, so a bare `flutter run` no longer picks one.

```
flutter run --flavor portak  -t lib/main_portak.dart
flutter run --flavor drivers -t lib/main_drivers.dart
flutter run --flavor broker  -t lib/main_broker.dart
flutter build apk --release --flavor drivers -t lib/main_drivers.dart
```

`.vscode/launch.json` has one entry per build. Launcher icons are in
`android/app/src/<flavor>/res/mipmap-*/ic_launcher.png`, generated from the
2048 px originals in `design/app_icons/`. The app name comes from the `app_name` string set per flavor.

## Web

Each build gets its own manifest, icons and favicon from `web_targets/<app>/`
after `flutter build web`:

```
tool/build_web.sh portak            # macOS / Linux / Git Bash
.\tool\build_web.ps1 portak         # Windows PowerShell
```

Output goes to `build/web_<app>/`. Running in Chrome needs no script:
`flutter run -d chrome -t lib/main_portal.dart`. The shared `web/` folder is
unchanged.

## iOS (documented only, not implemented)

Per-app iOS schemes need build configurations named `Debug-<app>`,
`Profile-<app>` and `Release-<app>` in `Runner.xcodeproj`, plus one scheme per
app. That is an Xcode edit that cannot be checked here or on a Windows machine,
and a wrong hand edit of `project.pbxproj` would break the current iOS build,
so `ios/` is untouched. Values to use when it is done on a Mac:

| Scheme | Bundle ID | Display name | Entry point |
|---|---|---|---|
| portak | `com.portak.app` | Portak | `lib/main_portak.dart` |
| drivers | `com.portak.drivers` | Portak Drivers | `lib/main_drivers.dart` |
| broker | `com.portak.broker` | Portak Broker | `lib/main_broker.dart` |

Run with `flutter run --flavor <scheme> -t <entry point>`. Each scheme needs
its own AppIcon set built from `design/app_icons/`.

## Before a release: checklist

Nothing below has been run by Claude, whose workspace has no Flutter SDK. Run
each line on a machine that has the SDK and tick it.

- [ ] `flutter pub get`, `flutter gen-l10n`, `flutter analyze` (0 issues), `flutter test`
- [ ] `flutter build apk --release --flavor portak  -t lib/main_portak.dart`
- [ ] `flutter build apk --release --flavor drivers -t lib/main_drivers.dart`
- [ ] `flutter build apk --release --flavor broker  -t lib/main_broker.dart`
- [ ] `tool/build_web.sh portak`, `drivers`, `broker`, `portal` (Windows: `tool\build_web.ps1`)
- [ ] Open each web output, load a deep link (for example `/tracking`) and refresh: the page stays
- [ ] Each Android flavor shows its own name and icon; the app opens on its sign-in screen
- [ ] A release build, started without `PORTAK_DEMO`, shows no demo accounts or demo note
- [ ] iOS: do the schemes below on a Mac, then `flutter build ios --flavor <scheme> -t <entry point>`

There is no `lib/main.dart`. Any build or run without `-t` fails, including
running the iOS app from Xcode, whose scheme still points at the default
target. The Xcode fix is part of the iOS scheme work below.

## Not covered here

Native launch (splash) images per app, release keystores, store listings and
the iOS schemes above.
