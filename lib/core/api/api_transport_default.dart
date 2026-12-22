/// Picks the transport for the platform being built.
export 'api_transport_stub.dart' if (dart.library.io) 'api_transport_io.dart';
