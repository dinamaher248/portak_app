/// What the server asks for when a staff sign-in needs a second step.
///
/// Only the admin dashboard audience uses it. The app has no screen for this
/// step yet; [SecondFactorRequiredException] is what a caller sees instead of
/// a session, so the step cannot be skipped by accident.
class SecondFactorChallenge {
  const SecondFactorChallenge({
    required this.id,
    required this.method,
    this.expiresAt,
    this.hint,
  });

  final String id;
  final String method;
  final DateTime? expiresAt;

  /// Where the code was sent, when the server says (masked).
  final String? hint;
}

class SecondFactorRequiredException implements Exception {
  const SecondFactorRequiredException(this.challenge);

  final SecondFactorChallenge challenge;

  @override
  String toString() => 'SecondFactorRequiredException(${challenge.method})';
}
