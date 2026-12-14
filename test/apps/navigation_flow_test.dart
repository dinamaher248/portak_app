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
import 'package:portak_app/portals/access/data/mock_portal_access_repository.dart';
import 'package:portak_app/portals/shell/portal_config.dart';
import 'package:portak_app/portals/shell/portal_routes.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Addresses, tabs, back and "refresh" (a fresh start at an address) of every
/// build.
Future<void> _pump(
  WidgetTester tester, {
  required AppConfig config,
  required List<RouteBase> routes,
  String? location,
  String? userId,
  String? identifier,
}) async {
  SharedPreferences.setMockInitialValues({
    if (userId != null)
      'auth_session_${config.kind.name}':
          '{"userId":"$userId","displayName":"Demo","kind":"phone",'
              '"identifier":"$identifier","app":"${config.kind.name}",'
              '"expiresAt":null}',
  });
  tester.view.physicalSize = const Size(1000, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final preferences = await SharedPreferences.getInstance();
  await tester.pumpWidget(
    AppRoot(
      config: config,
      preferences: preferences,
      splashDuration: Duration.zero,
      routes: routes,
      initialLocation: location,
    ),
  );
  await tester.pump(const Duration(seconds: 2));
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pump(const Duration(seconds: 2));
  await tester.pumpAndSettle();
}

Future<void> _portak(WidgetTester tester, {String? location, bool signedIn = true}) =>
    _pump(
      tester,
      config: portakConfig,
      routes: portakRoutes(),
      location: location,
      userId: signedIn ? 'demo-customer' : null,
      identifier: '+249900000001',
    );

Future<void> _drivers(WidgetTester tester, {String? location}) => _pump(
      tester,
      config: driversConfig,
      routes: driversRoutes(),
      location: location,
      userId: 'demo-driver',
      identifier: '+249900000002',
    );

Future<void> _broker(WidgetTester tester, {String? location}) => _pump(
      tester,
      config: brokerConfig,
      routes: brokerRoutes(),
      location: location,
      userId: 'demo-broker',
      identifier: '+249900000003',
    );

Future<void> _portal(
  WidgetTester tester,
  String userId, {
  String? location,
}) =>
    _pump(
      tester,
      config: portalConfig,
      routes: portalRoutes(
        accessRepository:
            MockPortalAccessRepository(demo: true, latency: Duration.zero),
      ),
      location: location,
      userId: userId,
      identifier: '+249900000005',
    );

void main() {
  group('Portak', () {
    testWidgets('tabs switch between home, tracking, wallet and account',
        (tester) async {
      await _portak(tester);
      expect(find.byKey(const Key('portak_home')), findsOneWidget);
      await _tap(tester, 'tab_tracking');
      expect(find.byKey(const Key('shipments_page')), findsOneWidget);
      await _tap(tester, 'tab_wallet');
      expect(find.byKey(const Key('wallet_balance')), findsOneWidget);
      await _tap(tester, 'tab_account');
      expect(find.byKey(const Key('account_page')), findsOneWidget);
      await _tap(tester, 'tab_home');
      expect(find.byKey(const Key('portak_home')), findsOneWidget);
    });

    testWidgets('an address opens its page (refresh keeps the page)',
        (tester) async {
      await _portak(tester, location: '/account/settings');
      expect(find.byKey(const Key('settings_page')), findsOneWidget);
    });

    testWidgets('a shipment address opens that shipment', (tester) async {
      await _portak(tester, location: '/tracking/ship-1001');
      expect(find.byKey(const Key('pay_from_wallet')), findsOneWidget);
    });

    testWidgets('back from a shipment returns to the list', (tester) async {
      await _portak(tester);
      await _tap(tester, 'tab_tracking');
      await _tap(tester, 'track_item_ship-1001');
      expect(find.byKey(const Key('shipments_page')), findsNothing);
      await tester.tap(find.byType(BackButton));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('track_item_ship-1001')), findsOneWidget);
    });

    testWidgets('an unknown address falls back to home', (tester) async {
      await _portak(tester, location: '/does-not-exist');
      expect(find.byKey(const Key('portak_home')), findsOneWidget);
    });

    testWidgets('signed out, an address asks for sign-in first',
        (tester) async {
      await _portak(tester, location: '/wallet', signedIn: false);
      expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
      expect(find.byKey(const Key('wallet_balance')), findsNothing);
    });
  });

  group('Portak Drivers', () {
    testWidgets('tabs switch between tasks, trips and account', (tester) async {
      await _drivers(tester);
      expect(find.byKey(const Key('drivers_home')), findsOneWidget);
      await _tap(tester, 'tab_trips');
      expect(find.byKey(const Key('trips_page')), findsOneWidget);
      await _tap(tester, 'tab_account');
      expect(find.byKey(const Key('simple_account_page')), findsOneWidget);
    });

    testWidgets('a trip address opens that trip', (tester) async {
      await _drivers(tester, location: '/trips/trip-2');
      expect(find.byKey(const Key('trip_detail')), findsOneWidget);
      expect(find.byKey(const Key('trip_next')), findsOneWidget);
    });

    testWidgets('back from a trip returns to the trips', (tester) async {
      await _drivers(tester);
      await _tap(tester, 'tab_trips');
      await _tap(tester, 'trip_trip-1');
      expect(find.byKey(const Key('trip_detail')), findsOneWidget);
      await tester.tap(find.byType(BackButton));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('trips_page')), findsOneWidget);
    });

    testWidgets('signing out from the account tab shows sign-in',
        (tester) async {
      await _drivers(tester, location: '/account');
      await _tap(tester, 'account_sign_out');
      expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
    });
  });

  group('Portak Broker', () {
    testWidgets('tabs switch between clearance and account', (tester) async {
      await _broker(tester);
      expect(find.byKey(const Key('broker_home')), findsOneWidget);
      await _tap(tester, 'tab_account');
      expect(find.byKey(const Key('simple_account_page')), findsOneWidget);
      await _tap(tester, 'tab_clearance');
      expect(find.byKey(const Key('broker_home')), findsOneWidget);
    });

    testWidgets('a request address opens that request', (tester) async {
      await _broker(tester, location: '/clearance/clr-1');
      expect(find.byKey(const Key('clearance_detail')), findsOneWidget);
    });

    testWidgets('back from a request returns to the list', (tester) async {
      await _broker(tester);
      await tester.tap(find.byKey(const Key('case_clr-1')));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('clearance_detail')), findsOneWidget);
      await tester.tap(find.byType(BackButton));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('broker_home')), findsOneWidget);
    });
  });

  group('Portals', () {
    testWidgets('admin opens the admin portal, then access and back',
        (tester) async {
      await _portal(tester, 'demo-admin');
      await _tap(tester, 'portal_tile_admin');
      expect(find.byKey(const Key('admin_access_entry')), findsOneWidget);
      await _tap(tester, 'admin_access_entry');
      expect(find.byKey(const Key('access_admin_page')), findsOneWidget);
      await tester.tap(find.byType(BackButton));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('admin_access_entry')), findsOneWidget);
    });

    testWidgets('a portal address opens it only with a grant',
        (tester) async {
      await _portal(tester, 'demo-admin', location: '/portal/admin');
      expect(find.byKey(const Key('admin_access_entry')), findsOneWidget);
    });

    testWidgets('a portal address without a grant is refused',
        (tester) async {
      await _portal(tester, 'demo-china', location: '/portal/admin');
      expect(find.byKey(const Key('portal_not_allowed')), findsOneWidget);
      expect(find.byKey(const Key('admin_access_entry')), findsNothing);
    });

    testWidgets('an unknown portal name is refused', (tester) async {
      await _portal(tester, 'demo-admin', location: '/portal/nothing');
      expect(find.byKey(const Key('portal_not_allowed')), findsOneWidget);
    });

    testWidgets('a withdrawn grant is refused', (tester) async {
      await _portal(tester, 'demo-withdrawn', location: '/portal/chinaPartner');
      expect(find.byKey(const Key('portal_not_allowed')), findsOneWidget);
    });
  });
}
