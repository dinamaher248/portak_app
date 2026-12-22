import 'dart:convert';
import 'dart:math';

import 'api_exception.dart';
import 'api_transport.dart';
import 'api_transport_default.dart';
import 'json_read.dart';

/// Supplies the bearer token for a request, or null when nobody is signed in.
typedef ApiTokenProvider = Future<String?> Function();

/// Called when the server rejects the token (401), so the app can sign out.
typedef ApiUnauthenticatedCallback = void Function();

/// One server, one client.
///
/// [send] is the only way to the server: it sets the headers the contract
/// asks for, puts the response envelope away and turns an error answer into
/// an [ApiException]. Nothing above this class sees a status code.
class ApiClient {
  ApiClient({
    required this.baseUrl,
    ApiTransport? transport,
    this.tokenProvider,
    this.onUnauthenticated,
    String Function()? languageCode,
    String Function()? requestId,
    this.timeout = const Duration(seconds: 30),
  })  : _transport = transport ?? createApiTransport(),
        _languageCode = languageCode ?? _defaultLanguageCode,
        _requestId = requestId ?? _newRequestId;

  /// For example `http://127.0.0.1:8000/api/v1`. A trailing slash is fine.
  final String baseUrl;

  final ApiTransport _transport;
  final ApiTokenProvider? tokenProvider;
  final ApiUnauthenticatedCallback? onUnauthenticated;
  final String Function() _languageCode;
  final String Function() _requestId;
  final Duration timeout;

  /// Sends one call and returns the `data` part of the answer.
  ///
  /// [idempotencyKey] is required by the wallet approval only; reuse the same
  /// key when retrying that one call.
  Future<Object?> send(
    String method,
    String path, {
    Map<String, Object?>? body,
    Map<String, String>? query,
    String? idempotencyKey,
    List<int>? bodyBytes,
    String? contentType,
    Duration? timeout,
  }) async {
    final requestId = _requestId();
    final headers = <String, String>{
      'Accept': 'application/json',
      'Accept-Language': _languageCode(),
      'X-Request-Id': requestId,
    };
    final token = await tokenProvider?.call();
    if (token != null && token.isNotEmpty) {
      headers['Authorization'] = 'Bearer $token';
    }
    if (idempotencyKey != null) {
      headers['Idempotency-Key'] = idempotencyKey;
    }
    String? payload;
    if (bodyBytes != null) {
      headers['Content-Type'] = contentType ?? 'application/octet-stream';
    } else if (body != null) {
      headers['Content-Type'] = 'application/json; charset=utf-8';
      payload = jsonEncode(body);
    }
    final response = await _transport.send(
      ApiRequest(
        method: method.toUpperCase(),
        url: _uri(path, query),
        headers: headers,
        body: payload,
        bodyBytes: bodyBytes,
        timeout: timeout ?? this.timeout,
      ),
    );
    return _unwrap(response, requestId);
  }

  /// Uploads one file as `multipart/form-data`; the answer is the JSON
  /// envelope like every other call.
  Future<Object?> postMultipart(
    String path, {
    required Map<String, String> fields,
    required String filename,
    required String contentType,
    required List<int> bytes,
  }) {
    const boundary = '----portak-boundary-7d1f3b';
    final head = StringBuffer();
    for (final entry in fields.entries) {
      head
        ..write('--$boundary\r\n')
        ..write('Content-Disposition: form-data; name="${entry.key}"\r\n\r\n')
        ..write('${entry.value}\r\n');
    }
    head
      ..write('--$boundary\r\n')
      ..write('Content-Disposition: form-data; name="file"; filename="$filename"\r\n')
      ..write('Content-Type: $contentType\r\n\r\n');
    final body = <int>[
      ...utf8.encode(head.toString()),
      ...bytes,
      ...utf8.encode('\r\n--$boundary--\r\n'),
    ];
    return send(
      'POST',
      path,
      bodyBytes: body,
      contentType: 'multipart/form-data; boundary=$boundary',
    );
  }

  Future<Map<String, Object?>> getObject(
    String path, {
    Map<String, String>? query,
  }) async =>
      asJsonMap(await send('GET', path, query: query));

  Future<List<Object?>> getList(
    String path, {
    Map<String, String>? query,
  }) async =>
      asJsonList(await send('GET', path, query: query));

  Future<Map<String, Object?>> postObject(
    String path, {
    Map<String, Object?>? body,
    String? idempotencyKey,
  }) async =>
      asJsonMap(
        await send('POST', path, body: body, idempotencyKey: idempotencyKey),
      );

  Uri _uri(String path, Map<String, String>? query) {
    final base = baseUrl.endsWith('/')
        ? baseUrl.substring(0, baseUrl.length - 1)
        : baseUrl;
    final suffix = path.startsWith('/') ? path : '/$path';
    final uri = Uri.parse('$base$suffix');
    if (query == null || query.isEmpty) return uri;
    return uri.replace(queryParameters: <String, String>{
      ...uri.queryParameters,
      ...query,
    });
  }

  Object? _unwrap(ApiResponse response, String requestId) {
    Object? decoded;
    final text = response.body.trim();
    if (text.isNotEmpty) {
      try {
        decoded = jsonDecode(text);
      } catch (_) {
        throw ApiException(
          status: response.statusCode,
          code: 'malformed_response',
          message: 'The server answered with something that is not JSON.',
          requestId: requestId,
        );
      }
    }
    if (response.statusCode == 401) {
      onUnauthenticated?.call();
    }
    if (decoded is Map) {
      final map = asJsonMap(decoded);
      final success = map['success'];
      if (success == false || response.statusCode >= 400) {
        throw ApiException(
          status: response.statusCode,
          code: asString(map['code']) ?? 'http_${response.statusCode}',
          message: asString(map['message']) ?? '',
          errors: _errors(map['errors']),
          requestId: requestId,
        );
      }
      return map['data'];
    }
    if (response.statusCode >= 400) {
      throw ApiException(
        status: response.statusCode,
        code: 'http_${response.statusCode}',
        requestId: requestId,
      );
    }
    return decoded;
  }

  Map<String, List<String>> _errors(Object? value) {
    final map = asJsonMap(value);
    if (map.isEmpty) return const <String, List<String>>{};
    return <String, List<String>>{
      for (final entry in map.entries)
        entry.key: <String>[
          for (final item in asJsonList(entry.value)) item.toString(),
        ],
    };
  }

  static String _defaultLanguageCode() => 'ar';

  static String _newRequestId() {
    const alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
    final random = Random.secure();
    return List<String>.generate(
      24,
      (_) => alphabet[random.nextInt(alphabet.length)],
    ).join();
  }
}
