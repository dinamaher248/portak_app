import '../../../../core/api/api.dart';
import '../domain/charges.dart';
import '../domain/wallet.dart';

/// The customer money path against the Laravel API.
///
/// Nothing here decides an amount: every number comes from the server, and
/// the approval is bound to the request's `payload_hash`.
class ApiChargePaymentRepository implements ChargePaymentRepository {
  ApiChargePaymentRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<Charge>> charges({String? shipmentId}) async {
    final data = asJsonMap(
      await _guard(
        () => _client.getObject(
          '/customer/charges',
          query: shipmentId == null
              ? null
              : <String, String>{'shipment_id': shipmentId},
        ),
      ),
    );
    return <Charge>[
      for (final item in asJsonMapList(data['charges'])) _charge(item),
    ];
  }

  @override
  Future<Charge> approveCharge(String chargeId) async {
    final data = asJsonMap(
      await _guard(() => _client.postObject('/customer/charges/$chargeId/approve')),
    );
    return _charge(data);
  }

  @override
  Future<DeductionRequest> startPayment(String chargeId) async {
    final data = asJsonMap(
      await _guard(() => _client.postObject('/customer/charges/$chargeId/pay')),
    );
    return _request(data);
  }

  @override
  Future<DeductionRequest> deductionRequest(String requestId) async {
    final data = asJsonMap(
      await _guard(
        () => _client.getObject('/customer/wallet/deduction-requests/$requestId'),
      ),
    );
    return _request(data);
  }

  @override
  Future<void> sendCode(String requestId) async {
    await _guard(
      () => _client.send('POST', '/customer/wallet/deduction-requests/$requestId/otp'),
    );
  }

  @override
  Future<PaymentOutcome> approveWithCode({
    required DeductionRequest request,
    required String code,
    required String idempotencyKey,
  }) async {
    final raw = await _guard(
      () => _client.send(
        'POST',
        '/customer/wallet/deduction-requests/${request.id}/approve',
        body: <String, Object?>{
          'auth': <String, Object?>{'method': 'otp', 'code': code},
          'payload_hash': request.payloadHash,
        },
        idempotencyKey: idempotencyKey,
      ),
    );
    final map = asJsonMap(raw);
    final balanceMinor = asInt(map['balance_minor']) ?? 0;
    final currency = asString(asJsonMap(map['request'])['currency']) ??
        request.amount.currency;
    return PaymentOutcome(
      requestId: request.id,
      balance: Money(balanceMinor, currency: currency),
      replayed: asBool(map['replayed']),
      chargeId: asString(asJsonMap(map['charge'])['id']),
    );
  }

  @override
  Future<DeductionRequest> reject(String requestId) async {
    final data = asJsonMap(
      await _guard(
        () => _client.postObject(
          '/customer/wallet/deduction-requests/$requestId/reject',
        ),
      ),
    );
    return _request(data);
  }

  Future<Object?> _guard(Future<Object?> Function() call) async {
    try {
      return await call();
    } on ApiException catch (error) {
      throw ChargePaymentException(_failureFor(error), code: error.code);
    } on ApiTransportException catch (error) {
      throw ChargePaymentException(
        error.failure == ApiTransportFailure.offline
            ? ChargePaymentFailure.offline
            : ChargePaymentFailure.serverError,
      );
    }
  }

  ChargePaymentFailure _failureFor(ApiException error) {
    if (error.isInsufficientFunds) return ChargePaymentFailure.insufficientFunds;
    if (error.isWalletFrozen) return ChargePaymentFailure.walletFrozen;
    if (error.hasCode('approval_expired') || error.hasCode('quote_expired')) {
      return ChargePaymentFailure.expired;
    }
    if (error.hasCode('approval_already_used')) {
      return ChargePaymentFailure.alreadyUsed;
    }
    if (error.hasCode('payload_changed')) return ChargePaymentFailure.changed;
    if (error.isNotFound) return ChargePaymentFailure.notFound;
    return ChargePaymentFailure.serverError;
  }

  Charge _charge(Map<String, Object?> map) => Charge(
        id: asString(map['id']) ?? '',
        shipmentId: asString(map['shipment_id']) ?? '',
        amount: _money(map['amount_minor'], map['currency']),
        status: asString(map['status']) ?? 'proposed',
        service: asString(map['service']),
        descriptionEn: asString(asJsonMap(map['description'])['en']),
        descriptionAr: asString(asJsonMap(map['description'])['ar']),
        trackingNumber: asString(map['tracking_number']),
        payableByMe: asBool(map['payable_by_me']),
      );

  DeductionRequest _request(Map<String, Object?> map) => DeductionRequest(
        id: asString(map['id']) ?? '',
        amount: _money(map['amount_minor'], map['currency']),
        payloadHash: asString(map['payload_hash']) ?? '',
        status: asString(map['status']) ?? 'pending',
        purpose: asString(map['purpose']),
        subjectId: asString(map['subject_id']),
        expiresAt: asDate(map['expires_at']),
      );

  Money _money(Object? minor, Object? currency) => Money(
        asInt(minor) ?? 0,
        currency: asString(currency) ?? sampleCurrency,
      );
}
