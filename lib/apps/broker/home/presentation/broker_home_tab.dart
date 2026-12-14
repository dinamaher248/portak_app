import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../../../shared/auth/auth.dart';
import '../../broker_theme.dart';
import '../../clearance/domain/clearance.dart';
import '../../clearance/presentation/clearance_labels.dart';

/// Home tab of the broker app: copper header with the broker and three
/// counters, the review banner, then the latest cases.
class BrokerHomeTab extends StatelessWidget {
  const BrokerHomeTab({
    super.key,
    required this.session,
    required this.cases,
    required this.onOpenCase,
    required this.onShowAll,
    required this.onNotifications,
  });

  final AuthSession session;
  final List<ClearanceCase> cases;
  final ValueChanged<ClearanceCase> onOpenCase;
  final VoidCallback onShowAll;
  final VoidCallback onNotifications;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final review =
        cases.where((c) => c.status == ClearanceStatus.documentsReview).length;
    final awaiting = cases
        .where((c) => c.status == ClearanceStatus.awaitingDocuments)
        .length;
    final cleared =
        cases.where((c) => c.status == ClearanceStatus.cleared).length;

    return Column(
      children: [
        AppGradientHeader(
          gradient: BrokerColors.headerGradient,
          child: Column(
            children: [
              Row(
                children: [
                  IconButton(
                    key: const Key('brk_notifications'),
                    onPressed: onNotifications,
                    icon: const LucideIcon(
                      LucideIcons.bell,
                      size: 18,
                      color: AppColors.surface,
                    ),
                  ),
                  const Spacer(),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(
                        l10n.brkHomeRole,
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 10,
                          fontWeight: FontWeight.w500,
                          height: 1.4,
                          color: Color(0x8CFFFFFF),
                        ),
                      ),
                      Text(
                        session.displayName,
                        key: const Key('signed_in_as'),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 16,
                          fontWeight: FontWeight.w800,
                          height: 1.6,
                          color: AppColors.surface,
                        ),
                      ),
                    ],
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: AppStatTile(
                      value: '${cases.length}',
                      label: l10n.brkNavTasks,
                      fill: BrokerColors.statFill,
                    ),
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: AppStatTile(
                      value: '$review',
                      label: l10n.brkHomeStatReview,
                      fill: BrokerColors.statFill,
                    ),
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: AppStatTile(
                      value: '$cleared',
                      label: l10n.brkHomeStatDone,
                      fill: BrokerColors.statFill,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
        Expanded(
          child: ListView(
            key: const Key('broker_home'),
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
            children: [
              if (review + awaiting > 0) ...[
                AppCard(
                  key: const Key('brk_urgent'),
                  onTap: onShowAll,
                  borderColor: BrokerColors.urgentBg,
                  child: Row(
                    children: [
                      Container(
                        width: 30,
                        height: 30,
                        alignment: Alignment.center,
                        decoration: const BoxDecoration(
                          color: BrokerColors.urgentBg,
                          shape: BoxShape.circle,
                        ),
                        child: const LucideIcon(
                          LucideIcons.alertTriangle,
                          size: 15,
                          color: BrokerColors.urgentAccent,
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              l10n.brkHomeUrgent(review + awaiting),
                              style: const TextStyle(
                                fontFamily: AppFonts.primary,
                                fontSize: 12,
                                fontWeight: FontWeight.w800,
                                height: 1.5,
                                color: BrokerColors.urgentFg,
                              ),
                            ),
                            Text(
                              l10n.brkHomeUrgentSub,
                              style: AppTextStyles.bodySmall,
                            ),
                          ],
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 14,
                          vertical: 6,
                        ),
                        decoration: BoxDecoration(
                          color: BrokerColors.urgentAccent,
                          borderRadius: BorderRadius.circular(AppRadius.pill),
                        ),
                        child: Text(
                          l10n.drvHomeShow,
                          style: const TextStyle(
                            fontFamily: AppFonts.primary,
                            fontSize: 11,
                            fontWeight: FontWeight.w700,
                            color: AppColors.surface,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),
              ],
              AppSectionHeading(
                title: l10n.brkHomeRecent,
                actionLabel: l10n.brkHomeSeeAll,
                onAction: onShowAll,
              ),
              const SizedBox(height: 6),
              if (cases.isEmpty)
                Text(l10n.brkEmpty, key: const Key('broker_empty'))
              else
                for (final c in cases.take(3)) ...[
                  BrokerCaseCard(c: c, onTap: () => onOpenCase(c)),
                  const SizedBox(height: 10),
                ],
            ],
          ),
        ),
      ],
    );
  }
}

/// One clearance case as the reference card: a colour edge for its status,
/// the reference, the goods and the document count.
class BrokerCaseCard extends StatelessWidget {
  const BrokerCaseCard({super.key, required this.c, required this.onTap});

  final ClearanceCase c;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final (fg, bg, accent) = switch (c.status) {
      ClearanceStatus.documentsReview => (
          AppColors.tealText,
          AppColors.tealSurface,
          AppColors.teal,
        ),
      ClearanceStatus.awaitingDocuments => (
          BrokerColors.pendingFg,
          BrokerColors.pendingBg,
          AppColors.warning,
        ),
      ClearanceStatus.dutiesAssessed => (
          AppColors.tealText,
          AppColors.tealSurface,
          AppColors.teal,
        ),
      ClearanceStatus.cleared => (
          BrokerColors.doneFg,
          BrokerColors.doneBg,
          AppColors.success,
        ),
    };
    return AppCard(
      key: Key('case_${c.id}'),
      accentColor: accent,
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(
                c.reference,
                style: const TextStyle(
                  fontFamily: AppFonts.mono,
                  fontSize: 11,
                  fontWeight: FontWeight.w800,
                  height: 1.4,
                  color: AppColors.tealText,
                ),
              ),
              const Spacer(),
              AppPill(
                label: l10n.clearanceStatusLabel(c.status),
                fg: fg,
                bg: bg,
                dot: true,
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            c.goods,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppTextStyles.bodyMedium.copyWith(
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 6),
          Row(
            children: [
              const LucideIcon(
                LucideIcons.fileCheck,
                size: 13,
                color: AppColors.textSecondary,
              ),
              const SizedBox(width: 4),
              Text(
                l10n.brkDocsCount(c.documents.length),
                style: AppTextStyles.bodySmall,
              ),
              const Spacer(),
              if (c.duties != null)
                Text(c.duties!.display, style: AppTextStyles.bodySmall),
            ],
          ),
        ],
      ),
    );
  }
}
