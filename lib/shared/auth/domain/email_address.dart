import 'login_identifier.dart';

/// An email address, trimmed and lower-cased. The check is deliberately
/// simple (something@something.tld); the server decides what it accepts.
class EmailAddress extends LoginIdentifier {
  const EmailAddress._(this.address);

  final String address;

  @override
  IdentifierKind get kind => IdentifierKind.email;

  @override
  String get value => address;

  @override
  String get display => address;

  static EmailAddress? tryParse(String input) {
    final text = input.trim().toLowerCase();
    if (text.isEmpty || text.length > 254) return null;
    if (!RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s.]{2,}$').hasMatch(text)) return null;
    return EmailAddress._(text);
  }
}
