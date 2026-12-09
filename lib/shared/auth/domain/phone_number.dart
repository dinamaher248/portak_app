import 'login_identifier.dart';

/// A phone number in E.164 form: "+", then 8 to 15 digits, the first not 0.
///
/// Numbers typed with "+" or "00" are international. A number typed without
/// them is read as a Sudan number (country code 249, nine digits, an optional
/// leading 0) because the first market is Sudan.
class PhoneNumber extends LoginIdentifier {
  const PhoneNumber._(this.e164);

  static const String defaultCountryCode = '249';
  static const int sudanNationalLength = 9;

  final String e164;

  @override
  IdentifierKind get kind => IdentifierKind.phone;

  @override
  String get value => e164;

  /// For display. Always read left to right, even in Arabic.
  @override
  String get display => e164;

  /// Null when [input] is not a valid number. Accepts spaces, dashes, dots,
  /// brackets and Arabic-Indic digits.
  static PhoneNumber? tryParse(String input) {
    final cleaned =
        _toAscii(input).replaceAll(RegExp(r'[\s\-().]'), '');
    if (cleaned.isEmpty) return null;

    String candidate;
    if (cleaned.startsWith('+')) {
      candidate = cleaned;
    } else if (cleaned.startsWith('00')) {
      candidate = '+${cleaned.substring(2)}';
    } else if (cleaned.startsWith(defaultCountryCode) &&
        cleaned.length == defaultCountryCode.length + sudanNationalLength) {
      candidate = '+$cleaned';
    } else {
      final national =
          cleaned.startsWith('0') ? cleaned.substring(1) : cleaned;
      if (!RegExp('^\\d{$sudanNationalLength}\$').hasMatch(national)) {
        return null;
      }
      candidate = '+$defaultCountryCode$national';
    }

    if (!RegExp(r'^\+[1-9]\d{7,14}$').hasMatch(candidate)) return null;
    return PhoneNumber._(candidate);
  }

  static String _toAscii(String input) {
    final buffer = StringBuffer();
    for (final unit in input.runes) {
      if (unit >= 0x0660 && unit <= 0x0669) {
        buffer.writeCharCode(0x30 + unit - 0x0660);
      } else if (unit >= 0x06F0 && unit <= 0x06F9) {
        buffer.writeCharCode(0x30 + unit - 0x06F0);
      } else {
        buffer.writeCharCode(unit);
      }
    }
    return buffer.toString();
  }
}
