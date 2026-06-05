import 'api_service.dart';
import '../models/shipment_model.dart';

class ShipmentService {
  final ApiService _api = ApiService();

  Future<PaginatedShipments> getShipments({
    int page = 1,
    int limit = 20,
    String? status,
    String? search,
  }) async {
    final response = await _api.get('/shipments', params: {
      'page': page,
      'limit': limit,
      if (status != null) 'status': status,
      if (search != null) 'search': search,
    });
    return PaginatedShipments.fromJson(response.data);
  }

  Future<ShipmentDetail> getShipmentById(String id) async {
    final response = await _api.get('/shipments/$id');
    return ShipmentDetail.fromJson(response.data['data']);
  }

  Future<Shipment> createShipment({
    required String name,
    required String category,
    required String description,
    required double weight,
    required String sourcePort,
    required String destination,
    String deliveryOption = 'standard',
    String? notes,
    String? dimensions,
    int quantity = 1,
  }) async {
    final response = await _api.post('/shipments', data: {
      'name': name,
      'category': category,
      'description': description,
      'weight': weight,
      'source_port': sourcePort,
      'destination': destination,
      'delivery_option': deliveryOption,
      if (notes != null) 'notes': notes,
      if (dimensions != null) 'dimensions': dimensions,
      'quantity': quantity,
    });
    return Shipment.fromJson(response.data['data']);
  }

  Future<Shipment> updateStatus(String id, String status,
      {String? notes, String? location, String? holdReason}) async {
    final response = await _api.patch('/shipments/$id/status', data: {
      'status': status,
      if (notes != null) 'notes': notes,
      if (location != null) 'location': location,
      if (holdReason != null) 'hold_reason': holdReason,
    });
    return Shipment.fromJson(response.data['data']);
  }

  Future<List<TrackingEvent>> getTracking(String shipmentId) async {
    final response = await _api.get('/shipments/$shipmentId/tracking');
    return (response.data['data'] as List)
        .map((e) => TrackingEvent.fromJson(e))
        .toList();
  }

  Future<Shipment> assignShipment(String id,
      {String? driverId, String? customsAgentId, String? warehouseId}) async {
    final response = await _api.patch('/shipments/$id/assign', data: {
      if (driverId != null) 'driver_id': driverId,
      if (customsAgentId != null) 'customs_agent_id': customsAgentId,
      if (warehouseId != null) 'warehouse_id': warehouseId,
    });
    return Shipment.fromJson(response.data['data']);
  }
}

class PaginatedShipments {
  final List<Shipment> data;
  final PaginationMeta pagination;

  PaginatedShipments({required this.data, required this.pagination});

  factory PaginatedShipments.fromJson(Map<String, dynamic> json) =>
      PaginatedShipments(
        data: (json['data'] as List).map((e) => Shipment.fromJson(e)).toList(),
        pagination: PaginationMeta.fromJson(json['pagination'] ?? {}),
      );
}

class PaginationMeta {
  final int total;
  final int page;
  final int limit;
  final int pages;

  PaginationMeta(
      {required this.total,
      required this.page,
      required this.limit,
      required this.pages});

  factory PaginationMeta.fromJson(Map<String, dynamic> json) => PaginationMeta(
        total: json['total'] ?? 0,
        page: json['page'] ?? 1,
        limit: json['limit'] ?? 20,
        pages: json['pages'] ?? 0,
      );
}
