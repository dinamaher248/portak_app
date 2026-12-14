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

Future<void> _precacheIcon(WidgetTester tester, String asset) async {
  await tester.runAsync(() async {
    await precacheImage(
      AssetImage(asset),
      tester.element(find.byType(MaterialApp)),
    );
  });
  await tester.pumpAndSettle();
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
        home: const DriversShell(),
      ),
    );
    await tester.pumpAndSettle();
    await _precacheIcon(tester, driversConfig.branding.logoAsset);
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

    // Back on the tasks tab, then the detail screen and the shared proof form.
    await tester.tap(find.byKey(const Key('home_tab_1')));
    await tester.pumpAndSettle();
    final details = find
        .byWidgetPredicate((w) =>
            w.key is ValueKey<String> &&
            (w.key! as ValueKey<String>).value.startsWith('task_details_'))
        .first;
    await tester.tap(details);
    await tester.pumpAndSettle();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('drv_task_detail.png'),
    );
    await tester.tap(find.byKey(const Key('task_detail_proof')));
    await tester.pumpAndSettle();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('drv_proof_dialog.png'),
    );

  });

  testWidgets('driver sign-in shows the role chip', (tester) async {
    await _loadFonts();
    SharedPreferences.setMockInitialValues({});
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
    await _precacheIcon(tester, driversConfig.branding.logoAsset);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('drv_sign_in.png'),
    );
  });

  testWidgets('task card flips to the delivered strip', (tester) async {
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
    await _precacheIcon(tester, driversConfig.branding.logoAsset);
    await tester.tap(find.byKey(const Key('home_tab_1')));
    await tester.pumpAndSettle();
    final cardProof = find
        .byWidgetPredicate((w) =>
            w.key is ValueKey<String> &&
            (w.key! as ValueKey<String>).value.startsWith('task_proof_'))
        .first;
    await tester.tap(cardProof);
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('proof_recipient')),
      'أحمد طه',
    );
    await tester.tap(find.byKey(const Key('proof_send')));
    await tester.pumpAndSettle();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('drv_tasks_delivered.png'),
    );
  });
}
