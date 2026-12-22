/// A request that reached the server and came back as an error.
///
/// The server always answers with `{success: false, message, code, errors}`;
/// [code] is the machine-readable part and the only thing to branch on.
class ApiException implements Exception {
  const ApiException({
    required this.status,
    required this.code,
    this.message = '',
    this.errors = const <String, List<String>>{},
    this.requestId,
  });

  final int status;
  final String code;

  /// Localised text from the server, for display only.
  final String message;

  /// Field-level validation messages (422 only).
  final Map<String, List<String>> errors;

  /// Echo of `X-Request-Id`; quote it when reporting a bug.
  final String? requestId;

  bool get isUnauthenticated => status == 401;
  bool get isForbidden => status == 403;
  bool get isNotFound => status == 404;
  bool get isConflict => status == 409;
  bool get isValidation => status == 422;
  bool get isThrottled => status == 429;
  bool get isInsufficientFunds => status == 402;
  bool get isWalletFrozen => status == 423;

  bool hasCode(String value) => code == value;

  @override
  String toString() => 'ApiException($status $code)';
}
