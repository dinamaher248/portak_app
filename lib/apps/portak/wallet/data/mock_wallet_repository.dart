import '../domain/wallet.dart';

/// In-memory wallet with a sample balance. Nothing is saved after closing.
class MockWalletRepository implements WalletRepository {
  MockWalletRepository({
    this.latency = const Duration(milliseconds: 300),
    int startingMinor = 50000,
    DateTime Function()? clock,
  })  : _balance = Money(startingMinor),
        _clock = clock ?? DateTime.now;

  final Duration latency;
  final DateTime Function() _clock;
  Money _balance;
  int _nextId = 1;
  final List<WalletTransaction> _transactions = [];

  /// Set to make the next calls fail.
  WalletFailure? forcedFailure;

  Future<void> _wait() async {
    await Future<void>.delayed(latency);
    final failure = forcedFailure;
    if (failure != null) throw WalletException(failure);
  }

  @override
  Future<Money> balance() async {
    await _wait();
    return _balance;
  }

  @override
  Future<List<WalletTransaction>> transactions() async {
    await _wait();
    return _transactions.reversed.toList();
  }

  @override
  Future<WalletTransaction> deduct(DeductionApproval approval) async {
    await _wait();
    if (approval.amount.minor <= 0 || approval.amount > _balance) {
      throw const WalletException(WalletFailure.insufficientBalance);
    }
    _balance = _balance - approval.amount;
    final transaction = WalletTransaction(
      id: 'txn-${_nextId++}',
      amount: Money(-approval.amount.minor, currency: approval.amount.currency),
      description: approval.description,
      at: _clock(),
    );
    _transactions.add(transaction);
    return transaction;
  }
}
