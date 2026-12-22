import '../../../core/api/api.dart';

/// One build's link to the server: where it is, and the token that is signed
/// in. The sign-in fills the token; every other API repository reads it
/// through [client], so there is one client and one token per app.
class ApiConnection {
  ApiConnection({String? baseUrl, ApiTransport? transport})
      : baseUrl = baseUrl ?? ApiConfig.baseUrl,
        _transport = transport;

  final String baseUrl;
  final ApiTransport? _transport;

  String? _token;
  ApiClient? _client;

  /// False when the build was not pointed at a server.
  bool get isConfigured => baseUrl.isNotEmpty;

  String? get token => _token;

  set token(String? value) => _token = value;

  ApiClient get client => _client ??= ApiClient(
        baseUrl: baseUrl,
        transport: _transport,
        tokenProvider: () async => _token,
        onUnauthenticated: () => _token = null,
      );
}
