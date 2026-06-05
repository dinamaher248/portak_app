class Wallet {
  final String id;
  final String userId;
  final double balance;
  final String currency;
  final bool isActive;
  final DateTime createdAt;
  final String? userName;
  final String? userPhone;

  Wallet({
    required this.id,
    required this.userId,
    required this.balance,
    this.currency = 'SDG',
    this.isActive = true,
    required this.createdAt,
    this.userName,
    this.userPhone,
  });

  factory Wallet.fromJson(Map<String, dynamic> json) => Wallet(
        id: json['id'] ?? '',
        userId: json['user_id'] ?? '',
        balance: (json['balance'] ?? 0).toDouble(),
        currency: json['currency'] ?? 'SDG',
        isActive: json['is_active'] ?? true,
        createdAt: DateTime.tryParse(json['created_at'] ?? '') ?? DateTime.now(),
        userName: json['user_name'],
        userPhone: json['user_phone'],
      );

  Map<String, dynamic> toJson() => {
        'id': id, 'user_id': userId, 'balance': balance,
        'currency': currency, 'is_active': isActive,
      };

  String get formattedBalance => '${currency} ${balance.toStringAsFixed(2)}';
}

class Transaction {
  final String id;
  final String walletId;
  final String? shipmentId;
  final String type;
  final double amount;
  final double? balanceAfter;
  final String status;
  final String? description;
  final String? reference;
  final String? trackingNumber;
  final DateTime createdAt;

  Transaction({
    required this.id,
    required this.walletId,
    this.shipmentId,
    required this.type,
    required this.amount,
    this.balanceAfter,
    this.status = 'completed',
    this.description,
    this.reference,
    this.trackingNumber,
    required this.createdAt,
  });

  factory Transaction.fromJson(Map<String, dynamic> json) => Transaction(
        id: json['id'] ?? '',
        walletId: json['wallet_id'] ?? '',
        shipmentId: json['shipment_id'],
        type: json['type'] ?? 'payment',
        amount: (json['amount'] ?? 0).toDouble(),
        balanceAfter: json['balance_after'] != null ? (json['balance_after']).toDouble() : null,
        status: json['status'] ?? 'completed',
        description: json['description'],
        reference: json['reference'],
        trackingNumber: json['tracking_number'],
        createdAt: DateTime.tryParse(json['created_at'] ?? '') ?? DateTime.now(),
      );

  Map<String, dynamic> toJson() => {
        'id': id, 'wallet_id': walletId, 'type': type,
        'amount': amount, 'status': status, 'description': description,
      };

  bool get isCredit => type == 'deposit' || type == 'refund';
  bool get isDebit => type == 'payment' || type == 'withdrawal';
}
