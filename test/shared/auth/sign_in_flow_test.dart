import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/broker/broker_config.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/core/widgets/widgets.dart';
import 'package:portak_app/portals/access/data/mock_portal_access_repository.dart';
import 'package:portak_app/portals/access/presentation/portal_home_page.dart';
import 'package:portak_app/portals/shell/portal_config.dart';
import 'package:portak_app/shared/auth/auth.dart';
import 'package:shared_preferences/shared_preferences.dart';

AppLocalizations _l10n(WidgetTester tester) => AppLocalizations.of(
      tester.element(find.byType(Scaffold).first),
    );

Future<void> _pumpGate(
  WidgetTester tester,
  AppConfig config, {
  bool demo = true,
  Duration cooldown = Duration.zero,
  SignedInBuilder? signedIn,
}) async {
  SharedPreferences.setMockInitialValues({});
  final preferences = await SharedPreferences.getInstance();
  await tester.pumpWidget(
    AppRoot(
      config: config,
      preferences: preferences,
      splashDuration: Duration.zero,
      home: SignInGate(
        config: config,
        resendCooldown: cooldown,
        repositoryFactory: () =>
            MockAuthRepository(demo: demo, latency: Duration.zero),
        signedInBuilder: signedIn ??
            (context, session) =>
                SignedInPlaceholder(config: config, session: session),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> _tapKey(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

/// The seconds shown in the resend wait text.
int _waitSeconds(WidgetTester tester) {
  final text = tester.widget<Text>(find.byKey(const Key('otp_resend_wait')));
  return int.parse(RegExp(r'\d+').firstMatch(text.data!)!.group(0)!);
}

Future<void> _enterPhone(WidgetTester tester, String phone) async {
  await tester.enterText(find.byKey(const Key('sign_in_identifier')), phone);
  await tester.tap(find.byKey(const Key('sign_in_submit')));
  await tester.pumpAndSettle();
}

Future<void> _enterCode(WidgetTester tester, String code) async {
  await tester.enterText(find.byKey(const Key('otp_code')), code);
  await tester.tap(find.byKey(const Key('otp_submit')));
  await tester.pumpAndSettle();
}

void main() {
  group('phone step', () {
    testWidgets('an invalid number shows the message and stays', (tester) async {
      await _pumpGate(tester, portakConfig);
      await _enterPhone(tester, '123');
      expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
      expect(find.text(_l10n(tester).authErrInvalidPhone), findsOneWidget);
    });

    testWidgets('the email option signs in with an email and a code',
        (tester) async {
      await _pumpGate(tester, portakConfig);
      await tester.tap(find.text(_l10n(tester).signInTabEmail));
      await tester.pumpAndSettle();
      await _enterPhone(tester, 'not-an-email');
      expect(find.text(_l10n(tester).authErrInvalidEmail), findsOneWidget);
      await _enterPhone(tester, 'customer@demo.test');
      expect(find.byKey(const Key('otp_page')), findsOneWidget);
      await _enterCode(tester, '123456');
      expect(find.byKey(const Key('signed_in_as')), findsOneWidget);
    });

    testWidgets('an unregistered email shows the not-registered message',
        (tester) async {
      await _pumpGate(tester, portakConfig);
      await tester.tap(find.text(_l10n(tester).signInTabEmail));
      await tester.pumpAndSettle();
      await _enterPhone(tester, 'nobody@demo.test');
      expect(find.text(_l10n(tester).authErrNotRegistered), findsOneWidget);
    });

    testWidgets('a number of another app is not registered', (tester) async {
      await _pumpGate(tester, portakConfig);
      await _enterPhone(tester, '900000002');
      expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
      expect(find.text(_l10n(tester).authErrNotRegistered), findsOneWidget);
    });

    testWidgets('outside demo mode sign-in is unavailable and has no panel',
        (tester) async {
      await _pumpGate(tester, portakConfig, demo: false);
      expect(find.byKey(const Key('demo_panel')), findsNothing);
      await _enterPhone(tester, '900000001');
      expect(find.text(_l10n(tester).authErrUnavailable), findsOneWidget);
    });

    testWidgets('the demo panel lists this app\'s numbers and the code',
        (tester) async {
      await _pumpGate(tester, driversConfig);
      expect(find.byKey(const Key('demo_panel')), findsOneWidget);
      final l10n = _l10n(tester);
      expect(
        find.text(l10n.demoNumbers(
            '+249900000002, +249900000004, driver@demo.test, '
            'companydriver@demo.test',
          )),
        findsOneWidget,
      );
      expect(find.text(l10n.demoCode('123456')), findsOneWidget);
    });

    testWidgets('the offline and server-error scenarios show their messages',
        (tester) async {
      await _pumpGate(tester, portakConfig);
      await _tapKey(tester, 'demo_scenario_offline');
      await _enterPhone(tester, '900000001');
      expect(find.text(_l10n(tester).authErrOffline), findsOneWidget);

      await _tapKey(tester, 'demo_scenario_serverError');
      await _enterPhone(tester, '900000001');
      expect(find.text(_l10n(tester).authErrServer), findsOneWidget);

      await _tapKey(tester, 'demo_scenario_normal');
      await _enterPhone(tester, '900000001');
      expect(find.byKey(const Key('otp_page')), findsOneWidget);
    });
  });

  group('code step', () {
    testWidgets('the code step shows the number and its own errors',
        (tester) async {
      await _pumpGate(tester, portakConfig);
      await _enterPhone(tester, '0900000001');
      expect(find.byKey(const Key('otp_page')), findsOneWidget);
      expect(find.textContaining('900000001'), findsWidgets);

      await _enterCode(tester, '12345');
      expect(find.text(_l10n(tester).authErrWrongCode), findsOneWidget);
      await _enterCode(tester, '000000');
      expect(find.text(_l10n(tester).authErrWrongCode), findsOneWidget);
      expect(find.byKey(const Key('otp_page')), findsOneWidget);
    });

    testWidgets('change number returns to the phone step', (tester) async {
      await _pumpGate(tester, portakConfig);
      await _enterPhone(tester, '900000001');
      await tester.tap(find.byKey(const Key('otp_change_number')));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
    });

    testWidgets('resend is disabled for the wait, then works', (tester) async {
      await _pumpGate(tester, portakConfig, cooldown: const Duration(seconds: 3));
      // Not pumpAndSettle: the countdown would run to the end first.
      await tester.enterText(find.byKey(const Key('sign_in_identifier')), '900000001');
      await tester.tap(find.byKey(const Key('sign_in_submit')));
      // Small steps until the code step is on screen; far below the 3 s wait.
      for (var i = 0;
          i < 50 && find.byKey(const Key('otp_resend_wait')).evaluate().isEmpty;
          i++) {
        await tester.pump(const Duration(milliseconds: 1));
      }
      expect(find.byKey(const Key('otp_resend_wait')), findsOneWidget);
      expect(find.byKey(const Key('otp_resend')), findsNothing);
      final first = _waitSeconds(tester);
      expect(first, inInclusiveRange(1, 3));

      await tester.pump(const Duration(seconds: 1));
      await tester.pump();
      expect(_waitSeconds(tester), lessThan(first));
      await tester.pump(const Duration(seconds: 3));
      await tester.pump();
      expect(find.byKey(const Key('otp_resend')), findsOneWidget);

      await tester.tap(find.byKey(const Key('otp_resend')));
      for (var i = 0;
          i < 50 && find.byKey(const Key('otp_resend')).evaluate().isNotEmpty;
          i++) {
        await tester.pump(const Duration(milliseconds: 1));
      }
      expect(find.byKey(const Key('otp_resend')), findsNothing);
      expect(find.byKey(const Key('otp_resend_wait')), findsOneWidget);
      await tester.pumpAndSettle(const Duration(seconds: 1));
    });

    testWidgets('the code field takes digits only and six of them',
        (tester) async {
      await _pumpGate(tester, portakConfig);
      await _enterPhone(tester, '900000001');
      await tester.enterText(find.byKey(const Key('otp_code')), '12ab3456789');
      await tester.pump();
      final field = tester.widget<TextField>(find.byKey(const Key('otp_code')));
      expect(field.controller!.text, '123456');
    });
  });

  group('signing in', () {
    for (final entry in {
      'portak': (portakConfig, '900000001', 'Demo customer'),
      'drivers': (driversConfig, '900000002', 'Demo driver'),
      'broker': (brokerConfig, '900000003', 'Demo customs broker'),
    }.entries) {
      testWidgets('${entry.key}: sign in, see who, sign out', (tester) async {
        final (config, phone, name) = entry.value;
        await _pumpGate(tester, config);
        await _enterPhone(tester, phone);
        await _enterCode(tester, '123456');

        final l10n = _l10n(tester);
        expect(find.byType(PlaceholderPage), findsOneWidget);
        expect(find.text(l10n.signedInAs(name)), findsOneWidget);
        expect(find.text(l10n.demoSignedInNote), findsOneWidget);

        final signOut = find.byKey(const Key('sign_out'));
        expect(tester.getSize(signOut).height, greaterThanOrEqualTo(44));
        await tester.tap(signOut);
        await tester.pumpAndSettle();
        expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
      });
    }

    testWidgets('the language switch keeps the step you are on',
        (tester) async {
      await _pumpGate(tester, portakConfig);
      await _enterPhone(tester, '900000001');
      await tester.tap(find.byKey(const Key('auth_language_toggle')));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('otp_page')), findsOneWidget);
      expect(_l10n(tester).localeName, 'en');
    });
  });

  group('saved session', () {
    testWidgets('a signed-in user is restored on the next start',
        (tester) async {
      await _pumpGate(tester, portakConfig);
      await _enterPhone(tester, '900000001');
      await _enterCode(tester, '123456');
      expect(find.byKey(const Key('signed_in_as')), findsOneWidget);

      // Start again with the same saved preferences.
      final preferences = await SharedPreferences.getInstance();
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.pumpWidget(
        AppRoot(
          config: portakConfig,
          preferences: preferences,
          splashDuration: Duration.zero,
          home: SignInGate(
            config: portakConfig,
            repositoryFactory: () =>
                MockAuthRepository(demo: true, latency: Duration.zero),
            signedInBuilder: (context, session) =>
                SignedInPlaceholder(config: portakConfig, session: session),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('signed_in_as')), findsOneWidget);
      expect(find.byKey(const Key('sign_in_page')), findsNothing);

      await tester.tap(find.byKey(const Key('sign_out')));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
    });
  });

  group('portals', () {
    Future<void> signInToPortals(WidgetTester tester, String phone) async {
      await _pumpGate(
        tester,
        portalConfig,
        signedIn: (context, session) => PortalHomePage(
          repository: MockPortalAccessRepository(
            demo: true,
            latency: Duration.zero,
          ),
          granteeId: session.userId,
          actions: const [SignOutButton()],
        ),
      );
      await _enterPhone(tester, phone);
      await _enterCode(tester, '123456');
    }

    testWidgets('a China partner sees only the China portal', (tester) async {
      await signInToPortals(tester, '+86 10000000006');
      expect(find.byKey(const Key('portal_tile_chinaPartner')), findsOneWidget);
      expect(find.byKey(const Key('portal_tile_admin')), findsNothing);
      expect(find.byKey(const Key('portal_tile_storagePartner')), findsNothing);
    });

    testWidgets('a former partner with a withdrawn grant sees none',
        (tester) async {
      await signInToPortals(tester, '900000008');
      expect(find.byType(AppCard), findsNothing);
      expect(find.text(_l10n(tester).portalEmptyTitle), findsOneWidget);
    });

    testWidgets('signing out of the portals returns to sign-in',
        (tester) async {
      await signInToPortals(tester, '900000005');
      expect(find.byKey(const Key('portal_tile_admin')), findsOneWidget);
      await tester.tap(find.byKey(const Key('sign_out')));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('sign_in_page')), findsOneWidget);
    });
  });
}
