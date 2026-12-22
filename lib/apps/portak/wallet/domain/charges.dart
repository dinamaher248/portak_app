import 'package:equatable/equatable.dart';

import 'wallet.dart';

/// One charge the office raised on a shipment: a service, a fee, or duties.
///
/// [status] is the server's word: `proposed`, `approved`, `paid` or `void`.
/// A customer can approve a proposed charge, and pay an approved one.
class Charge extends Equatable {
  const Charge({
    required this.id,
    required this.shipmentId,
    required this.amount,
    required this.status,
    this.service,
    this.descriptionEn,
    this.descriptionAr,
    this.trackingNumber,
    this.payableByMe = false,
  });

  final String id;
  final String shipmentId;
  final Money amount;
  final String status;
  final String? service;
  final String? descriptionEn;
  final String? descriptionAr;
  final String? trackingNumber;

  /// True when this customer is the one who has to pay it.
  final bool payableByMe;

  bool get isProposed => status == 'proposed';
  bool get isApproved => status == 'approved';
  bool get isPaid => status == 'paid';

  /// A proposed charge is approved first, then paid.
  bool get canApprove => payableByMe && isProposed;
  bool get canPay => payableByMe && isApproved;

  String? description(String languageCode) =>
      languageCode == 'ar' ? (descriptionAr ?? descriptionEn) : (descriptionEn ?? descriptionAr);

  @override
  List<Object?> get props => [
        id,
        shipmentId,
        amount,
        status,
        service,
        descriptionEn,
        descriptionAr,
        trackingNumber,
        payableByMe,
      ];
}

/// A request to take money from the wallet. It is not a payment: nothing
/// moves until the customer approves this exact request with a code.
class DeductionRequest extends Equatable {
  const DeductionRequest({
    required this.id,
    required this.amount,
    required this.payloadHash,
    required this.status,
    this.purpose,
    this.subjectId,
    this.expiresAt,
  });

  final String id;
  final Money amount;

  /// Binds an approval to this exact amount and subject. The server refuses
  /// an approval whose hash no longer matches.
  final String payloadHash;
  final String status;
  final String? purpose;
  final String? subjectId;
  final DateTime? expiresAt;

  bool get isPending => status == 'pending';

  @override
  List<Object?> get props =>
      [id, amount, payloadHash, status, purpose, subjectId, expiresAt];
}

/// What the server answered after an approval went through.
class PaymentOutcome extends Equatable {
  const PaymentOutcome({
    required this.requestId,
    required this.balance,
    required this.replayed,
    this.chargeId,
  });

  final String requestId;
  final Money balance;

  /// True when the same approval was sent twice and the server kept the
  /// first result.
  final bool replayed;
  final String? chargeId;

  @override
  List<Object?> get props => [requestId, balance, replayed, chargeId];
}

enum ChargePaymentFailure {
  /// Not enough money in the wallet (402). Nothing was taken.
  insufficientFunds,

  /// The wallet is frozen (423).
  walletFrozen,

  /// The request expired before it was approved (409).
  expired,

  /// This approval was already used (409).
  alreadyUsed,

  /// The amount or subject changed under the customer (409).
  changed,

  notFound,
  offline,
  serverError,
}

class ChargePaymentException implements Exception {
  const ChargePaymentException(this.failure, {this.code});

  final ChargePaymentFailure failure;

  /// The server's machine code, when there was one.
  final String? code;

  @override
  String toString() => 'ChargePaymentException($failure${code == null ? '' : ' $code'})';
}

/// The money path of the customer app, in the order the server allows:
/// approve the charge, start a payment (which creates a deduction request),
/// ask for a code, then approve with that code and the request's hash.
///
/// Every call here changes something on the server; the last one is the only
/// one that moves money, and it is idempotent per [idempotencyKey].
abstract interface class ChargePaymentRepository {
  Future<List<Charge>> charges({String? shipmentId});

  Future<Charge> approveCharge(String chargeId);

  /// Creates (or reuses) the pending deduction request for a charge.
  Future<DeductionRequest> startPayment(String chargeId);

  Future<DeductionRequest> deductionRequest(String requestId);

  /// Sends the approval code to the customer's phone.
  Future<void> sendCode(String requestId);

  Future<PaymentOutcome> approveWithCode({
    required DeductionRequest request,
    required String code,
    required String idempotencyKey,
  });

  Future<DeductionRequest> reject(String requestId);
}
