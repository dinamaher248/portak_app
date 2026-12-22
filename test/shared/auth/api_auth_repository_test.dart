import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';

import 'package:portak_app/core/api/api.dart';
import 'package:portak_app/core/app/app_config.dart';
import 'package:portak_app/shared/auth/data/api_auth_repository.dart';
import 'package:portak_app/shared/auth/data/api_connection.dart';
import 'package:portak_app/shared/auth/domain/auth_failure.dart';
import 'package:portak_app/shared/auth/domain/auth_session.dart';
import 'package:portak_app/shared/auth/domain/login_identifier.dart';
import 'package:portak_app/shared/auth/domain/login_identifier_parser.dart';
import 'package:portak_app/shared/auth/domain/second_factor.dart';
import 'package:portak_app/shared/auth/domain/session_store.dart';

class FakeTransport implements ApiTransport {
  FakeTransport(this.answer);

  ApiResponse answer;
  ApiRequest? last;
  int calls = 0;

  @override
  Future<ApiResponse> send(ApiRequest request) async {
    calls++;
    last = request;
    return answer;
  }
}

class MemoryStore implements SessionStore {
  AuthSession? saved;

  @override
  Future<void> clear() async => saved = null;

  @override
  Future<AuthSession?> load() async => saved;

  @override
  Future<void> save(AuthSession session) async => saved = session;
}

ApiResponse ok(Object? data, {int status = 200}) => ApiResponse(
      statusCode: status,
      body: jsonEncode(<String, Object?>{'success': true, 'message': 'ok', 'data': data}),
    );

ApiResponse error(int status, String code) => ApiResponse(
      statusCode: status,
      body: jsonEncode(<String, Object?>{'success': false, 'message': 'no', 'code': code}),
    );

void main() {
  final identifier = parseIdentifier('+249999000011', IdentifierKind.phone)!;

  late FakeTransport transport;
  late MemoryStore store;
  late ApiConnection connection;
  late ApiAuthRepository repository;

  setUp(() {
    transport = FakeTransport(ok(null));
    store = MemoryStore();
    connection = ApiConnection(
      baseUrl: 'http://127.0.0.1:8000/api/v1',
      transport: transport,
    );
    repository = ApiAuthRepository(
      kind: AppKind.portak,
      connection: connection,
      store: store,
      deviceName: 'test-device',
    );
  });

  test('asking for a code sends the phone and the audience', () async {
    await repository.requestCode(identifier: identifier, app: AppKind.portak);
    final body = jsonDecode(transport.last!.body!) as Map<String, Object?>;
    expect(body['phone'], '+249999000011');
    expect(body['audience'], 'customer_app');
    expect(body.containsKey('email'), isFalse);
  });

  test('a good code returns a session and keeps the token', () async {
    transport.answer = ok(<String, Object?>{
      'status': 'authenticated',
      'token': 'token-abc',
      'token_type': 'Bearer',
      'expires_at': '2027-01-21T00:00:00+00:00',
      'abilities': <String>['*'],
      'user': <String, Object?>{'id': 7, 'name': 'Dina', 'phone': '+249999000011', 'locale': 'ar'},
    });
    final session = await repository.verifyCode(
      identifier: identifier,
      code: '123456',
      app: AppKind.portak,
    );
    expect(session.token, 'token-abc');
    expect(session.userId, '7');
    expect(session.displayName, 'Dina');
    expect(session.expiresAt, isNotNull);
    expect(connection.token, 'token-abc');
    final body = jsonDecode(transport.last!.body!) as Map<String, Object?>;
    expect(body['code'], '123456');
    expect(body['device_name'], 'test-device');
    expect(body['audience'], 'customer_app');
  });

  test('a wrong code is reported as a wrong code', () async {
    transport.answer = error(422, 'otp_invalid');
    expect(
      () => repository.verifyCode(identifier: identifier, code: '000000', app: AppKind.portak),
      throwsA(isA<AuthException>().having((e) => e.failure, 'failure', AuthFailure.wrongCode)),
    );
  });

  test('an expired code is reported as expired', () async {
    transport.answer = error(422, 'otp_expired');
    expect(
      () => repository.verifyCode(identifier: identifier, code: '000000', app: AppKind.portak),
      throwsA(isA<AuthException>().having((e) => e.failure, 'failure', AuthFailure.codeExpired)),
    );
  });

  test('too many requests are reported as too many attempts', () async {
    transport.answer = error(429, 'too_many_requests');
    expect(
      () => repository.requestCode(identifier: identifier, app: AppKind.portak),
      throwsA(
        isA<AuthException>()
            .having((e) => e.failure, 'failure', AuthFailure.tooManyAttempts),
      ),
    );
  });

  test('a staff answer with no token asks for the second factor', () async {
    transport.answer = ok(<String, Object?>{
      'status': 'second_factor_required',
      'auth_challenge': <String, Object?>{
        'id': 'challenge-1',
        'expires_at': '2026-12-22T15:00:00+00:00',
        'method': 'totp',
        'payload': <String, Object?>{'hint': '••• 1234'},
      },
    });
    expect(
      () => repository.verifyCode(identifier: identifier, code: '123456', app: AppKind.portal),
      throwsA(
        isA<SecondFactorRequiredException>()
            .having((e) => e.challenge.id, 'id', 'challenge-1')
            .having((e) => e.challenge.hint, 'hint', '••• 1234'),
      ),
    );
  });

  test('the second factor step returns the session', () async {
    transport.answer = ok(<String, Object?>{
      'status': 'authenticated',
      'token': 'token-staff',
      'user': <String, Object?>{'id': 1, 'name': 'Admin'},
    });
    final session = await repository.verifySecondFactor(
      challengeId: 'challenge-1',
      proof: '123456',
      identifier: identifier,
      app: AppKind.portal,
    );
    expect(session.token, 'token-staff');
    final body = jsonDecode(transport.last!.body!) as Map<String, Object?>;
    expect(body['auth_challenge_id'], 'challenge-1');
    expect(body['proof'], '123456');
  });

  test('signing out drops the token even when the call fails', () async {
    connection.token = 'token-abc';
    transport.answer = error(500, 'server_error');
    await repository.signOut();
    expect(connection.token, isNull);
  });

  test('a saved session gives the token back after a restart', () async {
    store.saved = AuthSession(
      userId: '7',
      displayName: 'Dina',
      identifier: identifier,
      app: AppKind.portak,
      token: 'token-saved',
    );
    final restarted = ApiAuthRepository(
      kind: AppKind.portak,
      connection: ApiConnection(
        baseUrl: 'http://127.0.0.1:8000/api/v1',
        transport: transport,
      ),
      store: store,
    );
    expect(await restarted.token(), 'token-saved');
  });
}
