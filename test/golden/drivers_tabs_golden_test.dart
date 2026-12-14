import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/drivers/drivers_shell.dart';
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
}

void main() {
  testWidgets('driver tabs', (tester) async {
    await _loadFonts();
    SharedPreferences.setMockInitialValues({
      'auth_session_drivers':
          '{"userId":"demo-driver","displayName":"محمد علي حسن",'
              '"kind":"phone","identifier":"+249900000002",'
              '"app":"drivers","expiresAt":null}',
    });
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final preferences = await SharedPreferences.getInstance();
    await tester.pumpWidget(
      AppRoot(
        config: driversConfig,
        preferences: preferences,
        splashDuration: Duration.zero,
        home: const DriversShell(startWithOnboarding: false),
      ),
    );
    await tester.pumpAndSettle();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('drv_onboarding.png'),
    );
    await tester.tap(find.byKey(const Key('onboarding_skip')));
    await tester.pumpAndSettle();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('drv_home.png'),
    );
    for (final (key, file) in <(String, String)>[
      ('home_tab_1', 'drv_tasks.png'),
      ('nav_trips', 'drv_trips.png'),
      ('home_tab_3', 'drv_earnings.png'),
      ('nav_account', 'drv_account.png'),
    ]) {
      await tester.tap(find.byKey(Key(key)));
      await tester.pumpAndSettle();
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile(file),
      );
    }
  });
}
