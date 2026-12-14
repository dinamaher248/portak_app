import 'package:flutter/painting.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/icons/lucide_icon.dart';
import 'package:portak_app/core/icons/lucide_icon_data.dart';
import 'package:portak_app/core/icons/lucide_icons.dart';

void main() {
  group('parseLucidePath', () {
    test('reads absolute and relative line commands', () {
      final path = parseLucidePath('M5 12h14');
      final bounds = path.getBounds();
      expect(bounds.left, 5);
      expect(bounds.top, 12);
      expect(bounds.right, 19);
      expect(bounds.bottom, 12);
    });

    test('closes a subpath back to its start', () {
      final path = parseLucidePath('M4 4h8v8Z');
      final bounds = path.getBounds();
      expect(bounds, const Rect.fromLTRB(4, 4, 12, 12));
    });

    test('reads curves and arcs without throwing', () {
      expect(() => parseLucidePath('M12 5a7 7 0 1 0 0 14'), returnsNormally);
      expect(() => parseLucidePath('M12 22c2-2 4-4 4-8'), returnsNormally);
    });

    test('rejects a path that does not start with a command', () {
      expect(() => parseLucidePath('12 5'), throwsFormatException);
    });
  });

  test('every icon in the set parses inside the 24x24 box', () {
    for (final entry in LucideIcons.all.entries) {
      for (final shape in entry.value.shapes) {
        if (shape is! LucidePathShape) continue;
        final bounds = parseLucidePath(shape.d).getBounds();
        expect(bounds.width + bounds.height, greaterThan(0),
            reason: entry.key);
        expect(bounds.left, greaterThanOrEqualTo(-0.5), reason: entry.key);
        expect(bounds.top, greaterThanOrEqualTo(-0.5), reason: entry.key);
        expect(bounds.right, lessThanOrEqualTo(24.5), reason: entry.key);
        expect(bounds.bottom, lessThanOrEqualTo(24.5), reason: entry.key);
      }
    }
  });
}
