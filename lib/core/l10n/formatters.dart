import 'package:intl/intl.dart';

/// Locale-aware formatting. Digits stay Western in both languages, as in the
/// design. Date symbols are loaded by the Flutter localization delegates.
class AppFormatters {
  AppFormatters._();

  static String number(num value) => NumberFormat('#,##0.##', 'en').format(value);

  /// An amount with the currency's own decimals: `2,845.00` for the dollar,
  /// `2,845` for the pound.
  static String money(num value, {int decimals = 2}) => NumberFormat(
        decimals == 0 ? '#,##0' : '#,##0.${'0' * decimals}',
        'en',
      ).format(value);

  /// The currency label always follows the amount: `2,850 ج.س`.
  static String amount(num value, String currencyLabel) =>
      '${number(value)} $currencyLabel';

  /// Example: `الجمعة 28 مايو 2024 · 14:38`.
  static String dateTime(DateTime value, String languageCode) {
    final date = DateFormat('EEEE d MMMM y', languageCode)
      ..useNativeDigits = false;
    final time = DateFormat('HH:mm', 'en');
    return '${date.format(value)} · ${time.format(value)}';
  }

  /// Day and month only, for an expected date: `28 مايو`.
  static String dayMonth(DateTime value, String languageCode) {
    final date = DateFormat('d MMMM', languageCode)..useNativeDigits = false;
    return date.format(value);
  }

  /// `mm:ss`, or `h:mm:ss` from one hour. Negative values show as zero.
  static String countdown(Duration value) {
    final safe = value.isNegative ? Duration.zero : value;
    String two(int n) => n.toString().padLeft(2, '0');
    final minutes = two(safe.inMinutes.remainder(60));
    final seconds = two(safe.inSeconds.remainder(60));
    return safe.inHours > 0
        ? '${safe.inHours}:$minutes:$seconds'
        : '$minutes:$seconds';
  }
}
