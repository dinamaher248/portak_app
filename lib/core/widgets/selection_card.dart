import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../theme/theme.dart';
import 'app_card.dart';
import 'icon_box.dart';
import 'status_chip.dart';

class SelectionCard extends StatelessWidget {
  const SelectionCard({
    super.key,
    required this.icon,
    required this.title,
    required this.description,
    required this.selected,
    required this.onTap,
    this.badge,
  });

  final IconData icon;
  final String title;
  final String description;
  final bool selected;
  final VoidCallback onTap;
  final String? badge;

  @override
  Widget build(BuildContext context) {
    final badgeText = badge;
    return Semantics(
      button: true,
      selected: selected,
      child: AppCard(
        selected: selected,
        onTap: onTap,
        child: Row(
          children: [
            IconBox(icon: icon, selected: selected),
            const SizedBox(width: AppSpacing.betweenCards),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Wrap(
                    spacing: AppSpacing.sm,
                    runSpacing: AppSpacing.xs,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        title,
                        style: AppTextStyles.body
                            .copyWith(fontWeight: FontWeight.w700),
                      ),
                      if (badgeText != null)
                        StatusChip(label: badgeText, tone: StatusTone.info),
                    ],
                  ),
                  Text(
                    description,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: AppTextStyles.bodySecondary,
                  ),
                ],
              ),
            ),
            const SizedBox(width: AppSpacing.sm),
            Icon(
              selected ? Icons.check_circle : Icons.circle_outlined,
              color: selected ? AppColors.teal : AppColors.neutral,
              semanticLabel:
                  selected ? context.l10n.selected : context.l10n.select,
            ),
          ],
        ),
      ),
    );
  }
}
