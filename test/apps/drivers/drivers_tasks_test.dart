import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/drivers/drivers_shell.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<void> _tap(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  // The mock answers after a short delay, and pumpAndSettle stops when no
  // frame is scheduled, so move the clock past the delays explicitly.
  await tester.pump(const Duration(seconds: 2));
  await tester.pumpAndSettle();
}

AppLocalizations _l10n(WidgetTester tester) =>
    AppLocalizations.of(tester.element(find.byType(Scaffold).first));

Future<void> _pumpAs(WidgetTester tester, String userId, String name) async {
  SharedPreferences.setMockInitialValues({
    'auth_session_drivers':
        '{"userId":"$userId","displayName":"$name","kind":"phone",'
            '"identifier":"+249900000002","app":"drivers","expiresAt":null}',
  });
  tester.view.physicalSize = const Size(800, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final preferences = await SharedPreferences.getInstance();
  await tester.pumpWidget(
    AppRoot(
      config: driversConfig,
      preferences: preferences,
      splashDuration: Duration.zero,
      home: const DriversShell(startWithOnboarding: false),
    ),
  );
  await tester.pumpAndSettle();
  final tasksTab = find.byKey(const Key('home_tab_1'));
  if (tasksTab.evaluate().isNotEmpty) {
    await tester.tap(tasksTab);
    await tester.pumpAndSettle();
  }
}

void main() {
  testWidgets('an independent driver sees only their own task', (tester) async {
    await _pumpAs(tester, 'demo-driver', 'Demo driver');
    expect(find.byKey(const Key('task_task-3')), findsOneWidget);
    expect(find.byKey(const Key('task_task-1')), findsNothing);
    expect(find.byKey(const Key('task_task-2')), findsNothing);
    expect(find.byKey(const Key('task_task-5')), findsNothing);
  });

  testWidgets('accepting makes the task accepted and removes the buttons',
      (tester) async {
    await _pumpAs(tester, 'demo-driver', 'Demo driver');
    expect(
      tester.getSize(find.byKey(const Key('accept_task-3'))).height,
      greaterThanOrEqualTo(44),
    );
    await _tap(tester, 'accept_task-3');
    expect(find.text(_l10n(tester).trStatusAccepted), findsOneWidget);
    expect(find.byKey(const Key('accept_task-3')), findsNothing);
  });

  testWidgets('rejecting removes the task from the driver', (tester) async {
    await _pumpAs(tester, 'demo-driver', 'Demo driver');
    await _tap(tester, 'reject_task-3');
    expect(find.byKey(const Key('task_task-3')), findsNothing);
    expect(find.byKey(const Key('drivers_empty')), findsOneWidget);
  });

  testWidgets('a counter price needs a valid amount, then waits for the office',
      (tester) async {
    await _pumpAs(tester, 'demo-driver', 'Demo driver');
    await _tap(tester, 'counter_task-3');
    await tester.enterText(find.byKey(const Key('price_input')), 'abc');
    await _tap(tester, 'price_send');
    expect(find.text(_l10n(tester).drvErrInvalidPrice), findsOneWidget);
    await tester.enterText(find.byKey(const Key('price_input')), '700');
    await _tap(tester, 'price_send');
    expect(find.byKey(const Key('price_dialog')), findsNothing);
    expect(find.text(_l10n(tester).trStatusCounterPending), findsOneWidget);
    expect(find.byKey(const Key('task_counter_task-3')), findsOneWidget);
    expect(find.byKey(const Key('accept_task-3')), findsNothing);
  });

  testWidgets('cancelling the counter dialog changes nothing', (tester) async {
    await _pumpAs(tester, 'demo-driver', 'Demo driver');
    await _tap(tester, 'counter_task-3');
    await _tap(tester, 'price_cancel');
    expect(find.byKey(const Key('accept_task-3')), findsOneWidget);
  });

  testWidgets('a company driver answers the task the company assigned',
      (tester) async {
    await _pumpAs(tester, 'demo-company-driver', 'Demo company driver');
    expect(find.byKey(const Key('task_task-5')), findsOneWidget);
    expect(find.byKey(const Key('task_task-3')), findsNothing);
    await _tap(tester, 'accept_task-5');
    expect(find.text(_l10n(tester).trStatusAccepted), findsOneWidget);
  });

  testWidgets('sign out returns to sign-in', (tester) async {
    await _pumpAs(tester, 'demo-driver', 'Demo driver');
    await _tap(tester, 'nav_account');
    await _tap(tester, 'sign_out');
    expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
  });
}
