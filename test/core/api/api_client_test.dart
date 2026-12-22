import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';

import 'package:portak_app/core/api/api.dart';

/// A transport that answers with whatever it was given and remembers the
/// request, so the client can be checked without a server.
class FakeTransport implements ApiTransport {
  FakeTransport(this.answer);

  ApiResponse answer;
  ApiRequest? last;
  ApiTransportException? failure;
  int calls = 0;

  @override
  Future<ApiResponse> send(ApiRequest request) async {
    calls++;
    last = request;
    final thrown = failure;
    if (thrown != null) throw thrown;
    return answer;
  }
}

ApiResponse envelope(Object? data, {int status = 200}) => ApiResponse(
      statusCode: status,
      body: jsonEncode(<String, Object?>{
        'success': status < 400,
        'message': 'ok',
        'data': data,
      }),
    );

void main() {
  late FakeTransport transport;
  late ApiClient client;

  setUp(() {
    transport = FakeTransport(envelope(<String, Object?>{'hello': 'world'}));
    client = ApiClient(
      baseUrl: 'http://127.0.0.1:8000/api/v1',
      transport: transport,
      languageCode: () => 'ar',
      requestId: () => 'request-0001',
      tokenProvider: () async => 'token-123',
    );
  });

  test('a successful answer gives back only the data part', () async {
    final data = await client.getObject('/customer/wallet');
    expect(data['hello'], 'world');
  });

  test('the contract headers are sent', () async {
    await client.send('POST', '/auth/logout');
    final request = transport.last!;
    expect(request.method, 'POST');
    expect(request.headers['Accept'], 'application/json');
    expect(request.headers['Accept-Language'], 'ar');
    expect(request.headers['Authorization'], 'Bearer token-123');
    expect(request.headers['X-Request-Id'], 'request-0001');
  });

  test('a body is sent as JSON with a content type', () async {
    await client.send(
      'POST',
      '/auth/otp/request',
      body: <String, Object?>{'phone': '+249999000011'},
    );
    final request = transport.last!;
    expect(request.headers['Content-Type'], contains('application/json'));
    expect(jsonDecode(request.body!), <String, Object?>{'phone': '+249999000011'});
  });

  test('the idempotency key is sent only when asked for', () async {
    await client.send('POST', '/a');
    expect(transport.last!.headers.containsKey('Idempotency-Key'), isFalse);
    await client.send('POST', '/b', idempotencyKey: 'key-1');
    expect(transport.last!.headers['Idempotency-Key'], 'key-1');
  });

  test('query parameters keep the ones already in the path', () async {
    await client.send('GET', '/customer/shipments?limit=5', query: <String, String>{'status': 'delivered'});
    final url = transport.last!.url;
    expect(url.queryParameters['limit'], '5');
    expect(url.queryParameters['status'], 'delivered');
    expect(url.toString(), startsWith('http://127.0.0.1:8000/api/v1/customer/shipments'));
  });

  test('an error answer becomes an ApiException with its code', () async {
    transport.answer = ApiResponse(
      statusCode: 422,
      body: jsonEncode(<String, Object?>{
        'success': false,
        'message': 'The given data was invalid.',
        'code': 'otp_invalid',
        'errors': <String, Object?>{
          'code': <String>['wrong'],
        },
      }),
    );
    expect(
      () => client.send('POST', '/auth/otp/verify'),
      throwsA(
        isA<ApiException>()
            .having((e) => e.status, 'status', 422)
            .having((e) => e.code, 'code', 'otp_invalid')
            .having((e) => e.errors['code'], 'errors', <String>['wrong']),
      ),
    );
  });

  test('a 401 tells the app to sign out', () async {
    var signedOut = false;
    final guarded = ApiClient(
      baseUrl: 'http://127.0.0.1:8000/api/v1',
      transport: transport,
      onUnauthenticated: () => signedOut = true,
    );
    transport.answer = ApiResponse(
      statusCode: 401,
      body: jsonEncode(<String, Object?>{'success': false, 'code': 'unauthenticated'}),
    );
    await expectLater(guarded.send('GET', '/customer/wallet'), throwsA(isA<ApiException>()));
    expect(signedOut, isTrue);
  });

  test('a body that is not JSON is reported, not guessed at', () async {
    transport.answer = const ApiResponse(statusCode: 200, body: '<html>oops</html>');
    expect(
      () => client.send('GET', '/health'),
      throwsA(isA<ApiException>().having((e) => e.code, 'code', 'malformed_response')),
    );
  });

  test('no connection is passed up as it is', () async {
    transport.failure = const ApiTransportException(ApiTransportFailure.offline);
    expect(
      () => client.send('GET', '/health'),
      throwsA(isA<ApiTransportException>()),
    );
  });
}
