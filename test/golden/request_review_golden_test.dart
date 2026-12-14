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

Future<void> _tap(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  final rect = tester.getRect(finder);
  final view = tester.view.physicalSize / tester.view.devicePixelRatio;
  if (rect.top < 0 || rect.bottom > view.height) {
    await tester.ensureVisible(finder);
    await tester.pumpAndSettle();
  }
  await tester.tap(finder);
  await tester.pump(const Duration(seconds: 1));
  await tester.pumpAndSettle();
}

Future<void> _enter(WidgetTester tester, String key, String text) async {
  await tester.enterText(find.byKey(Key(key)), text);
  await tester.pump();
}

/// Walks the six steps to the review screen with a filled request.
Future<void> _toReview(WidgetTester tester) async {
  await _tap(tester, 'ship_new');
  await _tap(tester, 'ship_direction_inbound');
  await _tap(tester, 'ship_next');
  await _tap(tester, 'ship_path_path3');
  await _tap(tester, 'ship_next');
  await _tap(tester, 'ship_service_customsClearance');
  await _tap(tester, 'ship_service_inlandTransport');
  await _tap(tester, 'ship_next');
  await _enter(tester, 'ship_origin', 'Shanghai');
  await _enter(tester, 'ship_destination', 'Port Sudan');
  await _enter(tester, 'ship_goods', 'Spare parts');
  // Scroll the cargo tiles clear of the fixed footer before tapping them.
  await tester.drag(find.byType(ListView).first, const Offset(0, -260));
  await tester.pumpAndSettle();
  await _tap(tester, 'ship_cargo_general');
  await _tap(tester, 'ship_next');
  await _enter(tester, 'ship_factory', 'Factory A');
  await _enter(tester, 'ship_invoice', 'INV-1');
  await _tap(tester, 'ship_next');
  await _tap(tester, 'ship_add_document');
  await _tap(tester, 'ship_next');
}

void main() {
  for (final lang in ['ar', 'en']) {
    testWidgets('request review golden $lang', (tester) async {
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
      await _toReview(tester);
      expect(find.byKey(const Key('ship_review')), findsOneWidget);
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('request_review_$lang.png'),
      );
    });
  }
}
