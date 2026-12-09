import 'package:equatable/equatable.dart';

/// OPEN: the currency of prices and the wallet is not decided. Until it is,
/// this sample code is used everywhere, in this one place.
const String sampleCurrency = 'USD';

/// An amount in minor units (cents), so there is no rounding error.
class Money extends Equatable implements Comparable<Money> {
  const Money(this.minor, {this.currency = sampleCurrency});

  final int minor;
  final String currency;

  Money operator +(Money other) => Money(minor + other.minor, currency: currency);
  Money operator -(Money other) => Money(minor - other.minor, currency: currency);

  bool operator >(Money other) => minor > other.minor;

  bool get isNegative => minor < 0;

  /// "320.00 USD". Always read left to right.
  String get display {
    final sign = minor < 0 ? '-' : '';
    final abs = minor.abs();
    final whole = abs ~/ 100;
    final cents = (abs % 100).toString().padLeft(2, '0');
    return '$sign$whole.$cents $currency';
  }

  @override
  int compareTo(Money other) => minor.compareTo(other.minor);

  @override
  List<Object?> get props => [minor, currency];
}

enum WalletFailure { insufficientBalance, offline, serverError }

class WalletException implements Exception {
  const WalletException(this.failure);

  final WalletFailure failure;
}

class WalletTransaction extends Equatable {
  const WalletTransaction({
    required this.id,
    required this.amount,
    required this.description,
    required this.at,
  });

  final String id;

  /// Negative for a deduction.
  final Money amount;
  final String description;
  final DateTime at;

  @override
  List<Object?> get props => [id, amount, description, at];
}

/// Proof that the customer approved ONE deduction. Only the approval step
/// creates it, and a wallet deducts only against one: there is no other way
/// to take money.
class DeductionApproval extends Equatable {
  const DeductionApproval.approvedByCustomer({
    required this.requestId,
    required this.amount,
    required this.description,
    required this.approvedAt,
  });

  /// Which request was approved (for a shipment payment: the shipment id).
  final String requestId;
  final Money amount;
  final String description;
  final DateTime approvedAt;

  @override
  List<Object?> get props => [requestId, amount, description, approvedAt];
}

abstract interface class WalletRepository {
  Future<Money> balance();

  /// Newest first.
  Future<List<WalletTransaction>> transactions();

  /// Takes the approved amount. Throws [WalletException] when the balance is
  /// too low; then nothing is taken.
  Future<WalletTransaction> deduct(DeductionApproval approval);
}
