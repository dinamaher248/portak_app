import '../../../core/app/app_config.dart';
import 'auth_session.dart';
import 'phone_number.dart';

/// How many digits the sign-in code has. The old screen used four; the real
/// length is an open question.
const int otpLength = 4;

/// Sign-in by phone number and one-time code. Every method throws
/// [AuthException] when a step fails.
abstract interface class AuthRepository {
  /// Sends a code to [phone] for [app].
  Future<void> requestCode({required PhoneNumber phone, required AppKind app});

  Future<AuthSession> verifyCode({
    required PhoneNumber phone,
    required String code,
    required AppKind app,
  });

  Future<void> signOut();
}

/// Scenarios a demo build can force, so error states can be reviewed.
enum DemoScenario { normal, offline, serverError }

/// Implemented by a demo repository so the screens can show sample numbers,
/// the sample code and a scenario switch. Real repositories do not have it.
abstract interface class AuthDemoControls {
  bool get demoEnabled;
  String get demoCode;
  List<String> demoNumbersFor(AppKind app);
  DemoScenario get scenario;
  set scenario(DemoScenario value);
}
