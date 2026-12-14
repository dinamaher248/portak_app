import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_shell.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<void> _tap(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

AppLocalizations _l10n(WidgetTester tester) =>
    AppLocalizations.of(tester.element(find.byType(Scaffold).first));

Future<void> _pumpSignedIn(WidgetTester tester) async {
  SharedPreferences.setMockInitialValues({
    'auth_session_portak':
        '{"userId":"demo-customer","displayName":"Demo customer",'
            '"kind":"phone","identifier":"+249900000001",'
            '"app":"portak","expiresAt":null}',
  });
  tester.view.physicalSize = const Size(800, 1600);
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

/// The balance as the screen shows it: the amount and its currency are two
/// texts in the reference layout, so read them together.
String _balanceText(WidgetTester tester) {
  final amount =
      tester.widget<Text>(find.byKey(const Key('wallet_balance'))).data!;
  final currency =
      tester.widget<Text>(find.byKey(const Key('wallet_currency'))).data!;
  return '$amount $currency';
}

void main() {
  testWidgets('the list shows the three sample shipments', (tester) async {
    await _pumpSignedIn(tester);
    await _tap(tester, 'nav_tracking');
    for (final id in ['ship-1001', 'ship-1002', 'ship-1003']) {
      expect(find.byKey(Key('track_item_$id')), findsOneWidget);
    }
  });

  testWidgets('a shipment shows its stages and quote total', (tester) async {
    await _pumpSignedIn(tester);
    await _tap(tester, 'nav_tracking');
    await _tap(tester, 'track_item_ship-1001');
    expect(find.byKey(const Key('event_inTransit')), findsOneWidget);
    expect(find.byKey(const Key('event_delivered')), findsNothing);
    expect(find.text('320.00 USD'), findsOneWidget);
  });

  testWidgets('cancelling the approval takes nothing', (tester) async {
    await _pumpSignedIn(tester);
    await _tap(tester, 'nav_tracking');
    await _tap(tester, 'track_item_ship-1001');
    await _tap(tester, 'pay_from_wallet');
    expect(find.byKey(const Key('pay_dialog')), findsOneWidget);
    expect(find.byKey(const Key('pay_balance_after')), findsOneWidget);
    await _tap(tester, 'pay_cancel');
    expect(find.byKey(const Key('pay_dialog')), findsNothing);
    expect(find.byKey(const Key('pay_from_wallet')), findsOneWidget);
    expect(find.byKey(const Key('pay_paid')), findsNothing);
  });

  testWidgets('approving pays once and the wallet shows the deduction',
      (tester) async {
    await _pumpSignedIn(tester);
    await _tap(tester, 'nav_tracking');
    await _tap(tester, 'track_item_ship-1001');
    await _tap(tester, 'pay_from_wallet');
    expect(
      tester.getSize(find.byKey(const Key('pay_approve'))).height,
      greaterThanOrEqualTo(44),
    );
    await _tap(tester, 'pay_approve');
    expect(find.byKey(const Key('pay_paid')), findsOneWidget);
    expect(find.byKey(const Key('pay_from_wallet')), findsNothing);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    await _tap(tester, 'nav_wallet');
    expect(_balanceText(tester), '180.00 USD');
    expect(find.byKey(const Key('wallet_txn_txn-1')), findsOneWidget);
  });

  testWidgets('accept a quote, then too little balance deducts nothing',
      (tester) async {
    await _pumpSignedIn(tester);
    await _tap(tester, 'nav_tracking');
    await _tap(tester, 'track_item_ship-1002');
    expect(find.byKey(const Key('pay_from_wallet')), findsNothing);
    await _tap(tester, 'quote_accept');
    expect(find.text(_l10n(tester).quoteAccepted), findsOneWidget);
    await _tap(tester, 'pay_from_wallet');
    await _tap(tester, 'pay_approve');
    expect(find.text(_l10n(tester).payErrInsufficient), findsOneWidget);
    expect(find.byKey(const Key('pay_paid')), findsNothing);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    await _tap(tester, 'nav_wallet');
    expect(_balanceText(tester), '500.00 USD');
    expect(find.byKey(const Key('wallet_empty')), findsOneWidget);
  });

  testWidgets('a declined quote cannot be paid', (tester) async {
    await _pumpSignedIn(tester);
    await _tap(tester, 'nav_tracking');
    await _tap(tester, 'track_item_ship-1002');
    await _tap(tester, 'quote_decline');
    expect(find.text(_l10n(tester).quoteDeclined), findsOneWidget);
    expect(find.byKey(const Key('pay_from_wallet')), findsNothing);
  });

  testWidgets('a paid shipment shows paid and no pay button', (tester) async {
    await _pumpSignedIn(tester);
    await _tap(tester, 'nav_tracking');
    await _tap(tester, 'track_item_ship-1003');
    expect(find.byKey(const Key('pay_paid')), findsOneWidget);
    expect(find.byKey(const Key('pay_from_wallet')), findsNothing);
  });
}
