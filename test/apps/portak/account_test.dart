import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/account/data/mock_account_repository.dart';
import 'package:portak_app/apps/portak/account/domain/account.dart';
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
  await tester.pump(const Duration(seconds: 2));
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
      home: const PortakShell(),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  group('account repository', () {
    late MockAccountRepository repo;
    setUp(() => repo = MockAccountRepository(latency: Duration.zero));

    test('support messages are listed newest first', () async {
      await repo.sendSupport('first');
      await repo.sendSupport('  second  ');
      final list = await repo.supportMessages();
      expect(list.map((m) => m.text), ['second', 'first']);
    });

    test('an empty or too-long message is refused and not kept', () async {
      await expectLater(
        repo.sendSupport('   '),
        throwsA(isA<SupportException>()
            .having((e) => e.error, 'error', SupportError.empty)),
      );
      await expectLater(
        repo.sendSupport('x' * (SupportRules.maxMessageLength + 1)),
        throwsA(isA<SupportException>()
            .having((e) => e.error, 'error', SupportError.tooLong)),
      );
      expect(await repo.supportMessages(), isEmpty);
    });

    test('documents are listed', () async {
      expect((await repo.documents()).length, 3);
    });
  });

  group('account screens', () {
    testWidgets('profile shows the signed-in person', (tester) async {
      await _pumpSignedIn(tester);
      await _tap(tester, 'nav_account');
      await _tap(tester, 'acc_profile');
      expect(find.byKey(const Key('profile_name')), findsOneWidget);
      expect(find.text('Demo customer'), findsOneWidget);
      expect(find.byKey(const Key('profile_identifier')), findsOneWidget);
    });

    testWidgets('support: empty is refused, a message is kept', (tester) async {
      await _pumpSignedIn(tester);
      await _tap(tester, 'nav_account');
      await _tap(tester, 'acc_support');
      expect(find.byKey(const Key('support_empty')), findsOneWidget);
      await _tap(tester, 'support_send');
      expect(find.text(_l10n(tester).accSupportErrEmpty), findsOneWidget);
      await tester.enterText(find.byKey(const Key('support_text')), 'Hello');
      await _tap(tester, 'support_send');
      expect(find.byKey(const Key('support_sent')), findsOneWidget);
      expect(find.byKey(const Key('support_msg-1')), findsOneWidget);
      expect(find.byKey(const Key('support_empty')), findsNothing);
    });

    testWidgets('documents are shown', (tester) async {
      await _pumpSignedIn(tester);
      await _tap(tester, 'nav_account');
      await _tap(tester, 'acc_documents');
      expect(find.byKey(const Key('doc_doc-1')), findsOneWidget);
      expect(find.byKey(const Key('doc_doc-3')), findsOneWidget);
    });

    testWidgets('settings switch the language', (tester) async {
      await _pumpSignedIn(tester);
      await _tap(tester, 'nav_account');
      await _tap(tester, 'acc_settings');
      expect(_l10n(tester).localeName, 'ar');
      await tester.tap(find.text('English'));
      await tester.pumpAndSettle();
      expect(_l10n(tester).localeName, 'en');
    });

    testWidgets('settings sign out returns to sign-in', (tester) async {
      await _pumpSignedIn(tester);
      await _tap(tester, 'nav_account');
      await _tap(tester, 'acc_settings');
      await _tap(tester, 'settings_sign_out');
      expect(find.byKey(const Key('portak_home')), findsNothing);
      expect(find.byKey(const Key('settings_page')), findsNothing);
    });
  });
}
