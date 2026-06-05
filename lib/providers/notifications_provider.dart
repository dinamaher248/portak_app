import 'package:flutter/foundation.dart';
import '../models/notification_model.dart';
import '../services/notification_service.dart';

class NotificationsProvider extends ChangeNotifier {
  final NotificationService _service = NotificationService();

  List<AppNotification> _notifications = [];
  bool _loading = false;
  int _unreadCount = 0;

  List<AppNotification> get notifications => _notifications;
  bool get loading => _loading;
  int get unreadCount => _unreadCount;

  Future<void> loadNotifications() async {
    _loading = true;
    notifyListeners();
    try {
      final result = await _service.getNotifications();
      _notifications = (result['data'] as List)
          .map((e) => AppNotification.fromJson(e))
          .toList();
      _unreadCount = result['unread'] ?? 0;
    } catch (_) {}
    _loading = false;
    notifyListeners();
  }

  Future<void> markAsRead(String id) async {
    await _service.markAsRead(id);
    final idx = _notifications.indexWhere((n) => n.id == id);
    if (idx != -1 && !_notifications[idx].isRead) {
      _notifications[idx] = _notifications[idx].copyWith(isRead: true);
      _unreadCount = (_unreadCount - 1).clamp(0, 9999);
      notifyListeners();
    }
  }

  Future<void> markAllAsRead() async {
    await _service.markAllAsRead();
    _notifications = _notifications.map((n) => n.copyWith(isRead: true)).toList();
    _unreadCount = 0;
    notifyListeners();
  }
}
