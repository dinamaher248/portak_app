import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../wallet/domain/wallet.dart';
import '../domain/tracking.dart';

enum PaymentStep {
  idle,

  /// Showing the exact amount; nothing is taken until the customer approves.
  awaitingApproval,
  paying,
  paid,
  insufficientBalance,
  failed,
}

class ShipmentDetailState extends Equatable {
  const ShipmentDetailState({
    this.shipment,
    this.loading = true,
    this.failed = false,
    this.payment = PaymentStep.idle,
    this.balance,
  });

  final TrackedShipment? shipment;
  final bool loading;
  final bool failed;
  final PaymentStep payment;

  /// The balance shown in the approval step.
  final Money? balance;

  ShipmentDetailState copyWith({
    TrackedShipment? shipment,
    bool? loading,
    bool? failed,
    PaymentStep? payment,
    Money? balance,
  }) =>
      ShipmentDetailState(
        shipment: shipment ?? this.shipment,
        loading: loading ?? this.loading,
        failed: failed ?? this.failed,
        payment: payment ?? this.payment,
        balance: balance ?? this.balance,
      );

  @override
  List<Object?> get props => [shipment, loading, failed, payment, balance];
}

/// One shipment: tracking, the quote decision and paying from the wallet.
///
/// Paying is two steps by design: [requestPayment] only shows the amount;
/// money moves in [approvePayment], which the screen calls only from the
/// customer's explicit approve button.
class ShipmentDetailCubit extends Cubit<ShipmentDetailState> {
  ShipmentDetailCubit(
    this._tracking,
    this._wallet,
    this.shipmentId, {
    String Function(TrackedShipment)? describe,
    DateTime Function()? clock,
  })  : _describe = describe ?? ((s) => s.reference),
        _clock = clock ?? DateTime.now,
        super(const ShipmentDetailState());

  final TrackingRepository _tracking;
  final WalletRepository _wallet;
  final String shipmentId;
  final String Function(TrackedShipment) _describe;
  final DateTime Function() _clock;

  Future<void> load() async {
    emit(state.copyWith(loading: true, failed: false));
    try {
      final shipment = await _tracking.shipment(shipmentId);
      if (isClosed) return;
      emit(state.copyWith(shipment: shipment, loading: false));
    } catch (_) {
      if (isClosed) return;
      emit(state.copyWith(loading: false, failed: true));
    }
  }

  Future<void> decideQuote({required bool accept}) async {
    try {
      final shipment = await _tracking.decideQuote(shipmentId, accept: accept);
      if (isClosed) return;
      emit(state.copyWith(shipment: shipment, failed: false));
    } catch (_) {
      if (isClosed) return;
      emit(state.copyWith(failed: true));
    }
  }

  /// Step 1: show the amount and the balance. Takes nothing.
  Future<void> requestPayment() async {
    final shipment = state.shipment;
    if (shipment == null || !shipment.canPay) return;
    try {
      final balance = await _wallet.balance();
      if (isClosed) return;
      emit(
        state.copyWith(
          payment: PaymentStep.awaitingApproval,
          balance: balance,
          failed: false,
        ),
      );
    } catch (_) {
      if (isClosed) return;
      emit(state.copyWith(payment: PaymentStep.failed));
    }
  }

  /// The customer said no (or closed the dialog). Nothing was taken.
  void cancelPayment() {
    if (state.payment == PaymentStep.awaitingApproval) {
      emit(state.copyWith(payment: PaymentStep.idle));
    }
  }

  /// Step 2: only after the customer's explicit approval.
  Future<void> approvePayment() async {
    final shipment = state.shipment;
    if (state.payment != PaymentStep.awaitingApproval ||
        shipment == null ||
        !shipment.canPay) {
      return;
    }
    emit(state.copyWith(payment: PaymentStep.paying));
    try {
      await _wallet.deduct(
        DeductionApproval.approvedByCustomer(
          requestId: shipment.id,
          amount: shipment.quote!.total,
          description: _describe(shipment),
          approvedAt: _clock(),
        ),
      );
    } on WalletException catch (e) {
      if (isClosed) return;
      emit(
        state.copyWith(
          payment: e.failure == WalletFailure.insufficientBalance
              ? PaymentStep.insufficientBalance
              : PaymentStep.failed,
        ),
      );
      return;
    } catch (_) {
      if (isClosed) return;
      emit(state.copyWith(payment: PaymentStep.failed));
      return;
    }
    // Money is taken. Marking the shipment paid is a separate call.
    try {
      final updated = await _tracking.markPaid(shipment.id);
      if (isClosed) return;
      emit(state.copyWith(shipment: updated, payment: PaymentStep.paid));
    } catch (_) {
      if (isClosed) return;
      emit(state.copyWith(payment: PaymentStep.failed));
    }
  }
}
