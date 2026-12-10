import 'package:equatable/equatable.dart';

enum IdentifierKind { phone, email }

/// What a person signs in with: a phone number or an email address. The
/// [value] is the canonical form the server would receive: E.164 for a
/// phone, lower case for an email.
abstract class LoginIdentifier extends Equatable {
  const LoginIdentifier();

  IdentifierKind get kind;
  String get value;

  /// For display. Read left to right, even in Arabic.
  String get display;

  @override
  List<Object?> get props => [kind, value];
}
