import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_shell.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<void> _tap(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  // Only scroll when the target is off screen. ensureVisible also moves an
  // already visible target, and on a long page the tap then misses it.
  final rect = tester.getRect(finder);
  final view = tester.view.physicalSize / tester.view.devicePixelRatio;
  if (rect.top < 0 || rect.bottom > view.height) {
    await tester.ensureVisible(finder);
    await tester.pumpAndSettle();
  }
  await tester.tap(finder);
  await tester.pump(const Duration(seconds: 2));
  await tester.pumpAndSettle();
}

AppLocalizations _l10n(WidgetTester tester) =>
    AppLocalizations.of(tester.element(find.byType(Scaffold).first));

Future<void> _enter(WidgetTester tester, String key, String text) async {
  await tester.enterText(find.byKey(Key(key)), text);
  await tester.pump();
}

void main() {
  // The shell's mock sign-in works only with --dart-define=PORTAK_DEMO=true.
  // These tests start from the signed-in home through the saved session
  // instead, so they do not depend on that flag.
  Future<void> pumpSignedIn(WidgetTester tester) async {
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
        home: const PortakShell(),
      ),
    );
    await tester.pumpAndSettle();
  }

  testWidgets('the home shows who is signed in and no drafts', (tester) async {
    await pumpSignedIn(tester);
    expect(find.byKey(const Key('portak_home')), findsOneWidget);
    expect(find.byKey(const Key('ship_no_drafts')), findsOneWidget);
    expect(
      tester.getSize(find.byKey(const Key('ship_new'))).height,
      greaterThanOrEqualTo(44),
    );
  });

  testWidgets('a full import request on Path 3 is submitted', (tester) async {
    await pumpSignedIn(tester);
    await _tap(tester, 'ship_new');
    expect(find.byKey(const Key('ship_step_counter')), findsOneWidget);

    // Step 1: next without a choice shows the error and stays.
    await _tap(tester, 'ship_next');
    expect(find.text(_l10n(tester).shipErrNoDirection), findsOneWidget);
    await _tap(tester, 'ship_direction_inbound');
    await _tap(tester, 'ship_next');

    // Step 2: path 3.
    await _tap(tester, 'ship_path_path3');
    await _tap(tester, 'ship_next');

    // Step 3: a service that needs factory and invoice.
    await _tap(tester, 'ship_next');
    expect(find.text(_l10n(tester).shipErrNoServices), findsOneWidget);
    await _tap(tester, 'ship_service_customsClearance');
    await _tap(tester, 'ship_next');

    // Step 4: details, with the factory and invoice fields.
    expect(find.byKey(const Key('ship_factory')), findsOneWidget);
    await _enter(tester, 'ship_origin', 'Shanghai');
    await _enter(tester, 'ship_destination', 'Port Sudan');
    await _enter(tester, 'ship_goods', 'Spare parts');
    await _tap(tester, 'ship_next');
    expect(find.text(_l10n(tester).shipErrMissingFactory), findsOneWidget);
    await _enter(tester, 'ship_factory', 'Factory A');
    await _enter(tester, 'ship_invoice', 'INV-1');
    await _tap(tester, 'ship_next');

    // Step 5: documents.
    await _tap(tester, 'ship_next');
    expect(find.text(_l10n(tester).shipErrNoDocuments), findsOneWidget);
    await _tap(tester, 'ship_add_document');
    expect(find.byKey(const Key('ship_doc_policy_sample_1.pdf')), findsOneWidget);
    await _tap(tester, 'ship_next');

    // Step 6: review and submit.
    expect(find.byKey(const Key('ship_review')), findsOneWidget);
    expect(find.text('Factory A'), findsOneWidget);
    await _tap(tester, 'ship_submit');
    expect(find.byKey(const Key('shipment_submitted')), findsOneWidget);
    expect(find.textContaining('SAMPLE-0001'), findsOneWidget);

    await _tap(tester, 'ship_back_home');
    expect(find.byKey(const Key('portak_home')), findsOneWidget);
  });

  testWidgets('an export skips the path choice', (tester) async {
    await pumpSignedIn(tester);
    await _tap(tester, 'ship_new');
    await _tap(tester, 'ship_direction_outbound');
    await _tap(tester, 'ship_next');
    expect(find.byKey(const Key('ship_path_na')), findsOneWidget);
    await _tap(tester, 'ship_next');
    expect(find.byKey(const Key('ship_service_storage')), findsOneWidget);
  });

  testWidgets('save a draft, see it on the home, continue it, delete it',
      (tester) async {
    await pumpSignedIn(tester);
    await _tap(tester, 'ship_new');
    await _tap(tester, 'ship_direction_inbound');
    await _tap(tester, 'ship_save_draft');
    expect(find.byKey(const Key('ship_draft_saved')), findsOneWidget);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('ship_draft_draft-1')), findsOneWidget);

    await _tap(tester, 'ship_draft_draft-1');
    final l10n = _l10n(tester);
    // The saved direction is still chosen: next goes to the path step.
    await _tap(tester, 'ship_next');
    expect(find.text(l10n.shipStepPath), findsOneWidget);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    await _tap(tester, 'ship_draft_delete_draft-1');
    expect(find.byKey(const Key('ship_no_drafts')), findsOneWidget);
  });

  testWidgets('back keeps what was entered', (tester) async {
    await pumpSignedIn(tester);
    await _tap(tester, 'ship_new');
    await _tap(tester, 'ship_direction_outbound');
    await _tap(tester, 'ship_next');
    await _tap(tester, 'ship_back');
    await _tap(tester, 'ship_next');
    expect(find.byKey(const Key('ship_path_na')), findsOneWidget);
  });

  testWidgets('sign out from the home returns to sign-in', (tester) async {
    await pumpSignedIn(tester);
    await _tap(tester, 'sign_out');
    expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
  });
}
