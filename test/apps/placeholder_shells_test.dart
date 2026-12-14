import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:portak_app/apps/broker/broker_config.dart';
import 'package:portak_app/apps/broker/broker_routes.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/drivers/drivers_routes.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_routes.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/portals/shell/portal_config.dart';
import 'package:portak_app/portals/shell/portal_routes.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<void> _pump(
  WidgetTester tester,
  AppConfig config,
  List<RouteBase> Function() routes,
) async {
  SharedPreferences.setMockInitialValues({});
  final preferences = await SharedPreferences.getInstance();
  await tester.pumpWidget(
    AppRoot(
      config: config,
      routes: routes(),
      preferences: preferences,
      splashDuration: Duration.zero,
    ),
  );
  await tester.pumpAndSettle();
}

/// Every build opens on its own sign-in screen.
void main() {
  final builds = <String, (AppConfig, List<RouteBase> Function())>{
    'portak': (portakConfig, portakRoutes),
    'drivers': (driversConfig, driversRoutes),
    'broker': (brokerConfig, brokerRoutes),
    'portal': (portalConfig, portalRoutes),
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
      // The drivers build greets its driver instead of saying "Sign in".
      expect(
        find.text(config.kind == AppKind.drivers
            ? arabic.signInWelcome
            : arabic.signInTitle),
        findsOneWidget,
      );

      final toggle = find.byKey(const Key('auth_language_toggle'));
      expect(tester.getSize(toggle).height, greaterThanOrEqualTo(44));
      await tester.tap(toggle);
      await tester.pumpAndSettle();

      final english = AppLocalizations.of(
        tester.element(find.byKey(const Key('sign_in_page'))),
      );
      expect(english.localeName, 'en');
      expect(find.text(config.displayName(english)), findsOneWidget);
      expect(
        find.text(config.kind == AppKind.drivers
            ? english.signInWelcome
            : english.signInTitle),
        findsOneWidget,
      );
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
