import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../domain/clearance.dart';
import 'clearance_labels.dart';

/// Documents tab: the upload card of the reference, then every document the
/// cases already hold with its review state. Uploading has no screen yet, so
/// both buttons say so on tap.
class BrokerDocumentsTab extends StatelessWidget {
  const BrokerDocumentsTab({super.key, required this.cases});

  final List<ClearanceCase> cases;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final rows = <(String, ClearanceDocument)>[
      for (final c in cases)
        for (final d in c.documents) (c.reference, d),
    ];
    return ListView(
      key: const Key('brk_documents'),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
      children: [
        AppSectionHeading(title: l10n.brkNavDocs),
        const SizedBox(height: 8),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 18),
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: const Color(0x667DD3E0)),
          ),
          child: Column(
            children: [
              Container(
                width: 44,
                height: 44,
                alignment: Alignment.center,
                decoration: const BoxDecoration(
                  color: AppColors.tealSurface,
                  shape: BoxShape.circle,
                ),
                child: const LucideIcon(
                  LucideIcons.upload,
                  size: 20,
                  color: AppColors.tealText,
                ),
              ),
              const SizedBox(height: 8),
              Text(
                l10n.brkDocsUpload,
                style: AppTextStyles.bodyMedium.copyWith(
                  fontWeight: FontWeight.w800,
                ),
              ),
              Text(l10n.brkDocsHint, style: AppTextStyles.bodySmall),
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: ElevatedButton(
                      key: const Key('brk_upload_device'),
                      onPressed: () => showNotBuilt(context),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.teal,
                        foregroundColor: AppColors.navy,
                      ),
                      child: Text(l10n.brkDocsFromDevice),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: OutlinedButton(
                      key: const Key('brk_upload_camera'),
                      onPressed: () => showNotBuilt(context),
                      child: Text(l10n.brkDocsCamera),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        AppSectionHeading(title: l10n.brkDocsCurrent),
        const SizedBox(height: 8),
        if (rows.isEmpty) Text(l10n.brkEmpty),
        for (final (reference, d) in rows)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: AppCard(
              child: Row(
                children: [
                  const AppIconDisc(
                    icon: LucideIcons.fileText,
                    color: AppColors.tealText,
                    background: AppColors.tealSurface,
                    size: 34,
                    iconSize: 17,
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          d.name,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: AppTextStyles.bodyMedium.copyWith(
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        Text(reference, style: AppTextStyles.bodySmall),
                      ],
                    ),
                  ),
                  AppPill(
                    label: l10n.documentReviewLabel(d.review),
                    fg: switch (d.review) {
                      DocumentReview.accepted => const Color(0xFF15803D),
                      DocumentReview.rejected => AppColors.error,
                      DocumentReview.pending => AppColors.textSecondary,
                    },
                    bg: switch (d.review) {
                      DocumentReview.accepted => const Color(0xFFDCFCE7),
                      DocumentReview.rejected => AppColors.errorTint,
                      DocumentReview.pending => const Color(0xFFF1F5F9),
                    },
                  ),
                ],
              ),
            ),
          ),
      ],
    );
  }
}
