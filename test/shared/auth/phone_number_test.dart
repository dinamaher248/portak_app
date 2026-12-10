import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/shared/auth/domain/email_address.dart';
import 'package:portak_app/shared/auth/domain/login_identifier.dart';
import 'package:portak_app/shared/auth/domain/login_identifier_parser.dart';
import 'package:portak_app/shared/auth/domain/phone_number.dart';

void main() {
  group('valid phone numbers (E.164)', () {
    const accepted = {
      '912345678': '+249912345678',
      '0912345678': '+249912345678',
      '+249912345678': '+249912345678',
      '00249912345678': '+249912345678',
      '249912345678': '+249912345678',
      '+249 91 234 5678': '+249912345678',
      '091-234-5678': '+249912345678',
      '٩١٢٣٤٥٦٧٨': '+249912345678',
      '۰۹۱۲۳۴۵۶۷۸': '+249912345678',
      // Other countries need the + or 00.
      '+86 138 0013 8000': '+8613800138000',
      '0086 138 0013 8000': '+8613800138000',
      '+966512345678': '+966512345678',
    };
    for (final entry in accepted.entries) {
      test('accepts "${entry.key}"', () {
        expect(PhoneNumber.tryParse(entry.key)?.e164, entry.value);
      });
    }
  });

  group('invalid phone numbers', () {
    for (final input in [
      '',
      '   ',
      '12345',
      '9123456789',
      'abc',
      '91234567',
      '+0123456789',
      '+1234567',
      '+1234567890123456',
    ]) {
      test('rejects "$input"', () {
        expect(PhoneNumber.tryParse(input), isNull);
      });
    }
  });

  test('equal numbers are equal whatever the input format', () {
    expect(
      PhoneNumber.tryParse('0912345678'),
      PhoneNumber.tryParse('+249912345678'),
    );
  });

  group('email addresses', () {
    test('accepts and normalises', () {
      expect(
        EmailAddress.tryParse('  Admin@Demo.TEST ')?.address,
        'admin@demo.test',
      );
    });
    for (final input in ['', 'a', 'a@b', 'a@b.c', '@x.com', 'a b@x.com']) {
      test('rejects "$input"', () {
        expect(EmailAddress.tryParse(input), isNull);
      });
    }
  });

  test('the parser follows the chosen kind', () {
    expect(parseIdentifier('0912345678', IdentifierKind.phone), isA<PhoneNumber>());
    expect(parseIdentifier('a@b.com', IdentifierKind.phone), isNull);
    expect(parseIdentifier('a@b.com', IdentifierKind.email), isA<EmailAddress>());
    expect(parseIdentifier('0912345678', IdentifierKind.email), isNull);
  });

  test('a phone and an email with the same text are different', () {
    expect(PhoneNumber.tryParse('+249912345678') == EmailAddress.tryParse('a@b.com'), isFalse);
  });
}
