import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../theme/theme.dart';

/// Segmented wizard progress with "Step X of N". [current] starts at 1.
class StepProgress extends StatelessWidget {
  const StepProgress({super.key, required this.current, this.total = 6})
      : assert(total > 0),
        assert(current >= 1 && current <= total);

  final int current;
  final int total;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            for (var step = 1; step <= total; step++)
              Expanded(
                child: Container(
                  key: ValueKey('step-segment-$step'),
                  height: 4,
                  margin: const EdgeInsets.symmetric(horizontal: 2),
                  decoration: BoxDecoration(
                    color:
                        step <= current ? AppColors.teal : AppColors.lightGray,
                    borderRadius: BorderRadius.circular(AppRadius.pill),
                  ),
                ),
              ),
          ],
        ),
        const SizedBox(height: AppSpacing.sm),
        Text(
          context.l10n.stepOf(current, total),
          style: AppTextStyles.badge.copyWith(color: AppColors.tealText),
        ),
      ],
    );
  }
}
