import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_shell.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// The narrowest width the app claims to support. Every screen is rendered at
/// it in both locales and must lay out without a RenderFlex overflow.
const Size _narrow = Size(320, 640);

Future<void> _pump(WidgetTester tester, String lang) async {
  SharedPreferences.setMockInitialValues({
    'app_locale': lang,
    'auth_session_portak':
        '{"userId":"demo-customer","displayName":"محمد أحمد السيد",'
            '"kind":"phone","identifier":"+249900000001",'
            '"app":"portak","expiresAt":null}',
  });
  tester.view.physicalSize = _narrow;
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
}

Future<void> _tap(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pump(const Duration(seconds: 1));
  await tester.pumpAndSettle();
}

void main() {
  for (final lang in ['ar', 'en']) {
    testWidgets('home lays out at the narrowest width ($lang)', (tester) async {
      await _pump(tester, lang);
      expect(tester.takeException(), isNull);
    });

    testWidgets('shipments list lays out at the narrowest width ($lang)',
        (tester) async {
      await _pump(tester, lang);
      await _tap(tester, 'home_tab_1');
      expect(tester.takeException(), isNull);
    });

    testWidgets('tracking detail lays out at the narrowest width ($lang)',
        (tester) async {
      await _pump(tester, lang);
      await _tap(tester, 'home_tab_2');
      expect(tester.takeException(), isNull);
    });

    testWidgets('wallet lays out at the narrowest width ($lang)',
        (tester) async {
      await _pump(tester, lang);
      await _tap(tester, 'home_tab_3');
      expect(tester.takeException(), isNull);
    });

    testWidgets('account lays out at the narrowest width ($lang)',
        (tester) async {
      await _pump(tester, lang);
      await _tap(tester, 'nav_account');
      expect(tester.takeException(), isNull);
    });

    testWidgets('drawer lays out at the narrowest width ($lang)',
        (tester) async {
      await _pump(tester, lang);
      await _tap(tester, 'home_menu');
      expect(tester.takeException(), isNull);
    });

    testWidgets('request form lays out at the narrowest width ($lang)',
        (tester) async {
      await _pump(tester, lang);
      await _tap(tester, 'ship_new');
      expect(tester.takeException(), isNull);
    });
  }
}
