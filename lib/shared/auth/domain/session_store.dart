import 'auth_session.dart';

/// Keeps the signed-in session between launches.
abstract interface class SessionStore {
  /// The saved session, or null when there is none.
  Future<AuthSession?> load();

  Future<void> save(AuthSession session);

  Future<void> clear();
}
