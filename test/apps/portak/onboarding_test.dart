import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/onboarding/onboarding_store.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_shell.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<SharedPreferences> _pump(
  WidgetTester tester, {
  Map<String, Object> values = const {},
}) async {
  SharedPreferences.setMockInitialValues(values);
  final preferences = await SharedPreferences.getInstance();
  await tester.pumpWidget(
    AppRoot(
      config: portakConfig,
      preferences: preferences,
      splashDuration: Duration.zero,
      home: const PortakShell(),
    ),
  );
  await tester.pumpAndSettle();
  return preferences;
}

void main() {
  testWidgets('the customer onboarding opens in front of sign-in', (
    tester,
  ) async {
    await _pump(tester);

    expect(find.byKey(const Key('onboarding_page')), findsOneWidget);
    expect(find.byKey(const Key('sign_in_page')), findsNothing);
    expect(find.text('كل عملياتك في مكان واحد'), findsOneWidget);
  });

  testWidgets('skipping the onboarding goes to sign-in and is remembered', (
    tester,
  ) async {
    final preferences = await _pump(tester);

    await tester.tap(find.byKey(const Key('onboarding_skip')));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('onboarding_page')), findsNothing);
    expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
    expect(preferences.getBool(OnboardingStore.key), isTrue);
  });

  testWidgets('the onboarding does not open a second time', (tester) async {
    await _pump(tester, values: {OnboardingStore.key: true});

    expect(find.byKey(const Key('onboarding_page')), findsNothing);
    expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
  });

  testWidgets('the third slide starts the app', (tester) async {
    await _pump(tester);

    await tester.tap(find.byKey(const Key('onboarding_next')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('onboarding_next')));
    await tester.pumpAndSettle();

    expect(find.text('شبكة موثوقة حولك'), findsOneWidget);
    await tester.tap(find.byKey(const Key('onboarding_next')));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
  });
}
