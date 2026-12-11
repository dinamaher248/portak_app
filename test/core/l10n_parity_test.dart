import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The Arabic and English files must offer the same texts, with the same
/// placeholders, so no screen shows a missing or broken string.
Map<String, dynamic> _load(String lang) => jsonDecode(
      File('lib/core/l10n/arb/app_$lang.arb').readAsStringSync(),
    ) as Map<String, dynamic>;

Set<String> _keys(Map<String, dynamic> arb) =>
    arb.keys.where((k) => !k.startsWith('@')).toSet();

Set<String> _placeholders(String text) =>
    RegExp(r'\{(\w+)\}').allMatches(text).map((m) => m.group(1)!).toSet();

void main() {
  final ar = _load('ar');
  final en = _load('en');

  test('both languages have the same keys', () {
    expect(_keys(ar).difference(_keys(en)), isEmpty,
        reason: 'only in Arabic');
    expect(_keys(en).difference(_keys(ar)), isEmpty,
        reason: 'only in English');
  });

  test('every text has the same placeholders in both languages', () {
    for (final key in _keys(ar)) {
      final a = ar[key];
      final e = en[key];
      if (a is! String || e is! String) continue;
      expect(_placeholders(a), _placeholders(e), reason: key);
    }
  });

  test('no text is empty', () {
    for (final arb in [ar, en]) {
      for (final key in _keys(arb)) {
        final v = arb[key];
        if (v is String) expect(v.trim(), isNotEmpty, reason: key);
      }
    }
  });
}
