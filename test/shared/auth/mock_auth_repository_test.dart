import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/app/app_config.dart';
import 'package:portak_app/portals/access/data/mock_portal_access_repository.dart';
import 'package:portak_app/portals/access/domain/portal_access_grant.dart';
import 'package:portak_app/shared/auth/data/mock_auth_repository.dart';
import 'package:portak_app/shared/auth/domain/auth_failure.dart';
import 'package:portak_app/shared/auth/domain/auth_repository.dart';
import 'package:portak_app/shared/auth/domain/email_address.dart';
import 'package:portak_app/shared/auth/domain/login_identifier.dart';
import 'package:portak_app/shared/auth/domain/phone_number.dart';

DateTime _now = DateTime(2026, 12, 9, 10);

MockAuthRepository _repo({bool demo = true, Duration? sessionLifetime}) =>
    MockAuthRepository(
      demo: demo,
      latency: Duration.zero,
      sessionLifetime: sessionLifetime,
      clock: () => _now,
    );

LoginIdentifier _phone(String n) => PhoneNumber.tryParse(n)!;
LoginIdentifier _email(String e) => EmailAddress.tryParse(e)!;

Future<AuthFailure?> _failureOf(Future<Object?> Function() action) async {
  try {
    await action();
  } on AuthException catch (e) {
    return e.failure;
  }
  return null;
}

void main() {
  setUp(() => _now = DateTime(2026, 12, 9, 10));

  test('the rules of the code match the contract', () {
    expect(otpLength, 6);
    expect(otpLifetime, const Duration(minutes: 5));
    expect(maxCodeAttempts, 5);
    expect(defaultResendCooldown, const Duration(seconds: 30));
    expect(_repo().demoCode.length, 6);
  });

  test('outside demo mode every request is unavailable', () async {
    final repo = _repo(demo: false);
    expect(
      await _failureOf(
        () => repo.requestCode(identifier: _phone('900000001'), app: AppKind.portak),
      ),
      AuthFailure.unavailable,
    );
    expect(repo.demoEnabled, isFalse);
  });

  test('an account is registered for one app only', () async {
    final repo = _repo();
    expect(
      await _failureOf(
        () => repo.requestCode(identifier: _phone('900000002'), app: AppKind.portak),
      ),
      AuthFailure.notRegistered,
    );
    expect(
      await _failureOf(
        () => repo.requestCode(identifier: _email('nobody@demo.test'), app: AppKind.portak),
      ),
      AuthFailure.notRegistered,
    );
  });

  test('phone and email both sign in the same account', () async {
    for (final id in [_phone('900000001'), _email('customer@demo.test')]) {
      final repo = _repo();
      await repo.requestCode(identifier: id, app: AppKind.portak);
      final session = await repo.verifyCode(
        identifier: id,
        code: repo.demoCode,
        app: AppKind.portak,
      );
      expect(session.userId, 'demo-customer');
      expect(session.app, AppKind.portak);
      expect(session.identifier, id);
    }
  });

  test('an international number signs in', () async {
    final repo = _repo();
    final id = _phone('+86 10000000006');
    await repo.requestCode(identifier: id, app: AppKind.portal);
    final session = await repo.verifyCode(
      identifier: id,
      code: repo.demoCode,
      app: AppKind.portal,
    );
    expect(session.userId, 'demo-china');
  });

  test('a wrong code, or no code requested, is rejected', () async {
    final repo = _repo();
    final id = _phone('900000001');
    expect(
      await _failureOf(
        () => repo.verifyCode(identifier: id, code: repo.demoCode, app: AppKind.portak),
      ),
      AuthFailure.wrongCode,
    );
    await repo.requestCode(identifier: id, app: AppKind.portak);
    expect(
      await _failureOf(
        () => repo.verifyCode(identifier: id, code: '000000', app: AppKind.portak),
      ),
      AuthFailure.wrongCode,
    );
  });

  test('a code works once', () async {
    final repo = _repo();
    final id = _phone('900000001');
    await repo.requestCode(identifier: id, app: AppKind.portak);
    await repo.verifyCode(identifier: id, code: repo.demoCode, app: AppKind.portak);
    expect(
      await _failureOf(
        () => repo.verifyCode(identifier: id, code: repo.demoCode, app: AppKind.portak),
      ),
      AuthFailure.wrongCode,
    );
  });

  test('a code expires after five minutes', () async {
    final repo = _repo();
    final id = _phone('900000001');
    await repo.requestCode(identifier: id, app: AppKind.portak);
    _now = _now.add(const Duration(minutes: 5));
    // Exactly five minutes is still valid.
    await repo.verifyCode(identifier: id, code: repo.demoCode, app: AppKind.portak);

    await repo.requestCode(identifier: id, app: AppKind.portak);
    _now = _now.add(const Duration(minutes: 5, seconds: 1));
    expect(
      await _failureOf(
        () => repo.verifyCode(identifier: id, code: repo.demoCode, app: AppKind.portak),
      ),
      AuthFailure.codeExpired,
    );
  });

  test('five wrong tries lock the code, a new code resets them', () async {
    final repo = _repo();
    final id = _phone('900000001');
    await repo.requestCode(identifier: id, app: AppKind.portak);
    for (var i = 1; i < maxCodeAttempts; i++) {
      expect(
        await _failureOf(
          () => repo.verifyCode(identifier: id, code: '000000', app: AppKind.portak),
        ),
        AuthFailure.wrongCode,
      );
    }
    expect(
      await _failureOf(
        () => repo.verifyCode(identifier: id, code: '000000', app: AppKind.portak),
      ),
      AuthFailure.tooManyAttempts,
    );
    // Even the right code is refused now.
    expect(
      await _failureOf(
        () => repo.verifyCode(identifier: id, code: repo.demoCode, app: AppKind.portak),
      ),
      AuthFailure.tooManyAttempts,
    );
    await repo.requestCode(identifier: id, app: AppKind.portak);
    await repo.verifyCode(identifier: id, code: repo.demoCode, app: AppKind.portak);
  });

  test('a session can carry an expiry', () async {
    final repo = _repo(sessionLifetime: const Duration(days: 30));
    final id = _phone('900000001');
    await repo.requestCode(identifier: id, app: AppKind.portak);
    final session = await repo.verifyCode(
      identifier: id,
      code: repo.demoCode,
      app: AppKind.portak,
    );
    expect(session.expiresAt, _now.add(const Duration(days: 30)));
    expect(session.isExpired(_now), isFalse);
    expect(session.isExpired(_now.add(const Duration(days: 31))), isTrue);
  });

  test('the offline and server-error scenarios fail every step', () async {
    final repo = _repo();
    final id = _phone('900000001');
    repo.scenario = DemoScenario.offline;
    expect(
      await _failureOf(() => repo.requestCode(identifier: id, app: AppKind.portak)),
      AuthFailure.offline,
    );
    repo.scenario = DemoScenario.serverError;
    expect(
      await _failureOf(() => repo.requestCode(identifier: id, app: AppKind.portak)),
      AuthFailure.serverError,
    );
    repo.scenario = DemoScenario.normal;
    await repo.requestCode(identifier: id, app: AppKind.portak);
  });

  test('every app has demo phones and emails', () {
    final repo = _repo();
    for (final app in AppKind.values) {
      expect(repo.demoIdentifiersFor(app, IdentifierKind.phone), isNotEmpty, reason: app.name);
      expect(repo.demoIdentifiersFor(app, IdentifierKind.email), isNotEmpty, reason: app.name);
    }
  });

  test('demo phones and emails are unique, and all phones are valid', () {
    final phones = MockAuthRepository.accounts.map((a) => a.phone);
    final emails = MockAuthRepository.accounts.map((a) => a.email);
    expect(phones.toSet().length, phones.length);
    expect(emails.toSet().length, emails.length);
    for (final account in MockAuthRepository.accounts) {
      expect(PhoneNumber.tryParse(account.phone)?.e164, account.phone);
      expect(EmailAddress.tryParse(account.email)?.address, account.email);
    }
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
