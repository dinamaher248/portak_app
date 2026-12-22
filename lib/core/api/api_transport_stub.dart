import 'api_transport.dart';

/// The transport used where `dart:io` does not exist (a web build). It lets
/// the app compile and start; every call fails with a clear reason instead of
/// a missing symbol. A web build needs an HTTP transport before it can talk
/// to the server.
ApiTransport createApiTransport() => const _UnsupportedApiTransport();

class _UnsupportedApiTransport implements ApiTransport {
  const _UnsupportedApiTransport();

  @override
  Future<ApiResponse> send(ApiRequest request) async {
    throw const ApiTransportException(ApiTransportFailure.unsupported);
  }
}
