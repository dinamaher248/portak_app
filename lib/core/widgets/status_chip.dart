import 'package:flutter/material.dart';

import '../theme/theme.dart';

enum StatusTone { info, success, warning, error, neutral }

class StatusChip extends StatelessWidget {
  const StatusChip({
    super.key,
    required this.label,
    this.tone = StatusTone.neutral,
  });

  final String label;
  final StatusTone tone;

  @override
  Widget build(BuildContext context) {
    final (background, foreground) = switch (tone) {
      StatusTone.info => (AppColors.tealSurface, AppColors.tealText),
      StatusTone.success => (AppColors.successTint, AppColors.successText),
      StatusTone.warning => (AppColors.warningTint, AppColors.warningText),
      StatusTone.error => (AppColors.errorTint, AppColors.error),
      StatusTone.neutral => (AppColors.lightGray, AppColors.navy),
    };
    return Container(
      constraints: const BoxConstraints(minHeight: AppSizes.chip),
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(AppRadius.pill),
      ),
      child: Text(label, style: AppTextStyles.badge.copyWith(color: foreground)),
    );
  }
}
