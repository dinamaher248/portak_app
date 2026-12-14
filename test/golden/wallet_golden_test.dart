import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/wallet/data/mock_wallet_repository.dart';
import 'package:portak_app/apps/portak/wallet/presentation/wallet_page.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/apps/portak/wallet/domain/wallet.dart';
import 'package:portak_app/core/theme/theme.dart';

Future<MockWalletRepository> _seeded() async {
  final repo = MockWalletRepository(
    latency: Duration.zero,
    startingMinor: 12480000,
    clock: () => DateTime(2026, 12, 12, 10),
  );
  for (final e in [
    (const Money(1850000), 'Shipment PTK-1847'),
    (const Money(420000), 'Customs clearance'),
  ]) {
    await repo.deduct(DeductionApproval.approvedByCustomer(
      requestId: 'r',
      amount: e.$1,
      description: e.$2,
      approvedAt: DateTime(2026, 12, 10),
    ));
  }
  return repo;
}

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
    testWidgets('wallet golden $lang', (tester) async {
      await _loadFonts();
      late MockWalletRepository repo;
      await tester.runAsync(() async {
        repo = await _seeded();
      });
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: AppTheme.lightTheme(),
        locale: Locale(lang),
        supportedLocales: AppLocalizations.supportedLocales,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        home: WalletPage(wallet: repo),
      ));
      await tester.pumpAndSettle();
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('wallet_$lang.png'),
      );
    });
  }
}
