import '../../../core/app/app_config.dart';
import '../../../core/demo/demo_mode.dart';
import '../domain/auth_failure.dart';
import '../domain/auth_repository.dart';
import '../domain/auth_session.dart';
import '../domain/login_identifier.dart';

/// A made-up account for demo mode. Phones and emails are not real (emails
/// use the reserved .test domain).
class DemoAccount {
  const DemoAccount({
    required this.phone,
    required this.email,
    required this.userId,
    required this.name,
    required this.app,
  });

  /// E.164.
  final String phone;
  final String email;
  final String userId;
  final String name;
  final AppKind app;

  bool matches(LoginIdentifier identifier) =>
      identifier.kind == IdentifierKind.phone
          ? identifier.value == phone
          : identifier.value == email;
}

class _PendingCode {
  _PendingCode(this.identifier, this.issuedAt);

  final LoginIdentifier identifier;
  final DateTime issuedAt;
  int wrongAttempts = 0;
}

/// Sign-in against made-up accounts, with the code rules of the contract: six
/// digits, valid for five minutes, five tries per code. Outside demo mode
/// every request fails with [AuthFailure.unavailable], so nobody signs in on
/// a build that is not connected to a server.
class MockAuthRepository implements AuthRepository, AuthDemoControls {
  MockAuthRepository({
    bool? demo,
    this.latency = const Duration(milliseconds: 600),
    this.demoCode = '123456',
    this.sessionLifetime,
    DateTime Function()? clock,
  })  : demoEnabled = demo ?? DemoMode.enabled,
        _clock = clock ?? DateTime.now;

  @override
  final bool demoEnabled;

  @override
  final String demoCode;

  final Duration latency;

  /// How long a new session lasts. Null: it does not expire (no rule decided).
  final Duration? sessionLifetime;

  final DateTime Function() _clock;

  @override
  DemoScenario scenario = DemoScenario.normal;

  _PendingCode? _pending;

  /// User IDs of portal accounts match the sample grants in the portal
  /// access mock. The China partner has an international number on purpose.
  static const List<DemoAccount> accounts = [
    DemoAccount(
      phone: '+249900000001',
      email: 'customer@demo.test',
      userId: 'demo-customer',
      name: 'Demo customer',
      app: AppKind.portak,
    ),
    DemoAccount(
      phone: '+249900000002',
      email: 'driver@demo.test',
      userId: 'demo-driver',
      name: 'Demo driver',
      app: AppKind.drivers,
    ),
    DemoAccount(
      phone: '+249900000004',
      email: 'companydriver@demo.test',
      userId: 'demo-company-driver',
      name: 'Demo company driver',
      app: AppKind.drivers,
    ),
    DemoAccount(
      phone: '+249900000003',
      email: 'broker@demo.test',
      userId: 'demo-broker',
      name: 'Demo customs broker',
      app: AppKind.broker,
    ),
    DemoAccount(
      phone: '+249900000005',
      email: 'admin@demo.test',
      userId: 'demo-admin',
      name: 'Demo administrator',
      app: AppKind.portal,
    ),
    DemoAccount(
      phone: '+8610000000006',
      email: 'china@demo.test',
      userId: 'demo-china',
      name: 'Demo China partner',
      app: AppKind.portal,
    ),
    DemoAccount(
      phone: '+249900000009',
      email: 'transport@demo.test',
      userId: 'demo-transport',
      name: 'Demo transport company',
      app: AppKind.portal,
    ),
    DemoAccount(
      phone: '+249900000007',
      email: 'storage@demo.test',
      userId: 'demo-storage',
      name: 'Demo storage partner',
      app: AppKind.portal,
    ),
    DemoAccount(
      phone: '+249900000008',
      email: 'former@demo.test',
      userId: 'demo-withdrawn',
      name: 'Demo former partner',
      app: AppKind.portal,
    ),
  ];

  @override
  List<String> demoIdentifiersFor(AppKind app, IdentifierKind kind) => [
        for (final a in accounts)
          if (a.app == app) kind == IdentifierKind.phone ? a.phone : a.email,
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

  DemoAccount? _find(LoginIdentifier identifier, AppKind app) {
    for (final a in accounts) {
      if (a.app == app && a.matches(identifier)) return a;
    }
    return null;
  }

  @override
  Future<void> requestCode({
    required LoginIdentifier identifier,
    required AppKind app,
  }) async {
    await _checkAvailable();
    if (_find(identifier, app) == null) {
      throw const AuthException(AuthFailure.notRegistered);
    }
    // A new code replaces the old one and resets the tries.
    _pending = _PendingCode(identifier, _clock());
  }

  @override
  Future<AuthSession> verifyCode({
    required LoginIdentifier identifier,
    required String code,
    required AppKind app,
  }) async {
    await _checkAvailable();
    final account = _find(identifier, app);
    if (account == null) throw const AuthException(AuthFailure.notRegistered);

    final pending = _pending;
    if (pending == null || pending.identifier != identifier) {
      throw const AuthException(AuthFailure.wrongCode);
    }
    if (pending.wrongAttempts >= maxCodeAttempts) {
      throw const AuthException(AuthFailure.tooManyAttempts);
    }
    final now = _clock();
    if (now.difference(pending.issuedAt) > otpLifetime) {
      _pending = null;
      throw const AuthException(AuthFailure.codeExpired);
    }
    if (code != demoCode) {
      pending.wrongAttempts++;
      throw AuthException(
        pending.wrongAttempts >= maxCodeAttempts
            ? AuthFailure.tooManyAttempts
            : AuthFailure.wrongCode,
      );
    }
    _pending = null;
    final lifetime = sessionLifetime;
    return AuthSession(
      userId: account.userId,
      displayName: account.name,
      identifier: identifier,
      app: app,
      expiresAt: lifetime == null ? null : now.add(lifetime),
    );
  }

  @override
  Future<void> signOut() async {
    _pending = null;
  }
}
