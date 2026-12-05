import 'package:flutter/material.dart';

import '../theme/theme.dart';
import 'app_card.dart';
import 'icon_box.dart';

class KpiCard extends StatelessWidget {
  const KpiCard({
    super.key,
    required this.icon,
    required this.value,
    required this.label,
    this.changePercent,
  });

  final IconData icon;
  final String value;
  final String label;

  /// Null hides the trend: never show a change that was not computed.
  final double? changePercent;

  @override
  Widget build(BuildContext context) {
    final change = changePercent;
    return AppCard(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              IconBox(icon: icon),
              const Spacer(),
              if (change != null) _Trend(change: change),
            ],
          ),
          const SizedBox(height: AppSpacing.betweenCards),
          Text(value, style: AppTextStyles.kpiNumber),
          Text(label, style: AppTextStyles.bodySecondary),
        ],
      ),
    );
  }
}

class _Trend extends StatelessWidget {
  const _Trend({required this.change});

  final double change;

  @override
  Widget build(BuildContext context) {
    final up = change >= 0;
    final color = up ? AppColors.successText : AppColors.error;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(up ? Icons.arrow_upward : Icons.arrow_downward,
            size: 14, color: color),
        Text(
          '${change.abs().toStringAsFixed(1)}%',
          textDirection: TextDirection.ltr,
          style: AppTextStyles.badge.copyWith(color: color),
        ),
      ],
    );
  }
}
