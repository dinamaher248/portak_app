import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../theme/theme.dart';

/// Icon, title, one line and an optional action.
class MessageStateView extends StatelessWidget {
  const MessageStateView({
    super.key,
    required this.icon,
    required this.title,
    required this.message,
    this.actionLabel,
    this.onAction,
  });

  final IconData icon;
  final String title;
  final String message;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    final label = actionLabel;
    return Padding(
      padding: const EdgeInsets.all(AppSpacing.section),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 48, color: AppColors.textSecondary),
          const SizedBox(height: AppSpacing.screen),
          Text(title,
              textAlign: TextAlign.center, style: AppTextStyles.sectionTitle),
          const SizedBox(height: AppSpacing.sm),
          Text(message,
              textAlign: TextAlign.center, style: AppTextStyles.bodySecondary),
          if (label != null && onAction != null) ...[
            const SizedBox(height: AppSpacing.screen),
            ElevatedButton(onPressed: onAction, child: Text(label)),
          ],
        ],
      ),
    );
  }
}

class EmptyStateView extends StatelessWidget {
  const EmptyStateView({
    super.key,
    this.title,
    this.message,
    this.actionLabel,
    this.onAction,
  });

  final String? title;
  final String? message;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => MessageStateView(
        icon: Icons.inbox_outlined,
        title: title ?? context.l10n.stateEmptyTitle,
        message: message ?? context.l10n.stateEmptyMessage,
        actionLabel: actionLabel,
        onAction: onAction,
      );
}

class ErrorStateView extends StatelessWidget {
  const ErrorStateView({super.key, required this.onRetry, this.message});

  final VoidCallback onRetry;
  final String? message;

  @override
  Widget build(BuildContext context) => MessageStateView(
        icon: Icons.error_outline,
        title: context.l10n.stateErrorTitle,
        message: message ?? context.l10n.stateErrorMessage,
        actionLabel: context.l10n.actionRetry,
        onAction: onRetry,
      );
}

class OfflineStateView extends StatelessWidget {
  const OfflineStateView({super.key, required this.onRetry});

  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => MessageStateView(
        icon: Icons.wifi_off,
        title: context.l10n.stateOfflineTitle,
        message: context.l10n.stateOfflineMessage,
        actionLabel: context.l10n.actionRetry,
        onAction: onRetry,
      );
}

/// Static skeleton placeholders for a loading list.
class LoadingStateView extends StatelessWidget {
  const LoadingStateView({super.key, this.items = 3});

  final int items;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: context.l10n.stateLoading,
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.screen),
        child: Column(
          children: [
            for (var i = 0; i < items; i++)
              Container(
                height: 88,
                margin: const EdgeInsets.only(bottom: AppSpacing.betweenCards),
                decoration: BoxDecoration(
                  color: AppColors.lightGray,
                  borderRadius: BorderRadius.circular(AppRadius.card),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
