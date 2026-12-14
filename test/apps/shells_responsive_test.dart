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
    'portak': (portakConfig, const PortakShell(startWithOnboarding: false)),
    'drivers': (driversConfig, const DriversShell(startWithOnboarding: false)),
    'broker': (brokerConfig, const BrokerShell(startWithOnboarding: false)),
    'portal': (portalConfig, const PortalShell()),
  };
  const widths = {'phone': 360.0, 'tablet': 768.0, 'wide web': 1280.0};

  for (final build in builds.entries) {
    for (final width in widths.entries) {
      testWidgets('${build.key} sign-in at ${width.key} width has no overflow',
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
        expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
        for (final key in [
          'auth_language_toggle',
          'sign_in_submit',
          'sign_in_kind',
        ]) {
          final size = tester.getSize(find.byKey(Key(key)));
          expect(size.height, greaterThanOrEqualTo(44), reason: key);
        }
        expect(
          tester.getSize(find.byKey(const Key('sign_in_identifier'))).height,
          greaterThanOrEqualTo(44),
        );
      });
    }
  }
}
