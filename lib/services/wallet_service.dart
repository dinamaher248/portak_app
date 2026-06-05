import 'api_service.dart';
import '../models/wallet_model.dart';

class WalletService {
  final ApiService _api = ApiService();

  Future<Wallet> getWallet() async {
    final response = await _api.get('/wallet');
    return Wallet.fromJson(response.data['data']);
  }

  Future<Map<String, dynamic>> getTransactions({int page = 1, int limit = 20}) async {
    final response = await _api.get('/wallet/transactions', params: {'page': page, 'limit': limit});
    return response.data;
  }

  Future<Map<String, dynamic>> deposit(double amount, {String? description}) async {
    final response = await _api.post('/wallet/deposit', data: {
      'amount': amount,
      if (description != null) 'description': description,
    });
    return response.data;
  }

  Future<Map<String, dynamic>> payShipment(String shipmentId) async {
    final response = await _api.post('/wallet/pay-shipment', data: {'shipment_id': shipmentId});
    return response.data;
  }

  Future<List<Wallet>> getAllWallets({int page = 1}) async {
    final response = await _api.get('/wallet/all', params: {'page': page});
    return (response.data['data'] as List).map((e) => Wallet.fromJson(e)).toList();
  }
}
