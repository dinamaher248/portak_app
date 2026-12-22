import '../../../core/api/api_config.dart';
import '../../../core/app/app_config.dart';
import '../domain/auth_repository.dart';
import 'api_auth_repository.dart';
import 'api_connection.dart';
import 'mock_auth_repository.dart';

/// The sign-in a build uses.
///
/// A build started with `--dart-define=PORTAK_API_BASE_URL=…` signs in against
/// the server; every other build keeps the demo repository, so nothing changes
/// for screenshots, golden tests and demos.
AuthRepository Function() authRepositoryFactory(
  AppKind kind, {
  ApiConnection? connection,
}) {
  if (!ApiConfig.isConfigured) return MockAuthRepository.new;
  return () => ApiAuthRepository(kind: kind, connection: connection);
}
