import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/app/app_config.dart';
import 'package:portak_app/portals/access/data/mock_portal_access_repository.dart';
import 'package:portak_app/portals/access/domain/portal_access_grant.dart';
import 'package:portak_app/shared/auth/data/mock_auth_repository.dart';
import 'package:portak_app/shared/auth/domain/auth_failure.dart';
import 'package:portak_app/shared/auth/domain/auth_repository.dart';
import 'package:portak_app/shared/auth/domain/phone_number.dart';

MockAuthRepository _repo({bool demo = true}) =>
    MockAuthRepository(demo: demo, latency: Duration.zero);

PhoneNumber _phone(String n) => PhoneNumber.tryParse(n)!;

Future<AuthFailure?> _failureOf(Future<Object?> Function() action) async {
  try {
    await action();
  } on AuthException catch (e) {
    return e.failure;
  }
  return null;
}

void main() {
  test('outside demo mode every request is unavailable', () async {
    final repo = _repo(demo: false);
    expect(
      await _failureOf(
        () => repo.requestCode(phone: _phone('900000001'), app: AppKind.portak),
      ),
      AuthFailure.unavailable,
    );
    expect(repo.demoEnabled, isFalse);
  });

  test('a number is registered for one app only', () async {
    final repo = _repo();
    expect(
      await _failureOf(
        () => repo.requestCode(phone: _phone('900000002'), app: AppKind.portak),
      ),
      AuthFailure.notRegistered,
    );
    expect(
      await _failureOf(
        () => repo.requestCode(phone: _phone('911111111'), app: AppKind.portak),
      ),
      AuthFailure.notRegistered,
    );
  });

  test('the right code signs in with the right session', () async {
    final repo = _repo();
    final phone = _phone('900000001');
    await repo.requestCode(phone: phone, app: AppKind.portak);
    final session = await repo.verifyCode(
      phone: phone,
      code: repo.demoCode,
      app: AppKind.portak,
    );
    expect(session.userId, 'demo-customer');
    expect(session.app, AppKind.portak);
    expect(session.phone, phone);
  });

  test('a wrong code, or no code requested, is rejected', () async {
    final repo = _repo();
    final phone = _phone('900000001');
    expect(
      await _failureOf(
        () => repo.verifyCode(phone: phone, code: repo.demoCode, app: AppKind.portak),
      ),
      AuthFailure.wrongCode,
    );
    await repo.requestCode(phone: phone, app: AppKind.portak);
    expect(
      await _failureOf(
        () => repo.verifyCode(phone: phone, code: '0000', app: AppKind.portak),
      ),
      AuthFailure.wrongCode,
    );
  });

  test('a code works once', () async {
    final repo = _repo();
    final phone = _phone('900000001');
    await repo.requestCode(phone: phone, app: AppKind.portak);
    await repo.verifyCode(phone: phone, code: repo.demoCode, app: AppKind.portak);
    expect(
      await _failureOf(
        () => repo.verifyCode(phone: phone, code: repo.demoCode, app: AppKind.portak),
      ),
      AuthFailure.wrongCode,
    );
  });

  test('the offline and server-error scenarios fail every step', () async {
    final repo = _repo();
    final phone = _phone('900000001');
    repo.scenario = DemoScenario.offline;
    expect(
      await _failureOf(() => repo.requestCode(phone: phone, app: AppKind.portak)),
      AuthFailure.offline,
    );
    repo.scenario = DemoScenario.serverError;
    expect(
      await _failureOf(() => repo.requestCode(phone: phone, app: AppKind.portak)),
      AuthFailure.serverError,
    );
    repo.scenario = DemoScenario.normal;
    await repo.requestCode(phone: phone, app: AppKind.portak);
  });

  test('every app has at least one demo number', () {
    final repo = _repo();
    for (final app in AppKind.values) {
      expect(repo.demoNumbersFor(app), isNotEmpty, reason: app.name);
    }
  });

  test('demo numbers are unique across the whole list', () {
    final numbers = MockAuthRepository.accounts.map((a) => a.national);
    expect(numbers.toSet().length, numbers.length);
  });

  test('every portal demo account matches a sample portal grant', () async {
    final portal = MockPortalAccessRepository(demo: true, latency: Duration.zero);
    for (final account in MockAuthRepository.accounts) {
      if (account.app != AppKind.portal) continue;
      final grants = await portal.grantsFor(account.userId);
      expect(grants, isNotEmpty, reason: account.userId);
    }
    final withdrawn = await portal.grantsFor('demo-withdrawn');
    expect(withdrawn.single.status, GrantStatus.withdrawn);
  });
}
