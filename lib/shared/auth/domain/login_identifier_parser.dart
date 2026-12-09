import 'email_address.dart';
import 'login_identifier.dart';
import 'phone_number.dart';

/// Reads what was typed as the given kind; null when it is not valid.
LoginIdentifier? parseIdentifier(String input, IdentifierKind kind) {
  switch (kind) {
    case IdentifierKind.phone:
      return PhoneNumber.tryParse(input);
    case IdentifierKind.email:
      return EmailAddress.tryParse(input);
  }
}
