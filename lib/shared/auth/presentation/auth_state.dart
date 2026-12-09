import 'package:equatable/equatable.dart';

import '../domain/auth_failure.dart';
import '../domain/auth_session.dart';
import '../domain/login_identifier.dart';

enum AuthStatus {
  /// Looking for a saved session.
  restoring,
  signedOut,
  sendingCode,
  awaitingCode,
  verifying,
  signedIn,
}

class AuthState extends Equatable {
  const AuthState({
    this.status = AuthStatus.signedOut,
    this.identifier,
    this.session,
    this.failure,
    this.resendSeconds = 0,
  });

  final AuthStatus status;
  final LoginIdentifier? identifier;
  final AuthSession? session;

  /// The last step's failure, cleared when the next step starts.
  final AuthFailure? failure;

  /// Seconds until the code can be sent again; 0 means now.
  final int resendSeconds;

  @override
  List<Object?> get props =>
      [status, identifier, session, failure, resendSeconds];
}
