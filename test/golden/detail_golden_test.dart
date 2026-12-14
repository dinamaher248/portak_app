import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/tracking/data/mock_tracking_repository.dart';
import 'package:portak_app/apps/portak/tracking/presentation/shipment_detail_page.dart';
import 'package:portak_app/apps/portak/wallet/data/mock_wallet_repository.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/core/theme/theme.dart';

Future<void> _loadFonts() async {
  final loader = FontLoader('Alexandria');
  for (final f in ['Regular', 'Medium', 'SemiBold', 'Bold', 'ExtraBold']) {
    loader.addFont(Future.value(ByteData.view(
        File('assets/fonts/Alexandria-$f.ttf').readAsBytesSync().buffer)));
  }
  await loader.load();
  final mono = FontLoader('DM Mono');
  for (final f in ['Regular', 'Medium']) {
    mono.addFont(Future.value(ByteData.view(
        File('assets/fonts/DMMono-$f.ttf').readAsBytesSync().buffer)));
  }
  await mono.load();
  final icons = FontLoader('MaterialIcons');
  icons.addFont(Future.value(ByteData.view(
      File('/tmp/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf')
          .readAsBytesSync()
          .buffer)));
  await icons.load();
}

void main() {
  for (final lang in ['ar', 'en']) {
    testWidgets('detail golden $lang', (tester) async {
      await _loadFonts();
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: AppTheme.lightTheme(),
        locale: Locale(lang),
        supportedLocales: AppLocalizations.supportedLocales,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        home: ShipmentDetailPage(
          shipmentId: 'ship-1001',
          tracking: MockTrackingRepository(latency: Duration.zero),
          wallet: MockWalletRepository(latency: Duration.zero),
        ),
      ));
      await tester.pumpAndSettle();
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('detail_$lang.png'),
      );
    });
  }
}
