import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/drivers/drivers_routes.dart';
import 'package:portak_app/apps/drivers/trip/domain/trip.dart';
import 'package:portak_app/apps/portak/account/data/mock_account_repository.dart';
import 'package:portak_app/apps/portak/account/domain/account.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_routes.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// The real API enters through the routes' parameters. These tests show a
/// replaced data source is the one the screens use.

class _FakeAccount extends MockAccountRepository {
  _FakeAccount() : super(latency: Duration.zero);

  @override
  Future<List<CustomerDocument>> documents() async => const [
        CustomerDocument(
          id: 'fake-doc',
          name: 'fake.pdf',
          kind: DocumentKind.other,
          shipmentRef: 'FAKE-1',
        ),
      ];
}

class _FakeTrips implements TripRepository {
  @override
  Future<List<Trip>> trips(String driverId) async => const [
        Trip(
          id: 'fake-1',
          reference: 'FAKE-TRIP',
          origin: 'A',
          destination: 'B',
          driverId: 'demo-driver',
          step: TripStep.toPickup,
        ),
      ];

  @override
  Future<void> advance(String tripId) async {}

  @override
  Future<void> deliver(String tripId, ProofOfDelivery proof) async {}
}

Future<void> _tap(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pump(const Duration(seconds: 2));
  await tester.pumpAndSettle();
}

Future<void> _pump(
  WidgetTester tester,
  AppConfig config,
  String userId,
  List<RouteBase> routes,
) async {
  SharedPreferences.setMockInitialValues({
    'auth_session_${config.kind.name}':
        '{"userId":"$userId","displayName":"Demo","kind":"phone",'
            '"identifier":"+249900000001","app":"${config.kind.name}",'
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
    ),
  );
  await tester.pump(const Duration(seconds: 2));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('Portak uses the account repository it is given',
      (tester) async {
    await _pump(
      tester,
      portakConfig,
      'demo-customer',
      portakRoutes(accountRepository: _FakeAccount()),
    );
    await _tap(tester, 'tab_account');
    // The account screen in this build lists its rows without a documents
    // entry; the documents page is its own address.
    GoRouter.of(tester.element(find.byType(Scaffold).first))
        .go('/account/documents');
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('doc_fake-doc')), findsOneWidget);
    expect(find.byKey(const Key('doc_doc-1')), findsNothing);
  });

  testWidgets('Drivers uses the trip repository it is given', (tester) async {
    await _pump(
      tester,
      driversConfig,
      'demo-driver',
      driversRoutes(tripRepository: _FakeTrips()),
    );
    await _tap(tester, 'tab_trips');
    expect(find.byKey(const Key('trip_fake-1')), findsOneWidget);
    expect(find.byKey(const Key('trip_trip-1')), findsNothing);
  });
}
