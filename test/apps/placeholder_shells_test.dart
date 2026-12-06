import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/broker/broker_config.dart';
import 'package:portak_app/apps/broker/broker_shell.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/drivers/drivers_shell.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_shell.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/portals/shell/portal_config.dart';
import 'package:portak_app/portals/shell/portal_shell.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<void> _pump(
  WidgetTester tester,
  AppConfig config,
  Widget shell,
) async {
  SharedPreferences.setMockInitialValues({});
  final preferences = await SharedPreferences.getInstance();
  await tester.pumpWidget(
    AppRoot(
      config: config,
      home: shell,
      preferences: preferences,
      splashDuration: Duration.zero,
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  final builds = <String, (AppConfig, Widget)>{
    'portak': (portakConfig, const PortakShell()),
    'drivers': (driversConfig, const DriversShell()),
    'broker': (brokerConfig, const BrokerShell()),
    'portal': (portalConfig, const PortalShell()),
  };

  for (final entry in builds.entries) {
    testWidgets('${entry.key} shell shows its name in Arabic then English',
        (tester) async {
      final (config, shell) = entry.value;
      await _pump(tester, config, shell);

      final arabic = AppLocalizations.of(
        tester.element(find.byType(PlaceholderPage)),
      );
      expect(find.text(config.displayName(arabic)), findsOneWidget);
      expect(find.text(arabic.placeholderTitle), findsOneWidget);
      expect(find.byKey(const Key('placeholder_code')), findsOneWidget);

      final toggle = find.byKey(const Key('placeholder_language_toggle'));
      expect(tester.getSize(toggle).height, greaterThanOrEqualTo(44));
      await tester.tap(toggle);
      await tester.pumpAndSettle();

      final english = AppLocalizations.of(
        tester.element(find.byType(PlaceholderPage)),
      );
      expect(english.localeName, 'en');
      expect(find.text(config.displayName(english)), findsOneWidget);
    });
  }

  for (final entry in builds.entries) {
    testWidgets('${entry.key} shell shows its own logo', (tester) async {
      final (config, shell) = entry.value;
      await _pump(tester, config, shell);

      final image = tester.widget<Image>(find.byKey(const Key('placeholder_logo')));
      expect(image.image, isA<AssetImage>());
      expect(
        (image.image as AssetImage).assetName,
        config.branding.logoAsset,
      );
    });
  }
}
