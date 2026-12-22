import '../app/app_config.dart';

/// Where the server is, and who this build signs in as.
class ApiConfig {
  ApiConfig._();

  /// Point a build at a server with
  /// `--dart-define=PORTAK_API_BASE_URL=http://127.0.0.1:8000/api/v1`.
  /// Empty on every build that was not pointed at one; those keep the demo
  /// repositories and sign-in.
  static const String baseUrl = String.fromEnvironment('PORTAK_API_BASE_URL');

  static bool get isConfigured => baseUrl.isNotEmpty;

  /// The Android emulator reaches the development machine on 10.0.2.2.
  static const String androidEmulatorBaseUrl = 'http://10.0.2.2:8000/api/v1';

  /// The local server, for the iOS simulator, desktop and web.
  static const String localBaseUrl = 'http://127.0.0.1:8000/api/v1';
}

/// The audience each build signs in as. A token belongs to exactly one
/// audience and is refused on another app's routes.
///
/// The portal build is four audiences (staff dashboard, transport company,
/// China partner, storage partner) and needs a choice on its sign-in screen
/// before it can talk to the server; until then it signs in as staff.
String apiAudienceFor(AppKind kind) {
  switch (kind) {
    case AppKind.portak:
      return 'customer_app';
    case AppKind.drivers:
      return 'driver_app';
    case AppKind.broker:
      return 'broker_app';
    case AppKind.portal:
      return 'staff_dashboard';
  }
}
