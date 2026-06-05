class Wallet {
  final String id;
  final String userId;
  final double balance;
  final double totalDeposited;
  final double totalWithdrawn;
  final String currency; // SDG, USD, etc.
  final DateTime lastUpdated;
  final List<Transaction> transactions;

  Wallet({
    required this.id,
    required this.userId,
    required this.balance,
    required this.totalDeposited,
    required this.totalWithdrawn,
    required this.currency,
    required this.lastUpdated,
    required this.transactions,
  });

  factory Wallet.fromJson(Map<String, dynamic> json) {
    return Wallet(
      id: json['id'] ?? '',
      userId: json['user_id'] ?? '',
      balance: (json['balance'] ?? 0).toDouble(),
      totalDeposited: (json['total_deposited'] ?? 0).toDouble(),
      totalWithdrawn: (json['total_withdrawn'] ?? 0).toDouble(),
      currency: json['currency'] ?? 'SDG',
      lastUpdated: DateTime.parse(json['last_updated'] ?? DateTime.now().toString()),
      transactions: List<Transaction>.from(
        (json['transactions'] as List?)?.map((t) => Transaction.fromJson(t)) ?? [],
      ),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'user_id': userId,
      'balance': balance,
      'total_deposited': totalDeposited,
      'total_withdrawn': totalWithdrawn,
      'currency': currency,
      'last_updated': lastUpdated.toIso8601String(),
      'transactions': transactions.map((t) => t.toJson()).toList(),
    };
  }
}

class Transaction {
  final String id;
  final String walletId;
  final double amount;
  final String type; // deposit, withdrawal, payment, refund
  final String status; // pending, completed, failed
  final String? description;
  final DateTime createdAt;
  final DateTime? completedAt;
  final String? paymentMethod;
  final String? referenceNumber;
  final Map<String, dynamic>? metadata;

  Transaction({
    required this.id,
    required this.walletId,
    required this.amount,
    required this.type,
    required this.status,
    this.description,
    required this.createdAt,
    this.completedAt,
    this.paymentMethod,
    this.referenceNumber,
    this.metadata,
  });

  factory Transaction.fromJson(Map<String, dynamic> json) {
    return Transaction(
      id: json['id'] ?? '',
      walletId: json['wallet_id'] ?? '',
      amount: (json['amount'] ?? 0).toDouble(),
      type: json['type'] ?? 'payment',
      status: json['status'] ?? 'pending',
      description: json['description'],
      createdAt: DateTime.parse(json['created_at'] ?? DateTime.now().toString()),
      completedAt: json['completed_at'] != null
          ? DateTime.parse(json['completed_at'])
          : null,
      paymentMethod: json['payment_method'],
      referenceNumber: json['reference_number'],
      metadata: json['metadata'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'wallet_id': walletId,
      'amount': amount,
      'type': type,
      'status': status,
      'description': description,
      'created_at': createdAt.toIso8601String(),
      'completed_at': completedAt?.toIso8601String(),
      'payment_method': paymentMethod,
      'reference_number': referenceNumber,
      'metadata': metadata,
    };
  }
}
