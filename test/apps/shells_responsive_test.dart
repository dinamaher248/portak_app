import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/broker/broker_config.dart';
import 'package:portak_app/apps/broker/broker_shell.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/drivers/drivers_shell.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_shell.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/portals/shell/portal_config.dart';
import 'package:portak_app/portals/shell/portal_shell.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  final builds = <String, (AppConfig, Widget)>{
    'portak': (portakConfig, const PortakShell()),
    'drivers': (driversConfig, const DriversShell()),
    'broker': (brokerConfig, const BrokerShell()),
    'portal': (portalConfig, const PortalShell()),
  };
  const widths = {'phone': 360.0, 'tablet': 768.0, 'wide web': 1280.0};

  for (final build in builds.entries) {
    for (final width in widths.entries) {
      testWidgets('${build.key} at ${width.key} width has no overflow',
          (tester) async {
        tester.view.physicalSize = Size(width.value, 800);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);

        SharedPreferences.setMockInitialValues({});
        final preferences = await SharedPreferences.getInstance();
        final (config, shell) = build.value;
        await tester.pumpWidget(
          AppRoot(
            config: config,
            home: shell,
            preferences: preferences,
            splashDuration: Duration.zero,
          ),
        );
        await tester.pumpAndSettle();

        expect(tester.takeException(), isNull);
        expect(find.byKey(const Key('placeholder_logo')), findsOneWidget);
        final toggle = find.byKey(const Key('placeholder_language_toggle'));
        expect(tester.getSize(toggle).height, greaterThanOrEqualTo(44));
        expect(
          tester.getSize(find.byType(PlaceholderPage)).width,
          lessThanOrEqualTo(width.value),
        );
      });
    }
  }

  testWidgets('the language switch keeps the current page', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final preferences = await SharedPreferences.getInstance();
    await tester.pumpWidget(
      AppRoot(
        config: portakConfig,
        home: const PortakShell(),
        preferences: preferences,
        splashDuration: Duration.zero,
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('placeholder_language_toggle')));
    await tester.pumpAndSettle();
    expect(find.byType(PlaceholderPage), findsOneWidget);
  });
}
