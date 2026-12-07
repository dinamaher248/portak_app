import '../../../core/app/app_config.dart';
import '../../../core/demo/demo_mode.dart';
import '../domain/auth_failure.dart';
import '../domain/auth_repository.dart';
import '../domain/auth_session.dart';
import '../domain/phone_number.dart';

/// A made-up account for demo mode. Numbers and names are not real.
class DemoAccount {
  const DemoAccount({
    required this.national,
    required this.userId,
    required this.name,
    required this.app,
  });

  final String national;
  final String userId;
  final String name;
  final AppKind app;
}

/// Sign-in against made-up accounts. Outside demo mode every request fails
/// with [AuthFailure.unavailable], so nobody signs in on a build that is not
/// connected to a server.
class MockAuthRepository implements AuthRepository, AuthDemoControls {
  MockAuthRepository({
    bool? demo,
    this.latency = const Duration(milliseconds: 600),
    this.demoCode = '1234',
  }) : demoEnabled = demo ?? DemoMode.enabled;

  @override
  final bool demoEnabled;

  @override
  final String demoCode;

  final Duration latency;

  @override
  DemoScenario scenario = DemoScenario.normal;

  PhoneNumber? _codeSentTo;

  /// User IDs of portal accounts match the sample grants in the portal
  /// access mock.
  static const List<DemoAccount> accounts = [
    DemoAccount(
      national: '900000001',
      userId: 'demo-customer',
      name: 'Demo customer',
      app: AppKind.portak,
    ),
    DemoAccount(
      national: '900000002',
      userId: 'demo-driver',
      name: 'Demo driver',
      app: AppKind.drivers,
    ),
    DemoAccount(
      national: '900000003',
      userId: 'demo-broker',
      name: 'Demo customs broker',
      app: AppKind.broker,
    ),
    DemoAccount(
      national: '900000005',
      userId: 'demo-admin',
      name: 'Demo administrator',
      app: AppKind.portal,
    ),
    DemoAccount(
      national: '900000006',
      userId: 'demo-china',
      name: 'Demo China partner',
      app: AppKind.portal,
    ),
    DemoAccount(
      national: '900000007',
      userId: 'demo-storage',
      name: 'Demo storage partner',
      app: AppKind.portal,
    ),
    DemoAccount(
      national: '900000008',
      userId: 'demo-withdrawn',
      name: 'Demo former partner',
      app: AppKind.portal,
    ),
  ];

  @override
  List<String> demoNumbersFor(AppKind app) => [
        for (final a in accounts)
          if (a.app == app) a.national,
      ];

  Future<void> _checkAvailable() async {
    await Future<void>.delayed(latency);
    if (!demoEnabled) throw const AuthException(AuthFailure.unavailable);
    switch (scenario) {
      case DemoScenario.offline:
        throw const AuthException(AuthFailure.offline);
      case DemoScenario.serverError:
        throw const AuthException(AuthFailure.serverError);
      case DemoScenario.normal:
        break;
    }
  }

  DemoAccount? _find(PhoneNumber phone, AppKind app) {
    for (final a in accounts) {
      if (a.national == phone.national && a.app == app) return a;
    }
    return null;
  }

  @override
  Future<void> requestCode({
    required PhoneNumber phone,
    required AppKind app,
  }) async {
    await _checkAvailable();
    if (_find(phone, app) == null) {
      throw const AuthException(AuthFailure.notRegistered);
    }
    _codeSentTo = phone;
  }

  @override
  Future<AuthSession> verifyCode({
    required PhoneNumber phone,
    required String code,
    required AppKind app,
  }) async {
    await _checkAvailable();
    final account = _find(phone, app);
    if (account == null) throw const AuthException(AuthFailure.notRegistered);
    if (_codeSentTo != phone || code != demoCode) {
      throw const AuthException(AuthFailure.wrongCode);
    }
    _codeSentTo = null;
    return AuthSession(
      userId: account.userId,
      displayName: account.name,
      phone: phone,
      app: app,
    );
  }

  @override
  Future<void> signOut() async {
    _codeSentTo = null;
  }
}
