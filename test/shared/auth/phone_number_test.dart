import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/shared/auth/domain/phone_number.dart';

void main() {
  group('valid numbers', () {
    const accepted = {
      '912345678': '912345678',
      '0912345678': '912345678',
      '+249912345678': '912345678',
      '00249912345678': '912345678',
      '249912345678': '912345678',
      '+249 91 234 5678': '912345678',
      '091-234-5678': '912345678',
      '٩١٢٣٤٥٦٧٨': '912345678',
      '۰۹۱۲۳۴۵۶۷۸': '912345678',
    };
    for (final entry in accepted.entries) {
      test('accepts "${entry.key}"', () {
        expect(PhoneNumber.tryParse(entry.key)?.national, entry.value);
      });
    }
  });

  group('invalid numbers', () {
    for (final input in ['', '   ', '12345', '9123456789', 'abc', '+966512345678', '91234567']) {
      test('rejects "$input"', () {
        expect(PhoneNumber.tryParse(input), isNull);
      });
    }
  });

  test('formats the number', () {
    final phone = PhoneNumber.tryParse('0912345678')!;
    expect(phone.e164, '+249912345678');
    expect(phone.display, '+249 912345678');
  });

  test('equal numbers are equal whatever the input format', () {
    expect(PhoneNumber.tryParse('0912345678'), PhoneNumber.tryParse('+249912345678'));
  });
}
