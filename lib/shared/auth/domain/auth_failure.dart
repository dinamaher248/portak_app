/// Why a sign-in step failed.
enum AuthFailure {
  /// The text is not a valid phone number.
  invalidPhone,

  /// The text is not a valid email address.
  invalidEmail,

  /// No account for this phone or email in this app.
  notRegistered,

  /// The code is empty, the wrong length or not the one sent.
  wrongCode,

  /// The code is older than its lifetime.
  codeExpired,

  /// Too many wrong tries for this code; a new code is needed.
  tooManyAttempts,

  /// No connection.
  offline,

  /// The server answered with an error.
  serverError,

  /// Sign-in is not connected to anything (outside demo mode).
  unavailable,
}

class AuthException implements Exception {
  const AuthException(this.failure);

  final AuthFailure failure;

  @override
  String toString() => 'AuthException($failure)';
}
