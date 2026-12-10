import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/app/app_config.dart';
import 'package:portak_app/shared/auth/data/mock_auth_repository.dart';
import 'package:portak_app/shared/auth/data/preferences_session_store.dart';
import 'package:portak_app/shared/auth/domain/auth_failure.dart';
import 'package:portak_app/shared/auth/domain/auth_repository.dart';
import 'package:portak_app/shared/auth/domain/auth_session.dart';
import 'package:portak_app/shared/auth/domain/login_identifier.dart';
import 'package:portak_app/shared/auth/domain/phone_number.dart';
import 'package:portak_app/shared/auth/presentation/auth_cubit.dart';
import 'package:portak_app/shared/auth/presentation/auth_state.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Counts what reaches the repository.
class _Spy implements AuthRepository {
  _Spy(this.inner);

  final AuthRepository inner;
  int requests = 0;
  int verifies = 0;

  @override
  Future<void> requestCode({
    required LoginIdentifier identifier,
    required AppKind app,
  }) {
    requests++;
    return inner.requestCode(identifier: identifier, app: app);
  }

  @override
  Future<AuthSession> verifyCode({
    required LoginIdentifier identifier,
    required String code,
    required AppKind app,
  }) {
    verifies++;
    return inner.verifyCode(identifier: identifier, code: code, app: app);
  }

  @override
  Future<void> signOut() => inner.signOut();
}

const _code = '123456';

void main() {
  late _Spy spy;

  AuthCubit cubit({
    Duration cooldown = Duration.zero,
    PreferencesSessionStore? store,
    Duration? sessionLifetime,
    DateTime Function()? clock,
  }) {
    spy = _Spy(
      MockAuthRepository(
        demo: true,
        latency: Duration.zero,
        sessionLifetime: sessionLifetime,
      ),
    );
    return AuthCubit(
      spy,
      app: AppKind.portak,
      store: store,
      resendCooldown: cooldown,
      clock: clock,
    );
  }

  Future<PreferencesSessionStore> store() async {
    SharedPreferences.setMockInitialValues({});
    return PreferencesSessionStore(
      await SharedPreferences.getInstance(),
      AppKind.portak,
    );
  }

  test('starts signed out', () {
    final c = cubit();
    expect(c.state, const AuthState());
    c.close();
  });

  test('an invalid phone fails without asking the repository', () async {
    final c = cubit();
    await c.submitIdentifier('123', IdentifierKind.phone);
    expect(c.state.status, AuthStatus.signedOut);
    expect(c.state.failure, AuthFailure.invalidPhone);
    expect(spy.requests, 0);
    await c.close();
  });

  test('an invalid email fails without asking the repository', () async {
    final c = cubit();
    await c.submitIdentifier('not-an-email', IdentifierKind.email);
    expect(c.state.failure, AuthFailure.invalidEmail);
    expect(spy.requests, 0);
    await c.close();
  });

  test('an unknown account stays on the first step with its failure', () async {
    final c = cubit();
    await c.submitIdentifier('911111111', IdentifierKind.phone);
    expect(c.state.status, AuthStatus.signedOut);
    expect(c.state.failure, AuthFailure.notRegistered);
    await c.close();
  });

  test('a known phone moves to the code step', () async {
    final c = cubit();
    await c.submitIdentifier('0900000001', IdentifierKind.phone);
    expect(c.state.status, AuthStatus.awaitingCode);
    expect(c.state.identifier, PhoneNumber.tryParse('+249900000001'));
    expect(c.state.failure, isNull);
    await c.close();
  });

  test('a known email moves to the code step and signs in', () async {
    final c = cubit();
    await c.submitIdentifier('Customer@demo.test', IdentifierKind.email);
    expect(c.state.status, AuthStatus.awaitingCode);
    await c.submitCode(_code);
    expect(c.state.status, AuthStatus.signedIn);
    expect(c.state.session?.userId, 'demo-customer');
    await c.close();
  });

  test('a short code fails without asking the repository', () async {
    final c = cubit();
    await c.submitIdentifier('900000001', IdentifierKind.phone);
    await c.submitCode('12345');
    expect(c.state.status, AuthStatus.awaitingCode);
    expect(c.state.failure, AuthFailure.wrongCode);
    expect(spy.verifies, 0);
    await c.close();
  });

  test('a wrong code keeps the code step, the right one signs in', () async {
    final c = cubit();
    await c.submitIdentifier('900000001', IdentifierKind.phone);
    await c.submitCode('000000');
    expect(c.state.status, AuthStatus.awaitingCode);
    expect(c.state.failure, AuthFailure.wrongCode);

    await c.submitCode(_code);
    expect(c.state.status, AuthStatus.signedIn);
    expect(c.state.session?.userId, 'demo-customer');
    expect(c.state.failure, isNull);
    await c.close();
  });

  test('five wrong codes show the too-many-tries failure', () async {
    final c = cubit();
    await c.submitIdentifier('900000001', IdentifierKind.phone);
    for (var i = 0; i < maxCodeAttempts; i++) {
      await c.submitCode('000000');
    }
    expect(c.state.failure, AuthFailure.tooManyAttempts);
    expect(c.state.status, AuthStatus.awaitingCode);
    await c.close();
  });

  test('a code is ignored before an identifier was accepted', () async {
    final c = cubit();
    await c.submitCode(_code);
    expect(c.state, const AuthState());
    expect(spy.verifies, 0);
    await c.close();
  });

  test('change identifier goes back to the first step', () async {
    final c = cubit();
    await c.submitIdentifier('900000001', IdentifierKind.phone);
    c.changeIdentifier();
    expect(c.state, const AuthState());
    await c.close();
  });

  test('resend is refused during the wait and allowed after it', () async {
    final c = cubit(cooldown: const Duration(seconds: 1));
    await c.submitIdentifier('900000001', IdentifierKind.phone);
    expect(c.state.resendSeconds, 1);
    await c.resendCode();
    expect(spy.requests, 1);

    await Future<void>.delayed(const Duration(milliseconds: 1300));
    expect(c.state.resendSeconds, 0);
    await c.resendCode();
    expect(spy.requests, 2);
    expect(c.state.status, AuthStatus.awaitingCode);
    await c.close();
  });

  test('a failed resend keeps the code step with the failure', () async {
    final c = cubit();
    await c.submitIdentifier('900000001', IdentifierKind.phone);
    (spy.inner as MockAuthRepository).scenario = DemoScenario.offline;
    await c.resendCode();
    expect(c.state.status, AuthStatus.awaitingCode);
    expect(c.state.failure, AuthFailure.offline);
    await c.close();
  });

  group('saved session', () {
    test('without a store, restore does nothing', () async {
      final c = cubit();
      await c.restore();
      expect(c.state, const AuthState());
      await c.close();
    });

    test('nothing saved: restoring ends signed out', () async {
      final c = cubit(store: await store());
      expect(c.state.status, AuthStatus.restoring);
      await c.restore();
      expect(c.state, const AuthState());
      await c.close();
    });

    test('signing in saves the session and a new cubit restores it', () async {
      final s = await store();
      final first = cubit(store: s);
      await first.submitIdentifier('900000001', IdentifierKind.phone);
      await first.submitCode(_code);
      await first.close();

      final second = cubit(store: s);
      await second.restore();
      expect(second.state.status, AuthStatus.signedIn);
      expect(second.state.session?.userId, 'demo-customer');
      expect(second.state.identifier, PhoneNumber.tryParse('+249900000001'));
      await second.close();
    });

    test('sign out clears it, so the next start is signed out', () async {
      final s = await store();
      final first = cubit(store: s);
      await first.submitIdentifier('900000001', IdentifierKind.phone);
      await first.submitCode(_code);
      await first.signOut();
      expect(first.state, const AuthState());
      await first.close();

      final second = cubit(store: s);
      await second.restore();
      expect(second.state.status, AuthStatus.signedOut);
      await second.close();
    });

    test('an expired session is dropped and cleared', () async {
      final s = await store();
      final first = cubit(store: s, sessionLifetime: const Duration(days: 1));
      await first.submitIdentifier('900000001', IdentifierKind.phone);
      await first.submitCode(_code);
      await first.close();

      final later = DateTime.now().add(const Duration(days: 2));
      final second = cubit(store: s, clock: () => later);
      await second.restore();
      expect(second.state.status, AuthStatus.signedOut);
      expect(await s.load(), isNull);
      await second.close();
    });

    test('a session saved for another app is not restored', () async {
      SharedPreferences.setMockInitialValues({});
      final prefs = await SharedPreferences.getInstance();
      final drivers = PreferencesSessionStore(prefs, AppKind.drivers);
      final first = AuthCubit(
        MockAuthRepository(demo: true, latency: Duration.zero),
        app: AppKind.drivers,
        store: drivers,
        resendCooldown: Duration.zero,
      );
      await first.submitIdentifier('900000002', IdentifierKind.phone);
      await first.submitCode(_code);
      await first.close();

      final portak = PreferencesSessionStore(prefs, AppKind.portak);
      expect(await portak.load(), isNull);
      expect(await drivers.load(), isNotNull);
    });

    test('a damaged entry is cleared instead of blocking sign-in', () async {
      SharedPreferences.setMockInitialValues({'auth_session_portak': '{oops'});
      final prefs = await SharedPreferences.getInstance();
      final s = PreferencesSessionStore(prefs, AppKind.portak);
      expect(await s.load(), isNull);
      expect(prefs.getString('auth_session_portak'), isNull);
    });
  });
}
