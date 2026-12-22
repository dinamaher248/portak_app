/// One HTTP exchange, with no dependency on a particular client.
///
/// The API layer talks to a server only through this interface, so the
/// transport can be swapped, and faked in tests, without touching anything
/// above it.
enum ApiTransportFailure {
  /// The device has no usable connection.
  offline,

  /// The server did not answer in time.
  timeout,

  /// This build cannot make HTTP calls at all (a web build without one).
  unsupported,
}

class ApiTransportException implements Exception {
  const ApiTransportException(this.failure);

  final ApiTransportFailure failure;

  @override
  String toString() => 'ApiTransportException($failure)';
}

/// One request: everything the transport needs and nothing else.
class ApiRequest {
  const ApiRequest({
    required this.method,
    required this.url,
    required this.headers,
    this.body,
    this.bodyBytes,
    this.timeout = const Duration(seconds: 30),
  });

  final String method;
  final Uri url;
  final Map<String, String> headers;

  /// UTF-8 JSON text, or null for a request without a body.
  final String? body;

  /// A raw body (a multipart upload), used instead of [body] when set.
  final List<int>? bodyBytes;
  final Duration timeout;
}

class ApiResponse {
  const ApiResponse({required this.statusCode, required this.body});

  final int statusCode;

  /// The body as text; the client decides how to read it.
  final String body;
}

abstract interface class ApiTransport {
  Future<ApiResponse> send(ApiRequest request);
}
