import 'api_service.dart';
import '../models/shipment_model.dart';
import '../models/customs_model.dart';

class CustomsService {
  final ApiService _api = ApiService();

  Future<Map<String, dynamic>> getQueue({
    int page = 1,
    int limit = 20,
    String? status,
    String? search,
  }) async {
    final response = await _api.get('/customs/queue', params: {
      'page': page,
      'limit': limit,
      if (status != null) 'status': status,
      if (search != null) 'search': search,
    });
    return response.data;
  }

  Future<Map<String, dynamic>> getStats() async {
    final response = await _api.get('/customs/stats');
    return response.data['data'];
  }

  Future<CustomsOfficer> getAgentProfile() async {
    final response = await _api.get('/customs/agent-profile');
    return CustomsOfficer.fromJson(response.data['data']);
  }

  Future<Shipment> updateStatus(
    String shipmentId,
    String status, {
    String? notes,
    String? holdReason,
    String? location,
  }) async {
    final response = await _api.post('/customs/$shipmentId/update-status', data: {
      'status': status,
      if (notes != null) 'notes': notes,
      if (holdReason != null) 'hold_reason': holdReason,
      if (location != null) 'location': location,
    });
    return Shipment.fromJson(response.data['data']);
  }

  Future<Shipment> enterCosts(
    String shipmentId, {
    required double customsFee,
    required double customsTax,
    double additionalFees = 0,
    String? notes,
  }) async {
    final response = await _api.post('/customs/$shipmentId/costs', data: {
      'customs_fee': customsFee,
      'customs_tax': customsTax,
      'additional_fees': additionalFees,
      if (notes != null) 'customs_notes': notes,
    });
    return Shipment.fromJson(response.data['data']);
  }

  Future<List<Map<String, dynamic>>> getAgentsList() async {
    final response = await _api.get('/customs/agents');
    return List<Map<String, dynamic>>.from(response.data['data']);
  }
}
