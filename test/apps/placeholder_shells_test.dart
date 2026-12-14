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

/// Every build opens on its own sign-in screen.
void main() {
  final builds = <String, (AppConfig, Widget)>{
    'portak': (portakConfig, const PortakShell(startWithOnboarding: false)),
    'drivers': (driversConfig, const DriversShell(startWithOnboarding: false)),
    'broker': (brokerConfig, const BrokerShell(startWithOnboarding: false)),
    'portal': (portalConfig, const PortalShell()),
  };

  for (final entry in builds.entries) {
    testWidgets('${entry.key} opens on sign-in, in Arabic then English',
        (tester) async {
      final (config, shell) = entry.value;
      await _pump(tester, config, shell);

      expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
      final arabic = AppLocalizations.of(
        tester.element(find.byKey(const Key('sign_in_page'))),
      );
      expect(arabic.localeName, 'ar');
      expect(find.text(config.displayName(arabic)), findsOneWidget);
      // The drivers build headlines with the reference's welcome line and
      // names its role; the others keep the plain sign-in title.
      if (config.kind == AppKind.drivers) {
        expect(find.text(arabic.signInWelcome), findsOneWidget);
        expect(find.byKey(const Key('auth_role_chip')), findsOneWidget);
      } else {
        expect(find.text(arabic.signInTitle), findsOneWidget);
      }

      final toggle = find.byKey(const Key('auth_language_toggle'));
      expect(tester.getSize(toggle).height, greaterThanOrEqualTo(44));
      await tester.tap(toggle);
      await tester.pumpAndSettle();

      final english = AppLocalizations.of(
        tester.element(find.byKey(const Key('sign_in_page'))),
      );
      expect(english.localeName, 'en');
      expect(find.text(config.displayName(english)), findsOneWidget);
      if (config.kind == AppKind.drivers) {
        expect(find.text(english.signInWelcome), findsOneWidget);
      } else {
        expect(find.text(english.signInTitle), findsOneWidget);
      }
    });

    testWidgets('${entry.key} sign-in shows its own logo', (tester) async {
      final (config, shell) = entry.value;
      await _pump(tester, config, shell);

      final image = tester.widget<Image>(find.byKey(const Key('auth_logo')));
      expect(image.image, isA<AssetImage>());
      expect(
        (image.image as AssetImage).assetName,
        config.branding.logoAsset,
      );
    });

    testWidgets('${entry.key} outside demo mode cannot sign in',
        (tester) async {
      final (config, shell) = entry.value;
      await _pump(tester, config, shell);

      await tester.enterText(find.byKey(const Key('sign_in_identifier')), '900000001');
      await tester.tap(find.byKey(const Key('sign_in_submit')));
      await tester.pumpAndSettle();

      final l10n = AppLocalizations.of(
        tester.element(find.byKey(const Key('sign_in_page'))),
      );
      expect(find.text(l10n.authErrUnavailable), findsOneWidget);
      expect(find.byKey(const Key('demo_panel')), findsNothing);
    });
  }
}
