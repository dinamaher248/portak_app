import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/portals/access/data/mock_portal_access_repository.dart';
import 'package:portak_app/portals/access/domain/portal_access_grant.dart';
import 'package:portak_app/portals/access/domain/portal_id.dart';
import 'package:portak_app/portals/admin/access/access_admin.dart';
import 'package:portak_app/portals/partners/data/mock_partner_jobs_repository.dart';
import 'package:portak_app/portals/partners/domain/china_rules.dart';
import 'package:portak_app/portals/partners/domain/partner_jobs.dart';
import 'package:portak_app/portals/partners/domain/storage_rules.dart';
import 'package:portak_app/portals/shell/portal_config.dart';
import 'package:portak_app/portals/shell/portal_shell.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<void> _tap(WidgetTester tester, String key) async {
  final finder = find.byKey(Key(key));
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pump(const Duration(seconds: 2));
  await tester.pumpAndSettle();
}

String _stage(WidgetTester tester, String id) =>
    tester.widget<Text>(find.byKey(Key('partner_stage_$id'))).data!;

Future<void> _pumpAs(WidgetTester tester, String userId) async {
  SharedPreferences.setMockInitialValues({
    'auth_session_portal':
        '{"userId":"$userId","displayName":"Demo","kind":"phone",'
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
      home: PortalShell(
        accessRepository: MockPortalAccessRepository(
          demo: true,
          latency: Duration.zero,
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<PartnerError?> _refused(Future<void> Function() action) async {
  try {
    await action();
  } on PartnerException catch (e) {
    return e.error;
  }
  return null;
}

MockPartnerJobsRepository _repo({required bool canDecline, int last = 2}) =>
    MockPartnerJobsRepository(
      seeds: ChinaRules.sampleJobs,
      lastStage: last,
      canDecline: canDecline,
      latency: Duration.zero,
    );

void main() {
  group('partner jobs repository', () {
    test('advances one stage at a time and stops at the last', () async {
      final r = _repo(canDecline: false);
      await r.advance('china-1');
      expect((await r.jobs()).first.stage, 1);
      await r.advance('china-1');
      expect(await _refused(() => r.advance('china-1')), PartnerError.notAllowed);
    });

    test('decline only where allowed and only on the first stage', () async {
      final no = _repo(canDecline: false);
      expect(await _refused(() => no.decline('china-1')), PartnerError.notAllowed);
      final yes = _repo(canDecline: true);
      expect(await _refused(() => yes.decline('china-2')), PartnerError.notAllowed);
      await yes.decline('china-1');
      expect((await yes.jobs()).first.declined, isTrue);
      expect(await _refused(() => yes.advance('china-1')), PartnerError.notAllowed);
      expect(await _refused(() => yes.decline('china-1')), PartnerError.notAllowed);
    });

    test('an unknown id fails', () async {
      expect(await _refused(() => _repo(canDecline: true).advance('nope')),
          PartnerError.failed);
    });

    test('the sample rules keep the unconfirmed choices in one place', () {
      expect(ChinaRules.canDecline, isFalse);
      expect(StorageRules.canDecline, isTrue);
      expect(ChinaStage.values.length, 3);
      expect(StorageStage.values.length, 4);
    });
  });

  group('access admin repository', () {
    test('withdraw keeps the record and grant again restores it', () async {
      final r = MockAccessAdminRepository(latency: Duration.zero);
      final before = (await r.grants()).length;
      await r.withdraw('demo-china', PortalId.chinaPartner);
      var g = (await r.grants())
          .firstWhere((x) => x.granteeId == 'demo-china');
      expect(g.status, GrantStatus.withdrawn);
      expect((await r.grants()).length, before);
      await r.grantAgain('demo-china', PortalId.chinaPartner, 'demo-admin');
      g = (await r.grants()).firstWhere((x) => x.granteeId == 'demo-china');
      expect(g.status, GrantStatus.active);
      expect(g.grantedBy, 'demo-admin');
    });
  });

  group('portal screens', () {
    testWidgets('china partner moves a request forward, no decline',
        (tester) async {
      await _pumpAs(tester, 'demo-china');
      await _tap(tester, 'portal_tile_chinaPartner');
      final l10n = AppLocalizations.of(tester.element(find.byType(Scaffold).last));
      expect(_stage(tester, 'china-1'), l10n.chinaStage_received);
      expect(find.byKey(const Key('partner_decline_china-1')), findsNothing);
      expect(
        tester.getSize(find.byKey(const Key('partner_next_china-1'))).height,
        greaterThanOrEqualTo(44),
      );
      await _tap(tester, 'partner_next_china-1');
      expect(_stage(tester, 'china-1'), l10n.chinaStage_packed);
      await _tap(tester, 'partner_next_china-1');
      expect(_stage(tester, 'china-1'), l10n.chinaStage_readyToShip);
      expect(find.byKey(const Key('partner_next_china-1')), findsNothing);
    });

    testWidgets('storage partner can decline a new request', (tester) async {
      await _pumpAs(tester, 'demo-storage');
      await _tap(tester, 'portal_tile_storagePartner');
      final l10n = AppLocalizations.of(tester.element(find.byType(Scaffold).last));
      expect(find.byKey(const Key('partner_decline_store-1')), findsOneWidget);
      expect(find.byKey(const Key('partner_decline_store-2')), findsNothing);
      await _tap(tester, 'partner_decline_store-1');
      expect(_stage(tester, 'store-1'), l10n.partnerDeclined);
      expect(find.byKey(const Key('partner_next_store-1')), findsNothing);
    });

    testWidgets('admin withdraws and restores a grant', (tester) async {
      await _pumpAs(tester, 'demo-admin');
      await _tap(tester, 'portal_tile_admin');
      await _tap(tester, 'admin_access_entry');
      final l10n = AppLocalizations.of(tester.element(find.byType(Scaffold).last));
      const status = Key('grant_status_demo-china_chinaPartner');
      expect(tester.widget<Text>(find.byKey(status)).data, l10n.accessActive);
      await _tap(tester, 'grant_toggle_demo-china_chinaPartner');
      expect(tester.widget<Text>(find.byKey(status)).data, l10n.accessWithdrawn);
      await _tap(tester, 'grant_toggle_demo-china_chinaPartner');
      expect(tester.widget<Text>(find.byKey(status)).data, l10n.accessActive);
    });
  });
}
