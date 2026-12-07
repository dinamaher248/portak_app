import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/app/app_config.dart';
import 'package:portak_app/shared/auth/data/mock_auth_repository.dart';
import 'package:portak_app/shared/auth/domain/auth_failure.dart';
import 'package:portak_app/shared/auth/domain/auth_repository.dart';
import 'package:portak_app/shared/auth/domain/auth_session.dart';
import 'package:portak_app/shared/auth/domain/phone_number.dart';
import 'package:portak_app/shared/auth/presentation/auth_cubit.dart';
import 'package:portak_app/shared/auth/presentation/auth_state.dart';

/// Counts what reaches the repository.
class _Spy implements AuthRepository {
  _Spy(this.inner);

  final AuthRepository inner;
  int requests = 0;
  int verifies = 0;

  @override
  Future<void> requestCode({required PhoneNumber phone, required AppKind app}) {
    requests++;
    return inner.requestCode(phone: phone, app: app);
  }

  @override
  Future<AuthSession> verifyCode({
    required PhoneNumber phone,
    required String code,
    required AppKind app,
  }) {
    verifies++;
    return inner.verifyCode(phone: phone, code: code, app: app);
  }

  @override
  Future<void> signOut() => inner.signOut();
}

void main() {
  late _Spy spy;

  AuthCubit cubit({Duration cooldown = Duration.zero}) {
    spy = _Spy(MockAuthRepository(demo: true, latency: Duration.zero));
    return AuthCubit(spy, app: AppKind.portak, resendCooldown: cooldown);
  }

  test('starts signed out', () {
    final c = cubit();
    expect(c.state, const AuthState());
    c.close();
  });

  test('an invalid number fails without asking the repository', () async {
    final c = cubit();
    await c.submitPhone('123');
    expect(c.state.status, AuthStatus.signedOut);
    expect(c.state.failure, AuthFailure.invalidPhone);
    expect(spy.requests, 0);
    await c.close();
  });

  test('an unknown number stays on the phone step with its failure', () async {
    final c = cubit();
    await c.submitPhone('911111111');
    expect(c.state.status, AuthStatus.signedOut);
    expect(c.state.failure, AuthFailure.notRegistered);
    await c.close();
  });

  test('a known number moves to the code step', () async {
    final c = cubit();
    await c.submitPhone('0900000001');
    expect(c.state.status, AuthStatus.awaitingCode);
    expect(c.state.phone?.national, '900000001');
    expect(c.state.failure, isNull);
    await c.close();
  });

  test('a short code fails without asking the repository', () async {
    final c = cubit();
    await c.submitPhone('900000001');
    await c.submitCode('12');
    expect(c.state.status, AuthStatus.awaitingCode);
    expect(c.state.failure, AuthFailure.wrongCode);
    expect(spy.verifies, 0);
    await c.close();
  });

  test('a wrong code keeps the code step, the right one signs in', () async {
    final c = cubit();
    await c.submitPhone('900000001');
    await c.submitCode('0000');
    expect(c.state.status, AuthStatus.awaitingCode);
    expect(c.state.failure, AuthFailure.wrongCode);

    await c.submitCode('1234');
    expect(c.state.status, AuthStatus.signedIn);
    expect(c.state.session?.userId, 'demo-customer');
    expect(c.state.failure, isNull);
    await c.close();
  });

  test('a code is ignored before a number was accepted', () async {
    final c = cubit();
    await c.submitCode('1234');
    expect(c.state, const AuthState());
    expect(spy.verifies, 0);
    await c.close();
  });

  test('change number goes back to the first step', () async {
    final c = cubit();
    await c.submitPhone('900000001');
    c.changeNumber();
    expect(c.state, const AuthState());
    await c.close();
  });

  test('sign out clears the session', () async {
    final c = cubit();
    await c.submitPhone('900000001');
    await c.submitCode('1234');
    await c.signOut();
    expect(c.state, const AuthState());
    await c.close();
  });

  test('resend is refused during the wait and allowed after it', () async {
    final c = cubit(cooldown: const Duration(seconds: 1));
    await c.submitPhone('900000001');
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
    await c.submitPhone('900000001');
    (spy.inner as MockAuthRepository).scenario = DemoScenario.offline;
    await c.resendCode();
    expect(c.state.status, AuthStatus.awaitingCode);
    expect(c.state.failure, AuthFailure.offline);
    await c.close();
  });
}
