import 'package:flutter/foundation.dart';
import '../models/wallet_model.dart';
import '../services/wallet_service.dart';

class WalletProvider extends ChangeNotifier {
  final WalletService _service = WalletService();

  Wallet? _wallet;
  List<Transaction> _transactions = [];
  bool _loading = false;
  String? _error;
  int _totalTransactions = 0;

  Wallet? get wallet => _wallet;
  List<Transaction> get transactions => _transactions;
  bool get loading => _loading;
  String? get error => _error;
  double get balance => _wallet?.balance ?? 0;

  Future<void> loadWallet() async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      _wallet = await _service.getWallet();
    } catch (e) {
      _error = e.toString();
    }
    _loading = false;
    notifyListeners();
  }

  Future<void> loadTransactions({int page = 1}) async {
    _loading = true;
    notifyListeners();
    try {
      final result = await _service.getTransactions(page: page);
      if (page == 1) {
        _transactions = (result['data'] as List).map((e) => Transaction.fromJson(e)).toList();
      } else {
        _transactions.addAll((result['data'] as List).map((e) => Transaction.fromJson(e)));
      }
      _totalTransactions = result['pagination']?['total'] ?? 0;
    } catch (e) {
      _error = e.toString();
    }
    _loading = false;
    notifyListeners();
  }

  Future<bool> deposit(double amount, {String? description}) async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      final result = await _service.deposit(amount, description: description);
      if (_wallet != null) {
        _wallet = Wallet(
          id: _wallet!.id,
          userId: _wallet!.userId,
          balance: result['data']['balance'],
          currency: _wallet!.currency,
          isActive: _wallet!.isActive,
          createdAt: _wallet!.createdAt,
        );
      }
      await loadTransactions();
      _loading = false;
      notifyListeners();
      return true;
    } catch (e) {
      _error = e.toString();
      _loading = false;
      notifyListeners();
      return false;
    }
  }

  Future<bool> payShipment(String shipmentId) async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      final result = await _service.payShipment(shipmentId);
      if (_wallet != null) {
        _wallet = Wallet(
          id: _wallet!.id, userId: _wallet!.userId,
          balance: result['data']['balance'], currency: _wallet!.currency,
          isActive: _wallet!.isActive, createdAt: _wallet!.createdAt,
        );
      }
      await loadTransactions();
      _loading = false;
      notifyListeners();
      return true;
    } catch (e) {
      _error = e.toString();
      _loading = false;
      notifyListeners();
      return false;
    }
  }
}
