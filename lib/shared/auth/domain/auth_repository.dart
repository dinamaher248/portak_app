import '../../../core/app/app_config.dart';
import 'auth_session.dart';
import 'login_identifier.dart';

/// Code rules, confirmed by the project owner on 9 Dec 2026 as matching the
/// Laravel contract.
const int otpLength = 6;
const Duration otpLifetime = Duration(minutes: 5);
const int maxCodeAttempts = 5;

/// Default wait before a code can be sent again. Configurable per build.
const Duration defaultResendCooldown = Duration(seconds: 30);

/// Sign-in by phone or email and a one-time code. Every method throws
/// [AuthException] when a step fails.
abstract interface class AuthRepository {
  /// Sends a code to [identifier] for [app].
  Future<void> requestCode({
    required LoginIdentifier identifier,
    required AppKind app,
  });

  Future<AuthSession> verifyCode({
    required LoginIdentifier identifier,
    required String code,
    required AppKind app,
  });

  Future<void> signOut();
}

/// Scenarios a demo build can force, so error states can be reviewed.
enum DemoScenario { normal, offline, serverError }

/// Implemented by a demo repository so the screens can show sample accounts,
/// the sample code and a scenario switch. Real repositories do not have it.
abstract interface class AuthDemoControls {
  bool get demoEnabled;
  String get demoCode;
  List<String> demoIdentifiersFor(AppKind app, IdentifierKind kind);
  DemoScenario get scenario;
  set scenario(DemoScenario value);
}
