import 'package:flutter/foundation.dart';
import '../models/shipment_model.dart';
import '../services/shipment_service.dart';

class ShipmentProvider extends ChangeNotifier {
  final ShipmentService _service = ShipmentService();

  List<Shipment> _shipments = [];
  ShipmentDetail? _selectedShipment;
  bool _loading = false;
  String? _error;
  int _totalCount = 0;
  int _currentPage = 1;
  String? _activeFilter;

  List<Shipment> get shipments => _shipments;
  ShipmentDetail? get selectedShipment => _selectedShipment;
  bool get loading => _loading;
  String? get error => _error;
  int get totalCount => _totalCount;
  bool get hasMore => _shipments.length < _totalCount;

  Future<void> loadShipments({String? status, String? search, bool refresh = false}) async {
    if (refresh) {
      _currentPage = 1;
      _shipments = [];
    }
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      final result = await _service.getShipments(
        page: _currentPage,
        status: status,
        search: search,
      );
      if (refresh) {
        _shipments = result.data;
      } else {
        _shipments.addAll(result.data);
      }
      _totalCount = result.pagination.total;
      _currentPage++;
      _activeFilter = status;
    } catch (e) {
      _error = e.toString();
    }
    _loading = false;
    notifyListeners();
  }

  Future<void> loadMore() async {
    if (!hasMore || _loading) return;
    await loadShipments(status: _activeFilter);
  }

  Future<void> loadShipmentDetail(String id) async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      _selectedShipment = await _service.getShipmentById(id);
    } catch (e) {
      _error = e.toString();
    }
    _loading = false;
    notifyListeners();
  }

  Future<bool> createShipment({
    required String name,
    required String category,
    required String description,
    required double weight,
    required String sourcePort,
    required String destination,
    String deliveryOption = 'standard',
    String? notes,
  }) async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      final shipment = await _service.createShipment(
        name: name, category: category, description: description,
        weight: weight, sourcePort: sourcePort, destination: destination,
        deliveryOption: deliveryOption, notes: notes,
      );
      _shipments.insert(0, shipment);
      _totalCount++;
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

  Future<bool> updateStatus(String id, String status, {String? notes, String? location}) async {
    try {
      final updated = await _service.updateStatus(id, status, notes: notes, location: location);
      final idx = _shipments.indexWhere((s) => s.id == id);
      if (idx != -1) _shipments[idx] = updated;
      notifyListeners();
      return true;
    } catch (e) {
      _error = e.toString();
      notifyListeners();
      return false;
    }
  }
}
