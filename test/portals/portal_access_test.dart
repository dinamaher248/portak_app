import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/core/widgets/widgets.dart';
import 'package:portak_app/portals/access/data/mock_portal_access_repository.dart';
import 'package:portak_app/portals/access/domain/portal_access_grant.dart';
import 'package:portak_app/portals/access/domain/portal_access_repository.dart';
import 'package:portak_app/portals/access/domain/portal_id.dart';
import 'package:portak_app/portals/access/presentation/portal_access_cubit.dart';
import 'package:portak_app/portals/access/presentation/portal_home_page.dart';
import 'package:portak_app/portals/shell/portal_config.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../core/test_app.dart';

class _FakeRepository implements PortalAccessRepository {
  _FakeRepository(this.grants, {this.fail = false});

  final List<PortalAccessGrant> grants;
  bool fail;
  final List<String> asked = [];

  @override
  Future<List<PortalAccessGrant>> grantsFor(String granteeId) async {
    asked.add(granteeId);
    if (fail) throw Exception('boom');
    return grants;
  }
}

PortalAccessGrant _grant(PortalId portal, GrantStatus status) =>
    PortalAccessGrant(
      granteeId: 'u1',
      granteeName: 'User',
      portal: portal,
      status: status,
      grantedBy: 'Admin',
      grantedAt: DateTime(2026, 12, 1),
    );

MockPortalAccessRepository _demo() =>
    MockPortalAccessRepository(demo: true, latency: Duration.zero);

void main() {
  group('mock repository', () {
    test('returns nothing outside demo mode', () async {
      final repo =
          MockPortalAccessRepository(demo: false, latency: Duration.zero);
      expect(await repo.grantsFor('demo-admin'), isEmpty);
    });

    test('returns only the grants of the person asked about', () async {
      final china = await _demo().grantsFor('demo-china');
      expect(china.map((g) => g.portal), [PortalId.chinaPartner]);
      expect(await _demo().grantsFor('somebody-else'), isEmpty);
    });

    test('keeps a withdrawn grant as withdrawn', () async {
      final grants = await _demo().grantsFor('demo-withdrawn');
      expect(grants.single.status, GrantStatus.withdrawn);
      expect(grants.single.isActive, isFalse);
    });

    test('records who granted it and when', () async {
      final grant = (await _demo().grantsFor('demo-storage')).single;
      expect(grant.grantedBy, isNotEmpty);
      expect(grant.grantedAt, DateTime(2026, 12, 1));
    });
  });

  group('PortalAccessCubit', () {
    test('keeps active grants and drops withdrawn ones', () async {
      final repo = _FakeRepository([
        _grant(PortalId.admin, GrantStatus.active),
        _grant(PortalId.chinaPartner, GrantStatus.withdrawn),
      ]);
      final cubit = PortalAccessCubit(repo, granteeId: 'u1');
      await cubit.load();
      expect(cubit.state.status, PortalAccessStatus.loaded);
      expect(cubit.state.grants.map((g) => g.portal), [PortalId.admin]);
      await cubit.close();
    });

    test('nobody signed in means an empty list and no request', () async {
      final repo = _FakeRepository([_grant(PortalId.admin, GrantStatus.active)]);
      final cubit = PortalAccessCubit(repo, granteeId: null);
      await cubit.load();
      expect(cubit.state.status, PortalAccessStatus.loaded);
      expect(cubit.state.grants, isEmpty);
      expect(repo.asked, isEmpty);
      await cubit.close();
    });

    test('a failing repository gives the failed state, retry recovers',
        () async {
      final repo = _FakeRepository(
        [_grant(PortalId.admin, GrantStatus.active)],
        fail: true,
      );
      final cubit = PortalAccessCubit(repo, granteeId: 'u1');
      await cubit.load();
      expect(cubit.state.status, PortalAccessStatus.failed);
      repo.fail = false;
      await cubit.load();
      expect(cubit.state.status, PortalAccessStatus.loaded);
      expect(cubit.state.grants.length, 1);
      await cubit.close();
    });
  });

  group('PortalHomePage', () {
    testWidgets('shows an empty state when nobody is signed in',
        (tester) async {
      await tester.pumpWidget(
        testApp(PortalHomePage(repository: _demo(), showDemoNote: false)),
      );
      await tester.pumpAndSettle();
      final l10n = AppLocalizations.of(tester.element(find.byType(Scaffold).first));
      expect(find.text(l10n.portalEmptyTitle), findsOneWidget);
      expect(find.byType(AppCard), findsNothing);
    });

    testWidgets('lists a granted portal and opens its module', (tester) async {
      await tester.pumpWidget(
        testApp(
          PortalHomePage(
            repository: _demo(),
            granteeId: 'demo-admin',
            showDemoNote: false,
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('portal_tile_admin')), findsOneWidget);
      expect(find.byKey(const Key('portal_tile_chinaPartner')), findsNothing);

      await tester.tap(find.byKey(const Key('portal_tile_admin')));
      await tester.pumpAndSettle();
      final l10n = AppLocalizations.of(tester.element(find.byType(AppBar)));
      expect(
        find.descendant(
          of: find.byType(AppBar),
          matching: find.text(l10n.portalNameAdmin),
        ),
        findsOneWidget,
      );
      expect(find.byKey(const Key('admin_access_entry')), findsOneWidget);

      await tester.tap(find.byType(BackButton));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('portal_tile_admin')), findsOneWidget);
    });

    testWidgets('a withdrawn grant opens nothing', (tester) async {
      await tester.pumpWidget(
        testApp(
          PortalHomePage(
            repository: _demo(),
            granteeId: 'demo-withdrawn',
            showDemoNote: false,
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.byType(AppCard), findsNothing);
      final l10n = AppLocalizations.of(tester.element(find.byType(Scaffold).first));
      expect(find.text(l10n.portalEmptyTitle), findsOneWidget);
    });

    testWidgets('a failed load shows an error with a working retry',
        (tester) async {
      final repo = _FakeRepository(
        [_grant(PortalId.admin, GrantStatus.active)],
        fail: true,
      );
      await tester.pumpWidget(
        testApp(
          PortalHomePage(
            repository: repo,
            granteeId: 'u1',
            showDemoNote: false,
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.byType(ErrorStateView), findsOneWidget);

      repo.fail = false;
      await tester.tap(find.byType(ElevatedButton));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('portal_tile_admin')), findsOneWidget);
    });

    testWidgets('the demo note is shown only when asked', (tester) async {
      await tester.pumpWidget(
        testApp(PortalHomePage(repository: _demo(), showDemoNote: true)),
      );
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('portal_demo_note')), findsOneWidget);

      await tester.pumpWidget(
        testApp(PortalHomePage(repository: _demo(), showDemoNote: false)),
      );
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('portal_demo_note')), findsNothing);
    });

    for (final width in [360.0, 768.0, 1280.0]) {
      testWidgets('has no overflow at ${width.toInt()} px', (tester) async {
        tester.view.physicalSize = Size(width, 800);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        await tester.pumpWidget(
          testApp(
            PortalHomePage(
              repository: _demo(),
              granteeId: 'demo-admin',
              showDemoNote: true,
            ),
          ),
        );
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
        final toggle = find.byKey(const Key('portal_language_toggle'));
        expect(tester.getSize(toggle).height, greaterThanOrEqualTo(44));
      });
    }
  });

  testWidgets('the portal home opens on the empty state and switches language',
      (tester) async {
    SharedPreferences.setMockInitialValues({});
    final preferences = await SharedPreferences.getInstance();
    await tester.pumpWidget(
      AppRoot(
        config: portalConfig,
        home: PortalHomePage(repository: _demo(), showDemoNote: false),
        preferences: preferences,
        splashDuration: Duration.zero,
      ),
    );
    await tester.pumpAndSettle();
    final arabic = AppLocalizations.of(tester.element(find.byType(PortalHomePage)));
    expect(find.text(arabic.portalEmptyTitle), findsOneWidget);

    await tester.tap(find.byKey(const Key('portal_language_toggle')));
    await tester.pumpAndSettle();
    final english = AppLocalizations.of(tester.element(find.byType(PortalHomePage)));
    expect(english.localeName, 'en');
    expect(find.text(english.portalEmptyTitle), findsOneWidget);
  });
}
