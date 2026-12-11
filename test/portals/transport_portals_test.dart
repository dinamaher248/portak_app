import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/portals/access/data/mock_portal_access_repository.dart';
import 'package:portak_app/portals/shell/portal_config.dart';
import 'package:portak_app/portals/shell/portal_routes.dart';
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

/// Starts from a saved session, so the demo sign-in switch is not needed. The
/// grants come from the access mock in demo mode.
Future<void> _pumpAs(WidgetTester tester, String userId, String name) async {
  SharedPreferences.setMockInitialValues({
    'auth_session_portal':
        '{"userId":"$userId","displayName":"$name","kind":"phone",'
            '"identifier":"+249900000005","app":"portal","expiresAt":null}',
  });
  tester.view.physicalSize = const Size(1000, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final preferences = await SharedPreferences.getInstance();
  await tester.pumpWidget(
    AppRoot(
      config: portalConfig,
      preferences: preferences,
      splashDuration: Duration.zero,
      routes: portalRoutes(accessRepository: MockPortalAccessRepository(
          demo: true,
          latency: Duration.zero,
        )),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  group('transport company', () {
    Future<void> openCompany(WidgetTester tester) async {
      await _pumpAs(tester, 'demo-transport', 'Demo transport company');
      await _tap(tester, 'portal_tile_transportCompany');
    }

    testWidgets('accepting an offer moves it to the assignment tab',
        (tester) async {
      await openCompany(tester);
      expect(find.byKey(const Key('task_task-2')), findsOneWidget);
      // There is no counter-price button for a company.
      expect(find.text(_l10n(tester).drvCounter), findsNothing);
      await _tap(tester, 'co_accept_task-2');
      expect(find.byKey(const Key('task_task-2')), findsNothing);
      await _tap(tester, 'company_tab_assign');
      expect(find.byKey(const Key('task_task-2')), findsOneWidget);
      expect(find.byKey(const Key('co_time_left_task-2')), findsOneWidget);
    });

    testWidgets('rejecting an offer removes it from the company',
        (tester) async {
      await openCompany(tester);
      await _tap(tester, 'co_reject_task-2');
      expect(find.byKey(const Key('task_task-2')), findsNothing);
    });

    testWidgets('assigning a driver moves the task to the active tab',
        (tester) async {
      await openCompany(tester);
      await _tap(tester, 'company_tab_assign');
      expect(find.byKey(const Key('co_time_left_task-4')), findsOneWidget);
      await _tap(tester, 'co_assign_task-4');
      expect(find.byKey(const Key('driver_dialog')), findsOneWidget);
      // Only this company's own drivers are listed.
      expect(find.byKey(const Key('driver_demo-driver')), findsNothing);
      // Fails here, not later, if the dialog opened with no options.
      expect(find.byType(SimpleDialogOption), findsWidgets);
      await _tap(tester, 'driver_demo-company-driver');
      expect(find.byKey(const Key('task_task-4')), findsNothing);
      await _tap(tester, 'company_tab_active');
      expect(find.text(_l10n(tester).trStatusDriverAssigned), findsWidgets);
      expect(find.byKey(const Key('task_task-4')), findsOneWidget);
    });
  });

  group('office (admin)', () {
    Future<void> openOffice(WidgetTester tester) async {
      await _pumpAs(tester, 'demo-admin', 'Demo administrator');
      await _tap(tester, 'portal_tile_admin');
      await _tap(tester, 'admin_transport_entry');
    }

    testWidgets('a queued task is offered to a chosen company', (tester) async {
      await openOffice(tester);
      expect(find.byKey(const Key('task_task-1')), findsOneWidget);
      await _tap(tester, 'offer_task-1');
      expect(find.byKey(const Key('party_demo-company-driver')), findsNothing);
      expect(find.byType(SimpleDialogOption), findsWidgets);
      await _tap(tester, 'party_demo-transport');
      expect(find.byKey(const Key('task_task-1')), findsNothing);
      await _tap(tester, 'office_tab_all');
      expect(find.text(_l10n(tester).trStatusOffered), findsWidgets);
    });

    testWidgets('a counter price can be accepted', (tester) async {
      await openOffice(tester);
      await _tap(tester, 'office_tab_counters');
      expect(find.byKey(const Key('task_counter_task-6')), findsOneWidget);
      await _tap(tester, 'counter_accept_task-6');
      expect(find.byKey(const Key('task_task-6')), findsNothing);
    });

    testWidgets('a counter price can be modified with a valid price',
        (tester) async {
      await openOffice(tester);
      await _tap(tester, 'office_tab_counters');
      await _tap(tester, 'counter_modify_task-6');
      await tester.enterText(find.byKey(const Key('price_input')), '0');
      await _tap(tester, 'price_send');
      expect(find.text(_l10n(tester).drvErrInvalidPrice), findsOneWidget);
      await tester.enterText(find.byKey(const Key('price_input')), '1100');
      await _tap(tester, 'price_send');
      expect(find.byKey(const Key('task_task-6')), findsNothing);
    });

    testWidgets('a counter price can be declined', (tester) async {
      await openOffice(tester);
      await _tap(tester, 'office_tab_counters');
      await _tap(tester, 'counter_decline_task-6');
      expect(find.byKey(const Key('task_task-6')), findsNothing);
      await _tap(tester, 'office_tab_queue');
      expect(find.byKey(const Key('task_task-6')), findsOneWidget);
    });

    testWidgets('the deadline is saved only when valid', (tester) async {
      await openOffice(tester);
      await _tap(tester, 'office_tab_settings');
      final input = find.byKey(const Key('deadline_input'));
      expect(tester.widget<TextField>(input).controller!.text, '30');
      await tester.enterText(input, '0');
      await _tap(tester, 'deadline_save');
      expect(find.text(_l10n(tester).offDeadlineInvalid), findsOneWidget);
      await tester.enterText(input, '45');
      await _tap(tester, 'deadline_save');
      expect(find.byKey(const Key('deadline_saved')), findsOneWidget);
    });
  });
}
