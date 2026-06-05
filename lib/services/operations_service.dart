import 'api_service.dart';

class OperationsService {
  final ApiService _api = ApiService();

  Future<Map<String, dynamic>> getDashboardStats() async {
    final response = await _api.get('/operations/dashboard');
    return response.data['data'];
  }

  Future<Map<String, dynamic>> getWarehouses({int page = 1}) async {
    final response = await _api.get('/operations/warehouses', params: {'page': page});
    return response.data;
  }

  Future<Map<String, dynamic>> createWarehouse(Map<String, dynamic> data) async {
    final response = await _api.post('/operations/warehouses', data: data);
    return response.data;
  }

  Future<Map<String, dynamic>> updateWarehouse(String id, Map<String, dynamic> data) async {
    final response = await _api.patch('/operations/warehouses/$id', data: data);
    return response.data;
  }

  Future<Map<String, dynamic>> getDrivers({int page = 1, String? search, bool? isAvailable}) async {
    final response = await _api.get('/operations/drivers', params: {
      'page': page,
      if (search != null) 'search': search,
      if (isAvailable != null) 'is_available': isAvailable,
    });
    return response.data;
  }

  Future<Map<String, dynamic>> createDriver(Map<String, dynamic> data) async {
    final response = await _api.post('/operations/drivers', data: data);
    return response.data;
  }

  Future<Map<String, dynamic>> updateDriverAvailability(String id, bool isAvailable) async {
    final response = await _api.patch('/operations/drivers/$id/availability', data: {'is_available': isAvailable});
    return response.data;
  }

  Future<Map<String, dynamic>> getEmployees({int page = 1}) async {
    final response = await _api.get('/operations/employees', params: {'page': page});
    return response.data;
  }

  Future<Map<String, dynamic>> createEmployee(Map<String, dynamic> data) async {
    final response = await _api.post('/operations/employees', data: data);
    return response.data;
  }

  Future<Map<String, dynamic>> getShipmentReport({String? from, String? to}) async {
    final response = await _api.get('/operations/reports/shipments', params: {
      if (from != null) 'from': from,
      if (to != null) 'to': to,
    });
    return response.data['data'];
  }

  Future<Map<String, dynamic>> getRevenueReport({String? from, String? to}) async {
    final response = await _api.get('/operations/reports/revenue', params: {
      if (from != null) 'from': from,
      if (to != null) 'to': to,
    });
    return response.data['data'];
  }

  Future<Map<String, dynamic>> getAllWallets({int page = 1}) async {
    final response = await _api.get('/wallet/all', params: {'page': page});
    return response.data;
  }

  Future<Map<String, dynamic>> getAllShipments({int page = 1, String? status, String? search}) async {
    final response = await _api.get('/shipments', params: {
      'page': page,
      if (status != null) 'status': status,
      if (search != null) 'search': search,
    });
    return response.data;
  }

  Future<Map<String, dynamic>> getUsers({int page = 1, String? role, String? search}) async {
    final response = await _api.get('/users', params: {
      'page': page,
      if (role != null) 'role': role,
      if (search != null) 'search': search,
    });
    return response.data;
  }

  Future<Map<String, dynamic>> createUser(Map<String, dynamic> data) async {
    final response = await _api.post('/users', data: data);
    return response.data;
  }

  Future<Map<String, dynamic>> updateUserStatus(String id, String status) async {
    final response = await _api.patch('/users/$id/status', data: {'status': status});
    return response.data;
  }

  Future<Map<String, dynamic>> getSupportTickets({int page = 1}) async {
    final response = await _api.get('/support/tickets', params: {'page': page});
    return response.data;
  }
}
