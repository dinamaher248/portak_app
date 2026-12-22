import '../../../../core/api/api.dart';
import '../domain/wallet.dart';

/// The customer wallet against the Laravel API: the balance and the ledger.
///
/// [deduct] is not implemented here on purpose. This API never lets the app
/// take money directly: a payment is a charge, then a deduction request the
/// customer approves with a code. That path is
/// [ChargePaymentRepository]; this class only reads.
class ApiWalletRepository implements WalletRepository {
  ApiWalletRepository(this._client, {this.currency});

  final ApiClient _client;

  /// Which wallet to read when the person holds more than one.
  final String? currency;

  @override
  Future<Money> balance() async {
    final data = asJsonMap(
      await _guard(() => _client.getObject('/customer/wallet')),
    );
    final accounts = asJsonMapList(data['accounts']);
    if (accounts.isEmpty) {
      throw const WalletException(WalletFailure.serverError);
    }
    final account = _pick(accounts);
    return Money(
      asInt(account['balance_minor']) ?? 0,
      currency: asString(account['currency']) ?? sampleCurrency,
    );
  }

  @override
  Future<List<WalletTransaction>> transactions() async {
    final data = asJsonMap(
      await _guard(
        () => _client.getObject(
          '/customer/wallet/ledger',
          query: currency == null
              ? null
              : <String, String>{'currency': currency!},
        ),
      ),
    );
    return <WalletTransaction>[
      for (final entry in asJsonMapList(data['entries'])) _entry(entry),
    ];
  }

  @override
  Future<WalletTransaction> deduct(DeductionApproval approval) async {
    throw UnsupportedError(
      'The API takes money only through a deduction request the customer '
      'approves with a code; use ChargePaymentRepository.',
    );
  }

  Map<String, Object?> _pick(List<Map<String, Object?>> accounts) {
    final wanted = currency;
    if (wanted != null) {
      for (final account in accounts) {
        if (asString(account['currency']) == wanted) return account;
      }
    }
    return accounts.first;
  }

  WalletTransaction _entry(Map<String, Object?> entry) {
    final minor = asInt(entry['amount_minor']) ?? 0;
    final direction = asString(entry['direction']) ?? 'credit';
    final signed = direction == 'debit' ? -minor : minor;
    final kind = asString(entry['kind']) ?? 'entry';
    final reference = asString(entry['reference_type']);
    return WalletTransaction(
      id: asInt(entry['id'])?.toString() ?? '',
      amount: Money(
        signed,
        currency: asString(entry['currency']) ?? sampleCurrency,
      ),
      description: reference == null ? kind : '$kind ($reference)',
      at: asDate(entry['created_at']) ?? DateTime.fromMillisecondsSinceEpoch(0),
    );
  }

  Future<Object?> _guard(Future<Object?> Function() call) async {
    try {
      return await call();
    } on ApiException {
      throw const WalletException(WalletFailure.serverError);
    } on ApiTransportException catch (error) {
      throw WalletException(
        error.failure == ApiTransportFailure.offline
            ? WalletFailure.offline
            : WalletFailure.serverError,
      );
    }
  }
}
