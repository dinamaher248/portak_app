import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/icons/lucide_icon.dart';
import 'package:portak_app/core/icons/lucide_icons.dart';

Future<void> _loadFonts() async {
  final mono = FontLoader('DM Mono');
  for (final f in ['Regular', 'Medium']) {
    mono.addFont(Future.value(ByteData.view(
        File('assets/fonts/DMMono-$f.ttf').readAsBytesSync().buffer)));
  }
  await mono.load();
}

/// Renders every icon in the set on one sheet so the glyph shapes can be
/// compared against the design by eye.
void main() {
  testWidgets('icons sheet', (tester) async {
    await _loadFonts();
    tester.view.physicalSize = const Size(900, 700);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final names = LucideIcons.all.keys.toList()..sort();
    await tester.pumpWidget(MaterialApp(
      debugShowCheckedModeBanner: false,
      home: ColoredBox(
        color: const Color(0xFFFFFFFF),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Wrap(
            spacing: 14,
            runSpacing: 14,
            children: [
              for (final name in names)
                SizedBox(
                  width: 96,
                  child: Column(
                    children: [
                      LucideIcon(
                        LucideIcons.all[name]!,
                        size: 40,
                        color: const Color(0xFF071A33),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        name,
                        textDirection: TextDirection.ltr,
                        style: const TextStyle(
                          fontFamily: 'DM Mono',
                          fontSize: 9,
                          color: Color(0xFF617286),
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
    ));
    await tester.pumpAndSettle();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('icons_sheet.png'),
    );
  });
}
