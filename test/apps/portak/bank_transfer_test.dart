import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/wallet/data/mock_wallet_repository.dart';
import 'package:portak_app/apps/portak/wallet/presentation/bank_transfer_page.dart';
import 'package:portak_app/apps/portak/wallet/presentation/wallet_page.dart';
import 'package:portak_app/apps/portak/shipment_request/data/mock_shipment_repository.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/core/theme/theme.dart';

Future<void> _pumpWallet(WidgetTester tester) async {
  await tester.pumpWidget(MaterialApp(
    debugShowCheckedModeBanner: false,
    theme: AppTheme.lightTheme(),
    locale: const Locale('ar'),
    supportedLocales: AppLocalizations.supportedLocales,
    localizationsDelegates: AppLocalizations.localizationsDelegates,
    home: WalletPage(
      wallet: MockWalletRepository(latency: Duration.zero),
      picker: MockDocumentPicker(),
    ),
  ));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('the bank transfer action opens the transfer screen', (
    tester,
  ) async {
    await _pumpWallet(tester);

    await tester.tap(find.byKey(const Key('wallet_transfer')));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('bank_transfer_page')), findsOneWidget);
    expect(find.text('التحويل البنكي'), findsOneWidget);
    expect(find.text('بنك الخرطوم'), findsOneWidget);
    expect(find.text('20184570012'), findsOneWidget);
    expect(find.text('حماية من الدفع المكرر'), findsOneWidget);
    expect(find.text('2,845.00'), findsOneWidget);
    expect(find.text('دولار · QT-2027-0184'), findsOneWidget);
  });

  testWidgets('the amount switches between the dollar and the pound', (
    tester,
  ) async {
    await _pumpWallet(tester);

    await tester.tap(find.byKey(const Key('wallet_transfer')));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('bank_transfer_currency_sdg')));
    await tester.pumpAndSettle();

    expect(find.text('2,845'), findsOneWidget);
    expect(find.text('ج.س · QT-2027-0184'), findsOneWidget);

    await tester.tap(find.byKey(const Key('bank_transfer_currency_usd')));
    await tester.pumpAndSettle();

    expect(find.text('2,845.00'), findsOneWidget);
    expect(find.text('دولار · QT-2027-0184'), findsOneWidget);
  });

  testWidgets('the receipt upload shows the picked file', (tester) async {
    await _pumpWallet(tester);

    await tester.tap(find.byKey(const Key('wallet_transfer')));
    await tester.pumpAndSettle();
    expect(find.text('PDF أو صورة واضحة · حتى 10MB'), findsOneWidget);

    await tester.tap(find.byKey(const Key('bank_transfer_upload')));
    await tester.pumpAndSettle();

    expect(find.text('policy_sample_1.pdf'), findsOneWidget);
  });
}
