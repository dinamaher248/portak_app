import 'package:equatable/equatable.dart';

/// One in-app notification. The server already wrote the text in the
/// language of the request, so the app shows [title] and [body] as they are
/// and branches on [type] only to pick an icon or a destination.
class AppNotification extends Equatable {
  const AppNotification({
    required this.id,
    required this.type,
    required this.title,
    required this.body,
    this.readAt,
    this.createdAt,
    this.params = const <String, String>{},
  });

  final String id;
  final String type;
  final String title;
  final String body;
  final DateTime? readAt;
  final DateTime? createdAt;

  /// Values the server used in the text (`tracking_number`, `quote_id`…),
  /// for a tap that opens the record.
  final Map<String, String> params;

  bool get isUnread => readAt == null;

  @override
  List<Object?> get props => [id, type, title, body, readAt, createdAt, params];
}

/// There is no push channel yet: the app polls [unreadCount] and reads the
/// list when a screen opens.
abstract interface class NotificationRepository {
  Future<List<AppNotification>> list({int page = 1, int perPage = 20});

  Future<int> unreadCount();

  Future<void> markRead(String id);

  /// Answers with how many were marked.
  Future<int> markAllRead();
}
