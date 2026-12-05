import 'package:equatable/equatable.dart';
import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../theme/theme.dart';

enum TimelineStatus { done, current, upcoming }

class TimelineEntry extends Equatable {
  const TimelineEntry({
    required this.title,
    required this.status,
    required this.icon,
    this.subtitle,
    this.time,
  });

  final String title;
  final TimelineStatus status;
  final IconData icon;
  final String? subtitle;
  final String? time;

  @override
  List<Object?> get props => [title, status, icon, subtitle, time];
}

class TimelineView extends StatelessWidget {
  const TimelineView({super.key, required this.entries});

  final List<TimelineEntry> entries;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        for (var i = 0; i < entries.length; i++)
          _TimelineRow(entry: entries[i], isLast: i == entries.length - 1),
      ],
    );
  }
}

class _TimelineRow extends StatelessWidget {
  const _TimelineRow({required this.entry, required this.isLast});

  final TimelineEntry entry;
  final bool isLast;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final (color, statusLabel) = switch (entry.status) {
      TimelineStatus.done => (AppColors.teal, l10n.stageDone),
      TimelineStatus.current => (AppColors.navy, l10n.stageCurrent),
      TimelineStatus.upcoming => (AppColors.neutral, l10n.stageUpcoming),
    };
    final subtitle = entry.subtitle;
    final time = entry.time;
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Column(
            children: [
              CircleAvatar(
                radius: 16,
                backgroundColor: color,
                child: Icon(
                  entry.status == TimelineStatus.done ? Icons.check : entry.icon,
                  size: 16,
                  color: AppColors.surface,
                  semanticLabel: statusLabel,
                ),
              ),
              if (!isLast)
                Expanded(
                  child: Container(
                    width: 2,
                    color: entry.status == TimelineStatus.done
                        ? AppColors.teal
                        : AppColors.lightGray,
                  ),
                ),
            ],
          ),
          const SizedBox(width: AppSpacing.betweenCards),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.screen),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(entry.title, style: AppTextStyles.labelLarge),
                  if (subtitle != null)
                    Text(subtitle, style: AppTextStyles.bodySmall),
                  Text(
                    time == null ? statusLabel : '$statusLabel · $time',
                    style: AppTextStyles.bodySmall,
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
