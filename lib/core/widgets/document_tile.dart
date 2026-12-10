import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../theme/theme.dart';
import 'app_card.dart';
import 'icon_box.dart';
import 'status_chip.dart';

enum DocumentStatus { notUploaded, uploaded, underReview, accepted, rejected }

/// A required document and its review status. File picking belongs to the
/// feature layer; this widget only reports the tap.
class DocumentTile extends StatelessWidget {
  const DocumentTile({
    super.key,
    required this.title,
    required this.status,
    this.fileName,
    this.rejectionReason,
    this.onUpload,
  });

  final String title;
  final DocumentStatus status;
  final String? fileName;
  final String? rejectionReason;
  final VoidCallback? onUpload;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final (label, tone) = switch (status) {
      DocumentStatus.notUploaded => (l10n.docNotUploaded, StatusTone.neutral),
      DocumentStatus.uploaded => (l10n.docUploaded, StatusTone.info),
      DocumentStatus.underReview => (l10n.docUnderReview, StatusTone.warning),
      DocumentStatus.accepted => (l10n.docAccepted, StatusTone.success),
      DocumentStatus.rejected => (l10n.docRejected, StatusTone.error),
    };
    final name = fileName;
    final reason = rejectionReason;
    final canUpload = status == DocumentStatus.notUploaded ||
        status == DocumentStatus.rejected;
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const IconBox(icon: Icons.description_outlined),
              const SizedBox(width: AppSpacing.betweenCards),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title, style: AppTextStyles.labelLarge),
                    if (name != null)
                      Text(
                        name,
                        textDirection: TextDirection.ltr,
                        overflow: TextOverflow.ellipsis,
                        style: AppTextStyles.bodySmall,
                      ),
                  ],
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              StatusChip(label: label, tone: tone),
            ],
          ),
          if (status == DocumentStatus.rejected && reason != null)
            Padding(
              padding: const EdgeInsets.only(top: AppSpacing.sm),
              child: Text(
                l10n.docRejectionReason(reason),
                style: AppTextStyles.bodySmall.copyWith(color: AppColors.error),
              ),
            ),
          if (canUpload && onUpload != null)
            Padding(
              padding: const EdgeInsets.only(top: AppSpacing.sm),
              child: TextButton.icon(
                onPressed: onUpload,
                icon: const Icon(Icons.upload_file),
                label: Text(
                  status == DocumentStatus.rejected
                      ? l10n.actionReupload
                      : l10n.actionUpload,
                ),
              ),
            ),
        ],
      ),
    );
  }
}
