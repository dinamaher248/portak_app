/// Why a sign-in step failed. Expiry, attempt limits and lock-outs are not
/// listed because the rules are not decided.
enum AuthFailure {
  /// The number is not a valid Sudan mobile number.
  invalidPhone,

  /// No account for this number in this app.
  notRegistered,

  /// The code is empty, the wrong length or not the one sent.
  wrongCode,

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
