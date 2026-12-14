import 'package:flutter/material.dart';

import '../theme/theme.dart';

enum StatusTone { info, success, warning, error, neutral }

/// Status pill. One vocabulary for the customer, driver and broker apps: the
/// same tone is the same pair of colours everywhere.
class StatusChip extends StatelessWidget {
  const StatusChip({
    super.key,
    required this.label,
    this.tone = StatusTone.neutral,
  });

  final String label;
  final StatusTone tone;

  /// The (fill, text) pair of a tone, for screens that draw their own pill.
  static (Color, Color) colorsOf(StatusTone tone) => switch (tone) {
        StatusTone.info => (AppColors.infoTint, AppColors.infoText),
        StatusTone.success => (AppColors.successTint, AppColors.successText),
        StatusTone.warning => (AppColors.warningTint, AppColors.warningText),
        StatusTone.error => (AppColors.errorTint, AppColors.errorText),
        StatusTone.neutral => (AppColors.neutralTint, AppColors.neutralText),
      };

  @override
  Widget build(BuildContext context) {
    final (background, foreground) = colorsOf(tone);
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
