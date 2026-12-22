import '../../../core/api/api.dart';
import '../domain/app_notification.dart';

class ApiNotificationRepository implements NotificationRepository {
  ApiNotificationRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<AppNotification>> list({int page = 1, int perPage = 20}) async {
    final items = await _client.getList(
      '/notifications',
      query: <String, String>{'page': '$page', 'per_page': '$perPage'},
    );
    return <AppNotification>[
      for (final item in items) _notification(asJsonMap(item)),
    ];
  }

  @override
  Future<int> unreadCount() async {
    final data = asJsonMap(await _client.getObject('/notifications/unread-count'));
    return asInt(data['unread']) ?? 0;
  }

  @override
  Future<void> markRead(String id) async {
    await _client.send('POST', '/notifications/$id/read');
  }

  @override
  Future<int> markAllRead() async {
    final data = asJsonMap(await _client.postObject('/notifications/read-all'));
    return asInt(data['updated']) ?? 0;
  }

  AppNotification _notification(Map<String, Object?> map) {
    final params = <String, String>{};
    asJsonMap(map['params']).forEach((key, value) {
      final text = asString(value) ?? asInt(value)?.toString();
      if (text != null) params[key] = text;
    });
    return AppNotification(
      id: asString(map['id']) ?? '',
      type: asString(map['type']) ?? '',
      title: asString(map['title']) ?? '',
      body: asString(map['body']) ?? '',
      readAt: asDate(map['read_at']),
      createdAt: asDate(map['created_at']),
      params: params,
    );
  }
}
