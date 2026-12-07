import 'package:equatable/equatable.dart';

/// A Sudan mobile number: country code +249 and nine digits. The rule comes
/// from the old sign-in screen; numbers from other countries (for example
/// partners abroad) are an open question and are not accepted yet.
class PhoneNumber extends Equatable {
  const PhoneNumber._(this.national);

  static const String countryCode = '249';
  static const int nationalLength = 9;

  /// The nine digits after the country code.
  final String national;

  String get e164 => '+$countryCode$national';

  /// For display. Always read left to right, even in Arabic.
  String get display => '+$countryCode $national';

  /// Null when [input] is not a valid number. Accepts spaces, dashes,
  /// Arabic-Indic digits, a leading 0 and a +249, 00249 or 249 prefix.
  static PhoneNumber? tryParse(String input) {
    var digits = _toAscii(input).replaceAll(RegExp(r'[\s\-()]'), '');
    if (digits.startsWith('+$countryCode')) {
      digits = digits.substring(countryCode.length + 1);
    } else if (digits.startsWith('00$countryCode')) {
      digits = digits.substring(countryCode.length + 2);
    } else if (digits.startsWith(countryCode) &&
        digits.length == countryCode.length + nationalLength) {
      digits = digits.substring(countryCode.length);
    }
    if (digits.startsWith('0')) digits = digits.substring(1);
    if (!RegExp('^\\d{$nationalLength}\$').hasMatch(digits)) return null;
    return PhoneNumber._(digits);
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

  @override
  List<Object?> get props => [national];
}
