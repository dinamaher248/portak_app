import 'package:equatable/equatable.dart';

import '../../../core/app/app_config.dart';
import 'login_identifier.dart';

/// Who is signed in to one build. There is no token yet; when the API is
/// connected, tokens belong in secure storage, not in preferences.
class AuthSession extends Equatable {
  const AuthSession({
    required this.userId,
    required this.displayName,
    required this.identifier,
    required this.app,
    this.expiresAt,
  });

  final String userId;
  final String displayName;
  final LoginIdentifier identifier;
  final AppKind app;

  /// Null means the session does not expire on its own (the server decides).
  final DateTime? expiresAt;

  bool isExpired(DateTime now) {
    final end = expiresAt;
    return end != null && !now.isBefore(end);
  }

  @override
  List<Object?> get props => [userId, displayName, identifier, app, expiresAt];
}
