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
  final icons = FontLoader('MaterialIcons');
  icons.addFont(Future.value(ByteData.view(
      File('/tmp/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf')
          .readAsBytesSync()
          .buffer)));
  await icons.load();
  final mono = FontLoader('DM Mono');
  for (final f in ['Regular', 'Medium']) {
    final bytes = File('assets/fonts/DMMono-$f.ttf').readAsBytesSync();
    mono.addFont(Future.value(ByteData.view(bytes.buffer)));
  }
  await mono.load();
}

void main() {
  for (final lang in ['ar', 'en']) {
    for (final entry in {
      'shipments': const Key('home_tab_1'),
      'tracking': const Key('home_tab_2'),
      'wallet': const Key('nav_wallet'),
      'account': const Key('nav_account'),
    }.entries) {
      testWidgets('shell tab ${entry.key} $lang', (tester) async {
        await _loadFonts();
        SharedPreferences.setMockInitialValues({
          'app_locale': lang,
          'auth_session_portak':
              '{"userId":"demo-customer","displayName":"محمد أحمد السيد",'
                  '"kind":"phone","identifier":"+249900000001",'
                  '"app":"portak","expiresAt":null}',
        });
        tester.view.physicalSize = const Size(390, 844);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        final preferences = await SharedPreferences.getInstance();
        await tester.pumpWidget(
          AppRoot(
            config: portakConfig,
            preferences: preferences,
            splashDuration: Duration.zero,
            home: const PortakShell(startWithOnboarding: false),
          ),
        );
        await tester.pumpAndSettle();
        await tester.tap(find.byKey(entry.value));
        await tester.pumpAndSettle();
        await tester.runAsync(() async {
          await precacheImage(
            const AssetImage('assets/images/portak_logo.png'),
            tester.element(find.byType(MaterialApp)),
          );
        });
        await tester.pumpAndSettle();
        await expectLater(
          find.byType(MaterialApp),
          matchesGoldenFile('tab_${entry.key}_$lang.png'),
        );
      });
    }
  }
}
