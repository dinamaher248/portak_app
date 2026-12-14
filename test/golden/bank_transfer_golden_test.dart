import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/shipment_request/data/mock_shipment_repository.dart';
import 'package:portak_app/apps/portak/wallet/presentation/bank_transfer_page.dart';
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
    testWidgets('bank transfer golden $lang', (tester) async {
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
        home: BankTransferPage(picker: MockDocumentPicker()),
      ));
      await tester.pumpAndSettle();
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('bank_transfer_$lang.png'),
      );

      await tester.tap(find.byKey(const Key('bank_transfer_currency_sdg')));
      await tester.pumpAndSettle();
      await expectLater(
        find.byType(MaterialApp),
        matchesGoldenFile('bank_transfer_sdg_$lang.png'),
      );
    });
  }
}
