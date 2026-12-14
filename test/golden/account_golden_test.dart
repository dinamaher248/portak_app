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

/// Asset decoding is real async work, so it only completes inside runAsync.
Future<void> _precacheLogo(WidgetTester tester) async {
  await tester.runAsync(() async {
    await precacheImage(
      const AssetImage('assets/images/portak_logo.png'),
      tester.element(find.byType(MaterialApp)),
    );
  });
  await tester.pumpAndSettle();
}

void main() {
  for (final lang in ['ar', 'en']) {
    testWidgets('account golden $lang', (tester) async {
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
      await tester.tap(find.byKey(const Key('nav_account')));
      await tester.pumpAndSettle();
      await _precacheLogo(tester);
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('account_$lang.png'),
      );
    });

    testWidgets('drawer marks the shipments section $lang', (tester) async {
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
      await tester.tap(find.byKey(const Key('home_tab_1')));
      await tester.pumpAndSettle();
      tester.state<ScaffoldState>(find.byType(Scaffold).first).openDrawer();
      await tester.pumpAndSettle();
      await _precacheLogo(tester);
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('drawer_shipments_$lang.png'),
      );
    });

    testWidgets('drawer golden $lang', (tester) async {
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
      await tester.tap(find.byKey(const Key('home_menu')));
      await tester.pumpAndSettle();
      await _precacheLogo(tester);
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('drawer_$lang.png'),
      );
    });
  }
}
