import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_shell.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<void> _loadFonts() async {
  final loader = FontLoader('Alexandria');
  for (final f in ['Regular', 'Medium', 'SemiBold', 'Bold', 'ExtraBold']) {
    final bytes = File('assets/fonts/Alexandria-$f.ttf').readAsBytesSync();
    loader.addFont(Future.value(ByteData.view(bytes.buffer)));
  }
  await loader.load();
  final mono = FontLoader('DM Mono');
  for (final f in ['Regular', 'Medium']) {
    final bytes = File('assets/fonts/DMMono-$f.ttf').readAsBytesSync();
    mono.addFont(Future.value(ByteData.view(bytes.buffer)));
  }
  await mono.load();
  final icons = FontLoader('MaterialIcons');
  icons.addFont(Future.value(ByteData.view(
      File('/tmp/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf')
          .readAsBytesSync()
          .buffer)));
  await icons.load();
}

/// The three customer onboarding slides, in Arabic, as the design draws them.
void main() {
  testWidgets('customer onboarding slides', (tester) async {
    await _loadFonts();
    SharedPreferences.setMockInitialValues({});
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final preferences = await SharedPreferences.getInstance();
    await tester.pumpWidget(
      AppRoot(
        config: portakConfig,
        preferences: preferences,
        splashDuration: Duration.zero,
        home: const PortakShell(),
      ),
    );
    await tester.pumpAndSettle();
    await tester.runAsync(() async {
      await precacheImage(
        AssetImage(portakConfig.branding.logoAsset),
        tester.element(find.byType(MaterialApp)),
      );
    });
    await tester.pumpAndSettle();

    for (final file in [
      'portak_onb_1_ar.png',
      'portak_onb_2_ar.png',
      'portak_onb_3_ar.png',
    ]) {
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile(file),
      );
      await tester.tap(find.byKey(const Key('onboarding_next')));
      await tester.pumpAndSettle();
    }
  });
}
