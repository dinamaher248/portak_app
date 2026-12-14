import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/broker/broker_config.dart';
import 'package:portak_app/apps/broker/broker_shell.dart';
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
  testWidgets('broker onboarding and tabs', (tester) async {
    await _loadFonts();
    SharedPreferences.setMockInitialValues({
      'auth_session_broker':
          '{"userId":"demo-broker","displayName":"سارة أحمد عمر",'
              '"kind":"phone","identifier":"+249900000003",'
              '"app":"broker","expiresAt":null}',
    });
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final preferences = await SharedPreferences.getInstance();
    await tester.pumpWidget(
      AppRoot(
        config: brokerConfig,
        preferences: preferences,
        splashDuration: Duration.zero,
        home: const BrokerShell(),
      ),
    );
    await tester.pumpAndSettle();
    await _precacheIcon(tester, brokerConfig.branding.logoAsset);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('brk_onboarding.png'),
    );
    await tester.tap(find.byKey(const Key('onboarding_skip')));
    await tester.pumpAndSettle();
    for (final (key, file) in <(String, String)>[
      ('brk_tab_0', 'brk_home.png'),
      ('brk_tab_1', 'brk_tasks.png'),
      ('brk_tab_2', 'brk_documents.png'),
      ('nav_account', 'brk_account.png'),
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
