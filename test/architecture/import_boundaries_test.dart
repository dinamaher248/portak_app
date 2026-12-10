import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'import_boundary_checker.dart';

String _import(String target) => "import 'package:portak_app/$target';";

void main() {
  group('rules (synthetic files)', () {
    test('an app cannot import another app', () {
      expect(
        checkSource('apps/portak/a.dart', _import('apps/drivers/b.dart')),
        isNotEmpty,
      );
    });

    test('an app cannot import portals, and portals cannot import apps', () {
      expect(
        checkSource('apps/portak/a.dart', _import('portals/shell/b.dart')),
        isNotEmpty,
      );
      expect(
        checkSource('portals/shell/a.dart', _import('apps/portak/b.dart')),
        isNotEmpty,
      );
    });

    test('core and shared import neither apps nor portals', () {
      for (final zone in ['core', 'shared']) {
        expect(
          checkSource('$zone/a.dart', _import('apps/portak/b.dart')),
          isNotEmpty,
          reason: '$zone -> apps',
        );
        expect(
          checkSource('$zone/a.dart', _import('portals/shell/b.dart')),
          isNotEmpty,
          reason: '$zone -> portals',
        );
      }
      expect(
        checkSource('core/a.dart', _import('shared/b.dart')),
        isNotEmpty,
      );
    });

    test('relative imports are resolved before checking', () {
      expect(
        checkSource('apps/portak/x/a.dart', "import '../../drivers/b.dart';"),
        isNotEmpty,
      );
      expect(
        checkSource('apps/portak/x/a.dart', "import '../../../core/b.dart';"),
        isEmpty,
      );
    });

    test('exports and parts are checked like imports', () {
      expect(
        checkSource('core/a.dart', "export '../apps/portak/b.dart';"),
        isNotEmpty,
      );
    });

    test('an app may use core, shared and itself', () {
      final source = [
        _import('core/app/app.dart'),
        _import('shared/auth/a.dart'),
        _import('apps/portak/b.dart'),
      ].join('\n');
      expect(checkSource('apps/portak/a.dart', source), isEmpty);
    });

    test('new code cannot import legacy code', () {
      for (final from in ['core/a.dart', 'apps/portak/a.dart', 'portals/a.dart']) {
        expect(
          checkSource(from, _import('screens/user/a.dart')),
          isNotEmpty,
          reason: from,
        );
        expect(checkSource(from, _import('main.dart')), isNotEmpty);
      }
    });

    test('legacy code may only use legacy code and core', () {
      expect(
        checkSource('screens/a.dart', _import('core/theme/theme.dart')),
        isEmpty,
      );
      expect(
        checkSource('screens/a.dart', _import('apps/portak/b.dart')),
        isNotEmpty,
      );
    });

    test('each entry point reaches only its own target', () {
      expect(
        checkSource('main_portak.dart', _import('apps/portak/a.dart')),
        isEmpty,
      );
      expect(
        checkSource('main_portak.dart', _import('apps/drivers/a.dart')),
        isNotEmpty,
      );
      expect(
        checkSource('main_portak.dart', _import('portals/shell/a.dart')),
        isNotEmpty,
      );
      expect(
        checkSource('main_portal.dart', _import('portals/shell/a.dart')),
        isEmpty,
      );
      expect(
        checkSource('main_portal.dart', _import('apps/broker/a.dart')),
        isNotEmpty,
      );
    });

    test('dart: and other packages are ignored', () {
      const source = "import 'dart:io';\nimport 'package:flutter/material.dart';";
      expect(checkSource('core/a.dart', source), isEmpty);
    });
  });

  test('every file under lib/ respects the boundaries', () {
    final problems = checkTree(Directory('lib'));
    expect(problems, isEmpty, reason: problems.join('\n'));
  });
}
