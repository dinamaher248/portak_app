import 'package:equatable/equatable.dart';

/// OPEN: the currency is not decided; this sample code is used until it is.
const String sampleTransportCurrency = 'USD';

/// A transport price in minor units (cents).
class Price extends Equatable {
  const Price(this.minor, {this.currency = sampleTransportCurrency});

  final int minor;
  final String currency;

  /// "1200.00 USD". Read left to right.
  String get display {
    final whole = minor ~/ 100;
    final cents = (minor % 100).toString().padLeft(2, '0');
    return '$whole.$cents $currency';
  }

  /// Parses "123", "123.4" or "123.45" (Arabic digits too). Null if not a
  /// positive amount with at most two decimals.
  static Price? tryParse(String input) {
    final ascii = _toAscii(input).trim().replaceAll(',', '.');
    final match = RegExp(r'^(\d{1,9})(?:\.(\d{1,2}))?$').firstMatch(ascii);
    if (match == null) return null;
    final whole = int.parse(match.group(1)!);
    final fraction = (match.group(2) ?? '').padRight(2, '0');
    final minor = whole * 100 + int.parse(fraction.isEmpty ? '0' : fraction);
    return minor > 0 ? Price(minor) : null;
  }

  static String _toAscii(String input) {
    final b = StringBuffer();
    for (final u in input.runes) {
      if (u >= 0x0660 && u <= 0x0669) {
        b.writeCharCode(0x30 + u - 0x0660);
      } else if (u >= 0x06F0 && u <= 0x06F9) {
        b.writeCharCode(0x30 + u - 0x06F0);
      } else {
        b.writeCharCode(u);
      }
    }
    return b.toString();
  }

  @override
  List<Object?> get props => [minor, currency];
}
