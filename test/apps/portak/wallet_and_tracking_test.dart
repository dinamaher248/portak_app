import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/tracking/data/mock_tracking_repository.dart';
import 'package:portak_app/apps/portak/tracking/domain/tracking.dart';
import 'package:portak_app/apps/portak/tracking/presentation/shipment_detail_cubit.dart';
import 'package:portak_app/apps/portak/wallet/data/mock_wallet_repository.dart';
import 'package:portak_app/apps/portak/wallet/domain/wallet.dart';

DeductionApproval _approval(int minor) => DeductionApproval.approvedByCustomer(
      requestId: 'x',
      amount: Money(minor),
      description: 'test',
      approvedAt: DateTime(2026),
    );

void main() {
  group('Money', () {
    test('formats minor units', () {
      expect(const Money(32000).display, '320.00 $sampleCurrency');
      expect(const Money(5).display, '0.05 $sampleCurrency');
      expect(const Money(-250).display, '-2.50 $sampleCurrency');
    });
    test('adds and subtracts', () {
      expect(const Money(100) + const Money(50), const Money(150));
      expect(const Money(100) - const Money(150), const Money(-50));
    });
  });

  group('wallet', () {
    late MockWalletRepository wallet;
    setUp(() => wallet = MockWalletRepository(latency: Duration.zero));

    test('a deduction lowers the balance and is listed, newest first', () async {
      await wallet.deduct(_approval(10000));
      await wallet.deduct(_approval(5000));
      expect(await wallet.balance(), const Money(35000));
      final list = await wallet.transactions();
      expect(list.length, 2);
      expect(list.first.amount, const Money(-5000));
    });

    test('a deduction above the balance takes nothing', () async {
      await expectLater(
        wallet.deduct(_approval(60000)),
        throwsA(
          isA<WalletException>().having(
            (e) => e.failure,
            'failure',
            WalletFailure.insufficientBalance,
          ),
        ),
      );
      expect(await wallet.balance(), const Money(50000));
      expect(await wallet.transactions(), isEmpty);
    });

    test('a zero deduction is refused', () async {
      await expectLater(wallet.deduct(_approval(0)), throwsA(isA<WalletException>()));
    });
  });

  group('quote', () {
    test('the total is the sum of the lines', () async {
      final tracking = MockTrackingRepository(latency: Duration.zero);
      final s = await tracking.shipment('ship-1001');
      expect(s.quote!.total, const Money(32000));
    });

    test('a quote is decided once', () async {
      final tracking = MockTrackingRepository(latency: Duration.zero);
      final accepted = await tracking.decideQuote('ship-1002', accept: true);
      expect(accepted.quote!.decision, QuoteDecision.accepted);
      final again = await tracking.decideQuote('ship-1002', accept: false);
      expect(again.quote!.decision, QuoteDecision.accepted);
    });

    test('only an accepted, unpaid quote can be paid', () async {
      final tracking = MockTrackingRepository(latency: Duration.zero);
      expect((await tracking.shipment('ship-1002')).canPay, isFalse);
      expect((await tracking.shipment('ship-1001')).canPay, isTrue);
      expect((await tracking.shipment('ship-1003')).canPay, isFalse);
    });
  });

  group('payment needs approval', () {
    late MockTrackingRepository tracking;
    late MockWalletRepository wallet;

    ShipmentDetailCubit cubit(String id) => ShipmentDetailCubit(
          tracking,
          wallet,
          id,
          clock: () => DateTime(2026),
        );

    setUp(() {
      tracking = MockTrackingRepository(latency: Duration.zero);
      wallet = MockWalletRepository(latency: Duration.zero);
    });

    test('requesting shows the amount and takes nothing', () async {
      final c = cubit('ship-1001');
      await c.load();
      await c.requestPayment();
      expect(c.state.payment, PaymentStep.awaitingApproval);
      expect(c.state.balance, const Money(50000));
      expect(await wallet.balance(), const Money(50000));
      expect(await wallet.transactions(), isEmpty);
      await c.close();
    });

    test('cancelling takes nothing', () async {
      final c = cubit('ship-1001');
      await c.load();
      await c.requestPayment();
      c.cancelPayment();
      expect(c.state.payment, PaymentStep.idle);
      expect(await wallet.balance(), const Money(50000));
      await c.close();
    });

    test('approving without a request takes nothing', () async {
      final c = cubit('ship-1001');
      await c.load();
      await c.approvePayment();
      expect(await wallet.balance(), const Money(50000));
      expect(c.state.payment, PaymentStep.idle);
      await c.close();
    });

    test('approving after the request takes the quoted total once', () async {
      final c = cubit('ship-1001');
      await c.load();
      await c.requestPayment();
      await c.approvePayment();
      expect(c.state.payment, PaymentStep.paid);
      expect(c.state.shipment!.paid, isTrue);
      expect(await wallet.balance(), const Money(18000));
      expect((await wallet.transactions()).single.amount, const Money(-32000));
      // A second approval does nothing.
      await c.approvePayment();
      expect(await wallet.balance(), const Money(18000));
      await c.close();
    });

    test('an unaccepted quote cannot be paid', () async {
      final c = cubit('ship-1002');
      await c.load();
      await c.requestPayment();
      expect(c.state.payment, PaymentStep.idle);
      await c.close();
    });

    test('too little balance: nothing is taken and the shipment stays unpaid',
        () async {
      final c = cubit('ship-1002');
      await c.load();
      await c.decideQuote(accept: true);
      await c.requestPayment();
      await c.approvePayment();
      expect(c.state.payment, PaymentStep.insufficientBalance);
      expect(c.state.shipment!.paid, isFalse);
      expect(await wallet.balance(), const Money(50000));
      await c.close();
    });

    test('a wallet failure takes nothing and shows a failure', () async {
      final c = cubit('ship-1001');
      await c.load();
      await c.requestPayment();
      wallet.forcedFailure = WalletFailure.serverError;
      await c.approvePayment();
      expect(c.state.payment, PaymentStep.failed);
      expect(c.state.shipment!.paid, isFalse);
      await c.close();
    });
  });
}
