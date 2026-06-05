import 'api_service.dart';
import '../models/notification_model.dart';

class NotificationService {
  final ApiService _api = ApiService();

  Future<Map<String, dynamic>> getNotifications({int page = 1}) async {
    final response = await _api.get('/notifications', params: {'page': page});
    return response.data;
  }

  Future<void> markAsRead(String id) async {
    await _api.patch('/notifications/$id/read');
  }

  Future<void> markAllAsRead() async {
    await _api.patch('/notifications/read-all');
  }

  Future<void> delete(String id) async {
    await _api.delete('/notifications/$id');
  }
}
