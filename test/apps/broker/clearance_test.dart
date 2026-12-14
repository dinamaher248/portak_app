import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/broker/broker_config.dart';
import 'package:portak_app/apps/broker/broker_shell.dart';
import 'package:portak_app/apps/broker/clearance/data/mock_clearance_repository.dart';
import 'package:portak_app/apps/broker/clearance/domain/clearance.dart';
import 'package:portak_app/apps/broker/clearance/domain/clearance_rules.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/shared/transport/domain/price.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<ClearanceException?> _refused(Future<void> Function() action) async {
  try {
    await action();
  } on ClearanceException catch (e) {
    return e;
  }
  return null;
}

Future<ClearanceCase> _case(MockClearanceRepository r, String id) async =>
    (await r.cases()).firstWhere((c) => c.id == id);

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

Future<void> _pumpSignedIn(WidgetTester tester) async {
  SharedPreferences.setMockInitialValues({
    'auth_session_broker':
        '{"userId":"demo-broker","displayName":"Demo customs broker",'
            '"kind":"phone","identifier":"+249900000003",'
            '"app":"broker","expiresAt":null}',
  });
  tester.view.physicalSize = const Size(800, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final preferences = await SharedPreferences.getInstance();
  await tester.pumpWidget(
    AppRoot(
      config: brokerConfig,
      preferences: preferences,
      splashDuration: Duration.zero,
      home: const BrokerShell(startWithOnboarding: false),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  group('repository and rules', () {
    late MockClearanceRepository repo;
    setUp(() => repo = MockClearanceRepository(latency: Duration.zero));

    test('rejecting a document sends the request back to the customer',
        () async {
      await repo.reviewDocument('clr-1', 'invoice_1.pdf', accept: false);
      final c = await _case(repo, 'clr-1');
      expect(c.status, ClearanceStatus.awaitingDocuments);
      expect(
        c.documents.firstWhere((d) => d.name == 'invoice_1.pdf').review,
        DocumentReview.rejected,
      );
    });

    test('duties need every document accepted', () async {
      expect(
        (await _refused(() => repo.assessDuties('clr-1', const Price(1000))))
            ?.error,
        ClearanceError.notAllowed,
      );
      await repo.reviewDocument('clr-1', 'bill_of_lading_1.pdf', accept: true);
      await repo.reviewDocument('clr-1', 'invoice_1.pdf', accept: true);
      await repo.assessDuties('clr-1', const Price(1000));
      final c = await _case(repo, 'clr-1');
      expect(c.status, ClearanceStatus.dutiesAssessed);
      expect(c.duties, const Price(1000));
    });

    test('clearance needs the duties first, and works once', () async {
      expect(
        (await _refused(() => repo.markCleared('clr-2')))?.error,
        ClearanceError.notAllowed,
      );
      await repo.markCleared('clr-3');
      expect((await _case(repo, 'clr-3')).status, ClearanceStatus.cleared);
      expect(
        (await _refused(() => repo.markCleared('clr-3')))?.error,
        ClearanceError.notAllowed,
      );
    });

    test('a cleared request cannot be reviewed again', () async {
      await repo.markCleared('clr-3');
      expect(
        (await _refused(
          () => repo.reviewDocument('clr-3', 'bill_of_lading_3.pdf', accept: false),
        ))
            ?.error,
        ClearanceError.notAllowed,
      );
    });

    test('an unknown document is refused', () async {
      expect(
        (await _refused(() => repo.reviewDocument('clr-1', 'nope.pdf', accept: true)))
            ?.error,
        ClearanceError.notAllowed,
      );
    });

    test('rules: a request without documents cannot get duties', () {
      const c = ClearanceCase(
        id: 'x',
        reference: 'x',
        goods: 'x',
        documents: [],
        status: ClearanceStatus.documentsReview,
      );
      expect(ClearanceRules.canAssessDuties(c), isFalse);
    });
  });

  group('broker screens', () {
    testWidgets('the list shows the three sample requests', (tester) async {
      await _pumpSignedIn(tester);
      for (final id in ['clr-1', 'clr-2', 'clr-3']) {
        expect(find.byKey(Key('case_$id')), findsOneWidget);
      }
    });

    testWidgets('the duties button is disabled until documents are accepted',
        (tester) async {
      await _pumpSignedIn(tester);
      await _tap(tester, 'case_clr-1');
      expect(find.byKey(const Key('need_docs_note')), findsOneWidget);
      expect(
        tester.widget<ElevatedButton>(find.byKey(const Key('assess_duties'))).onPressed,
        isNull,
      );
      await _tap(tester, 'doc_accept_bill_of_lading_1.pdf');
      await _tap(tester, 'doc_accept_invoice_1.pdf');
      expect(find.byKey(const Key('need_docs_note')), findsNothing);
      expect(
        tester.widget<ElevatedButton>(find.byKey(const Key('assess_duties'))).onPressed,
        isNotNull,
      );
    });

    testWidgets('rejecting a document changes the request status',
        (tester) async {
      await _pumpSignedIn(tester);
      await _tap(tester, 'case_clr-1');
      expect(
        tester.getSize(find.byKey(const Key('doc_reject_invoice_1.pdf'))).height,
        greaterThanOrEqualTo(44),
      );
      await _tap(tester, 'doc_reject_invoice_1.pdf');
      expect(find.text(_l10n(tester).brkStatusAwaitingDocs), findsOneWidget);
      expect(find.text(_l10n(tester).brkDocRejected), findsOneWidget);
    });

    testWidgets('set the duties, then confirm the clearance', (tester) async {
      await _pumpSignedIn(tester);
      await _tap(tester, 'case_clr-2');
      await _tap(tester, 'assess_duties');
      await tester.enterText(find.byKey(const Key('price_input')), 'abc');
      await _tap(tester, 'price_send');
      expect(find.text(_l10n(tester).drvErrInvalidPrice), findsOneWidget);
      await tester.enterText(find.byKey(const Key('price_input')), '450');
      await _tap(tester, 'price_send');
      expect(find.text('450.00 USD'), findsOneWidget);
      expect(find.text(_l10n(tester).brkStatusDuties), findsOneWidget);

      await _tap(tester, 'confirm_clearance');
      expect(find.byKey(const Key('cleared_note')), findsOneWidget);
      expect(find.byKey(const Key('confirm_clearance')), findsNothing);
    });

    testWidgets('sign out returns to sign-in', (tester) async {
      await _pumpSignedIn(tester);
      await _tap(tester, 'nav_account');
      await _tap(tester, 'sign_out');
      expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
    });
  });
}
