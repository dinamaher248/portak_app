import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// docs/api_readiness_report.md must name every data-source interface in
/// lib/, so it cannot silently fall behind the code.
void main() {
  test('the readiness report lists every repository interface', () {
    final report = File('docs/api_readiness_report.md').readAsStringSync();
    final pattern = RegExp(r'abstract interface class (\w+)');
    final names = <String>{};
    for (final entity in Directory('lib').listSync(recursive: true)) {
      if (entity is! File || !entity.path.endsWith('.dart')) continue;
      for (final m in pattern.allMatches(entity.readAsStringSync())) {
        names.add(m.group(1)!);
      }
    }
    expect(names, isNotEmpty);
    for (final name in names) {
      expect(report, contains(name), reason: '$name is not in the report');
    }
  });
}
