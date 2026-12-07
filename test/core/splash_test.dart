import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/broker/broker_config.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<SharedPreferences> _prefs() async {
  SharedPreferences.setMockInitialValues({});
  return SharedPreferences.getInstance();
}

void main() {
  testWidgets('splash shows the logo and name, then the app', (tester) async {
    final prefs = await _prefs();
    await tester.pumpWidget(
      AppRoot(
        config: portakConfig,
        home: const Text('home-marker', textDirection: TextDirection.ltr),
        preferences: prefs,
        splashDuration: const Duration(milliseconds: 500),
      ),
    );
    await tester.pump();

    expect(find.byKey(const Key('splash_page')), findsOneWidget);
    final logo = tester.widget<Image>(find.byKey(const Key('splash_logo')));
    expect(
      (logo.image as AssetImage).assetName,
      portakConfig.branding.logoAsset,
    );
    final l10n = AppLocalizations.of(tester.element(find.byType(SplashPage)));
    expect(find.text(portakConfig.displayName(l10n)), findsOneWidget);
    expect(find.text('home-marker'), findsNothing);

    await tester.pump(const Duration(milliseconds: 600));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('splash_page')), findsNothing);
    expect(find.text('home-marker'), findsOneWidget);
  });

  testWidgets('zero duration skips the splash', (tester) async {
    final prefs = await _prefs();
    await tester.pumpWidget(
      AppRoot(
        config: brokerConfig,
        home: const Text('home-marker', textDirection: TextDirection.ltr),
        preferences: prefs,
        splashDuration: Duration.zero,
      ),
    );
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('splash_page')), findsNothing);
    expect(find.text('home-marker'), findsOneWidget);
  });

  testWidgets('splash uses the logo background colour', (tester) async {
    final prefs = await _prefs();
    await tester.pumpWidget(
      AppRoot(
        config: brokerConfig,
        home: const SizedBox(),
        preferences: prefs,
        splashDuration: const Duration(seconds: 1),
      ),
    );
    await tester.pump();
    final scaffold = tester.widget<Scaffold>(find.byKey(const Key('splash_page')));
    expect(scaffold.backgroundColor, brokerConfig.branding.splashBackground);
    await tester.pump(const Duration(seconds: 2));
  });
}
