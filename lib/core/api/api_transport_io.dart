import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'api_transport.dart';

/// The transport used on Android, iOS and desktop: `dart:io`.
ApiTransport createApiTransport() => IoApiTransport();

class IoApiTransport implements ApiTransport {
  IoApiTransport({HttpClient? client, this.connectionTimeout = const Duration(seconds: 15)})
      : _client = client ?? HttpClient();

  final HttpClient _client;
  final Duration connectionTimeout;

  @override
  Future<ApiResponse> send(ApiRequest request) async {
    final HttpClientRequest outgoing;
    try {
      outgoing = await _client
          .openUrl(request.method, request.url)
          .timeout(connectionTimeout);
    } on TimeoutException {
      throw const ApiTransportException(ApiTransportFailure.timeout);
    } on SocketException {
      throw const ApiTransportException(ApiTransportFailure.offline);
    } on HttpException {
      throw const ApiTransportException(ApiTransportFailure.offline);
    }

    request.headers.forEach(outgoing.headers.set);
    final bytes = request.bodyBytes ??
        (request.body == null ? null : utf8.encode(request.body!));
    if (bytes != null) {
      outgoing.contentLength = bytes.length;
      outgoing.add(bytes);
    }

    final HttpClientResponse incoming;
    try {
      incoming = await outgoing.close().timeout(request.timeout);
    } on TimeoutException {
      throw const ApiTransportException(ApiTransportFailure.timeout);
    } on SocketException {
      throw const ApiTransportException(ApiTransportFailure.offline);
    } on HttpException {
      throw const ApiTransportException(ApiTransportFailure.offline);
    }

    final chunks = <int>[];
    try {
      await for (final chunk in incoming.timeout(request.timeout)) {
        chunks.addAll(chunk);
      }
    } on TimeoutException {
      throw const ApiTransportException(ApiTransportFailure.timeout);
    } on SocketException {
      throw const ApiTransportException(ApiTransportFailure.offline);
    } on HttpException {
      throw const ApiTransportException(ApiTransportFailure.offline);
    }

    return ApiResponse(
      statusCode: incoming.statusCode,
      body: utf8.decode(chunks, allowMalformed: true),
    );
  }
}
