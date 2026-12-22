import 'package:equatable/equatable.dart';

import '../../../core/app/app_config.dart';
import 'login_identifier.dart';

/// Who is signed in to one build, and the token the API calls carry.
///
/// The token is kept with the session in shared preferences today. That is
/// fine for development; a release build must move it to secure storage
/// (open item in docs/api_readiness_report.md).
class AuthSession extends Equatable {
  const AuthSession({
    required this.userId,
    required this.displayName,
    required this.identifier,
    required this.app,
    this.expiresAt,
    this.token,
  });

  final String userId;
  final String displayName;
  final LoginIdentifier identifier;
  final AppKind app;

  /// Null means the session does not expire on its own (the server decides).
  final DateTime? expiresAt;

  /// The bearer token for API calls. Null for a demo session.
  final String? token;

  bool isExpired(DateTime now) {
    final end = expiresAt;
    return end != null && !now.isBefore(end);
  }

  @override
  List<Object?> get props =>
      [userId, displayName, identifier, app, expiresAt, token];
}
