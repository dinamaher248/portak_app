import 'package:equatable/equatable.dart';

import '../domain/auth_failure.dart';
import '../domain/auth_session.dart';
import '../domain/phone_number.dart';

enum AuthStatus { signedOut, sendingCode, awaitingCode, verifying, signedIn }

class AuthState extends Equatable {
  const AuthState({
    this.status = AuthStatus.signedOut,
    this.phone,
    this.session,
    this.failure,
    this.resendSeconds = 0,
  });

  final AuthStatus status;
  final PhoneNumber? phone;
  final AuthSession? session;

  /// The last step's failure, cleared when the next step starts.
  final AuthFailure? failure;

  /// Seconds until the code can be sent again; 0 means now.
  final int resendSeconds;

  @override
  List<Object?> get props => [status, phone, session, failure, resendSeconds];
}
