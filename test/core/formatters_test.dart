import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:portak_app/core/l10n/formatters.dart';

void main() {
  setUpAll(() => initializeDateFormatting('ar'));

  test('amount uses separators and puts the currency after the number', () {
    expect(AppFormatters.amount(2850000, 'ج.س'), '2,850,000 ج.س');
  });

  test('date uses Arabic names and Western digits', () {
    final text = AppFormatters.dateTime(DateTime(2026, 12, 4, 14, 38), 'ar');
    expect(text, contains('الجمعة'));
    expect(text, contains('2026'));
    expect(text, endsWith('14:38'));
  });

  test('countdown formats minutes, hours and expired values', () {
    expect(AppFormatters.countdown(const Duration(minutes: 30)), '30:00');
    expect(
      AppFormatters.countdown(const Duration(hours: 1, seconds: 5)),
      '1:00:05',
    );
    expect(AppFormatters.countdown(const Duration(seconds: -3)), '00:00');
  });
}
