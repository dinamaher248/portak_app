import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/drivers/drivers_shell.dart';
import 'package:portak_app/apps/drivers/trip/data/mock_trip_repository.dart';
import 'package:portak_app/apps/drivers/trip/domain/trip.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<TripError?> _refused(Future<void> Function() action) async {
  try {
    await action();
  } on TripException catch (e) {
    return e.error;
  }
  return null;
}

Future<void> _tap(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pump(const Duration(seconds: 2));
  await tester.pumpAndSettle();
}

AppLocalizations _l10n(WidgetTester tester) =>
    AppLocalizations.of(tester.element(find.byType(Scaffold).first));

Future<void> _pumpAs(WidgetTester tester, String userId) async {
  SharedPreferences.setMockInitialValues({
    'auth_session_drivers':
        '{"userId":"$userId","displayName":"Demo","kind":"phone",'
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
}

void main() {
  group('trip repository', () {
    late MockTripRepository repo;
    setUp(() => repo = MockTripRepository(latency: Duration.zero));

    Future<Trip> trip(String id) async =>
        (await repo.trips(id.startsWith('trip-3') ? 'demo-company-driver' : 'demo-driver'))
            .firstWhere((t) => t.id == id);

    test('a driver sees only their own trips', () async {
      expect((await repo.trips('demo-driver')).map((t) => t.id), ['trip-1', 'trip-2']);
      expect((await repo.trips('demo-company-driver')).map((t) => t.id), ['trip-3']);
      expect(await repo.trips('someone-else'), isEmpty);
    });

    test('a trip moves one step at a time', () async {
      await repo.advance('trip-1');
      expect((await trip('trip-1')).step, TripStep.loaded);
      await repo.advance('trip-1');
      expect((await trip('trip-1')).step, TripStep.inTransit);
    });

    test('the step to delivered cannot skip the proof', () async {
      // trip-2 is at "arrived": its next step is delivered.
      expect(await _refused(() => repo.advance('trip-2')), TripError.notAllowed);
      expect(
        await _refused(() => repo.deliver('trip-2', const ProofOfDelivery(recipientName: '  '))),
        TripError.notAllowed,
      );
      await repo.deliver(
        'trip-2',
        const ProofOfDelivery(recipientName: 'Ali', photoName: 'p.jpg'),
      );
      final t = await trip('trip-2');
      expect(t.step, TripStep.delivered);
      expect(t.proof?.recipientName, 'Ali');
      expect(await _refused(() => repo.advance('trip-2')), TripError.notAllowed);
    });

    test('delivery before arriving is refused', () async {
      expect(
        await _refused(
          () => repo.deliver('trip-1', const ProofOfDelivery(recipientName: 'Ali')),
        ),
        TripError.notAllowed,
      );
    });
  });

  group('trip screens', () {
    testWidgets('step by step, then delivery needs a recipient', (tester) async {
      await _pumpAs(tester, 'demo-driver');
      await _tap(tester, 'nav_trips');
      expect(find.byKey(const Key('trip_trip-3')), findsNothing);
      await _tap(tester, 'drv_trip_trip-2');
      await _tap(tester, 'trip_trip-2');
      expect(
        tester.getSize(find.byKey(const Key('trip_next'))).height,
        greaterThanOrEqualTo(44),
      );
      await _tap(tester, 'trip_next');
      expect(find.byKey(const Key('proof_dialog')), findsOneWidget);
      await _tap(tester, 'proof_send');
      expect(find.text(_l10n(tester).tripErrRecipient), findsOneWidget);
      await _tap(tester, 'proof_photo');
      await tester.enterText(find.byKey(const Key('proof_recipient')), 'Ali');
      await _tap(tester, 'proof_send');
      expect(find.byKey(const Key('trip_proof_saved')), findsOneWidget);
      expect(find.byKey(const Key('trip_next')), findsNothing);
    });

    testWidgets('cancelling the proof changes nothing', (tester) async {
      await _pumpAs(tester, 'demo-driver');
      await _tap(tester, 'nav_trips');
      await _tap(tester, 'drv_trip_trip-2');
      await _tap(tester, 'trip_trip-2');
      await _tap(tester, 'trip_next');
      await _tap(tester, 'proof_cancel');
      expect(find.byKey(const Key('trip_next')), findsOneWidget);
      expect(find.byKey(const Key('trip_proof_saved')), findsNothing);
    });

    testWidgets('moving to the next step updates the stages', (tester) async {
      await _pumpAs(tester, 'demo-driver');
      await _tap(tester, 'nav_trips');
      await _tap(tester, 'drv_trip_trip-1');
      await _tap(tester, 'trip_trip-1');
      await _tap(tester, 'trip_next');
      final loaded = tester.widget<ListTile>(find.byKey(const Key('step_loaded')));
      expect((loaded.leading! as Icon).icon, Icons.check_circle);
    });
  });
}
