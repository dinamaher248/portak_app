import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/apps/portak/portak_shell.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  testWidgets('draft delete debug', (tester) async {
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
    await tester.pumpWidget(AppRoot(
      config: portakConfig,
      preferences: preferences,
      splashDuration: Duration.zero,
      home: const PortakShell(startWithOnboarding: false),
    ));
    await tester.pumpAndSettle();

    // create a draft through the wizard
    await tester.tap(find.byKey(const Key('ship_new')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ship_direction_inbound')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ship_save_draft')));
    await tester.pump(const Duration(seconds: 2));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ship_close')));
    await tester.pumpAndSettle();

    // continue the draft then come back, like the failing test
    await tester.tap(find.byKey(const Key('ship_draft_draft-1')));
    await tester.pumpAndSettle();
    debugPrint('DBG onRequest=${find.byKey(const Key('ship_step_counter')).evaluate().length}');
    await tester.tap(find.byKey(const Key('ship_next')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('ship_close')));
    await tester.pumpAndSettle();
    debugPrint('DBG back home=${find.byKey(const Key('portak_home')).evaluate().length} tile=${find.byKey(const Key('ship_draft_draft-1')).evaluate().length}');
    final tile = find.byKey(const Key('ship_draft_draft-1'));
    final del = find.byKey(const Key('ship_draft_delete_draft-1'));
    debugPrint('DBG tile=${tile.evaluate().length} del=${del.evaluate().length}');
    debugPrint('DBG delRect=${tester.getRect(del)}');
    await tester.ensureVisible(del);
    await tester.pumpAndSettle();
    debugPrint('DBG delRectAfter=${tester.getRect(del)}');
    await tester.tap(del);
    await tester.pump(const Duration(seconds: 2));
    await tester.pumpAndSettle();
    debugPrint('DBG after nodrafts=${find.byKey(const Key('ship_no_drafts')).evaluate().length} tile=${tile.evaluate().length}');
  });
}
