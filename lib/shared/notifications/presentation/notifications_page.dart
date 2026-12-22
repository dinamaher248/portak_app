import 'package:flutter/material.dart';

import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../../../core/widgets/app_kit.dart';
import '../../../core/widgets/state_views.dart';
import '../domain/app_notification.dart';

/// The in-app notification list. There is no push channel: the page loads the
/// list, and the unread count is read again whenever it opens.
class NotificationsPage extends StatefulWidget {
  const NotificationsPage({super.key, required this.repository});

  final NotificationRepository repository;

  @override
  State<NotificationsPage> createState() => _NotificationsPageState();
}

class _NotificationsPageState extends State<NotificationsPage> {
  List<AppNotification>? _items;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final items = await widget.repository.list();
      if (mounted) setState(() => _items = items);
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  Future<void> _markRead(AppNotification item) async {
    if (!item.isUnread) return;
    try {
      await widget.repository.markRead(item.id);
      if (mounted) await _load();
    } catch (_) {
      // A read receipt that fails is not worth a message; the next load
      // shows the real state.
    }
  }

  Future<void> _markAll() async {
    try {
      await widget.repository.markAllRead();
      if (mounted) await _load();
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final items = _items;
    Widget body;
    if (_failed) {
      body = Center(
        child: MessageStateView(
          icon: Icons.error_outline,
          title: l10n.stateErrorTitle,
          message: l10n.stateErrorMessage,
          actionLabel: l10n.actionRetry,
          onAction: _load,
        ),
      );
    } else if (items == null) {
      body = const Center(child: CircularProgressIndicator());
    } else if (items.isEmpty) {
      body = Center(
        child: EmptyStateView(
          title: l10n.accNotifications,
          message: l10n.notifEmpty,
        ),
      );
    } else {
      body = ListView.separated(
        padding: const EdgeInsets.all(AppSpacing.screen),
        itemCount: items.length,
        separatorBuilder: (context, index) => const SizedBox(height: AppSpacing.sm),
        itemBuilder: (context, index) {
          final item = items[index];
          return AppCard(
            onTap: () => _markRead(item),
            accentColor: item.isUnread ? AppColors.tealText : null,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(item.title, style: AppTextStyles.sectionTitle),
                const SizedBox(height: AppSpacing.xs),
                Text(item.body, style: AppTextStyles.bodySecondary),
              ],
            ),
          );
        },
      );
    }

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(l10n.accNotifications),
        actions: [
          if (items != null && items.any((n) => n.isUnread))
            TextButton(
              onPressed: _markAll,
              child: Text(l10n.notifMarkAllRead),
            ),
        ],
      ),
      body: body,
    );
  }
}

/// The header button that opens the list, with the unread count on it.
class NotificationsButton extends StatefulWidget {
  const NotificationsButton({super.key, required this.repository});

  final NotificationRepository repository;

  @override
  State<NotificationsButton> createState() => _NotificationsButtonState();
}

class _NotificationsButtonState extends State<NotificationsButton> {
  int _unread = 0;

  @override
  void initState() {
    super.initState();
    _refresh();
  }

  Future<void> _refresh() async {
    try {
      final unread = await widget.repository.unreadCount();
      if (mounted) setState(() => _unread = unread);
    } catch (_) {
      // Leave the count as it was.
    }
  }

  Future<void> _open() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (context) => NotificationsPage(repository: widget.repository),
      ),
    );
    if (mounted) await _refresh();
  }

  @override
  Widget build(BuildContext context) {
    return IconButton(
      onPressed: _open,
      tooltip: context.l10n.accNotifications,
      icon: Badge(
        isLabelVisible: _unread > 0,
        label: Text('$_unread'),
        child: const Icon(Icons.notifications_outlined),
      ),
    );
  }
}
