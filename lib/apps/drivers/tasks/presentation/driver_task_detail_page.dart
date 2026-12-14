import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../../../shared/auth/auth.dart';
import '../../../../shared/transport/domain/transport_task.dart';
import '../../../../shared/transport/presentation/transport_labels.dart';
import '../../trip/domain/trip.dart';
import '../../trip/presentation/trips_page.dart';

/// One task in full, drawn to the reference: the route, the offered price and
/// the driver's answer. The proof of delivery is the same form the trip screen
/// uses, so a driver fills it the same way wherever delivery is confirmed.
class DriverTaskDetailPage extends StatefulWidget {
  const DriverTaskDetailPage({
    super.key,
    required this.task,
    required this.session,
    this.onAccept,
    this.onReject,
  });

  final TransportTask task;
  final AuthSession session;

  /// The driver's answer, owned by the tab that holds the cubit.
  final VoidCallback? onAccept;
  final VoidCallback? onReject;

  @override
  State<DriverTaskDetailPage> createState() => _DriverTaskDetailPageState();
}

class _DriverTaskDetailPageState extends State<DriverTaskDetailPage> {
  ProofOfDelivery? _proof;

  Future<void> _proofOfDelivery() async {
    final proof = await showProofOfDeliveryDialog(context);
    if (proof == null || !mounted) return;
    setState(() => _proof = proof);
  }

  String _deadline(BuildContext context, DateTime at) {
    final local = at.toLocal();
    String two(int v) => v.toString().padLeft(2, '0');
    return '${local.year}-${two(local.month)}-${two(local.day)} '
        '${two(local.hour)}:${two(local.minute)}';
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final task = widget.task;
    final awaits = task.awaitsDriver(widget.session.userId) &&
        (widget.onAccept != null || widget.onReject != null);
    final (fg, bg, accent) = _statusColors(task.status);
    return Scaffold(
      key: const Key('driver_task_detail'),
      appBar: AppBar(title: Text(l10n.drvTaskDetailTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.screen),
            children: [
              Row(
                children: [
                  Text(
                    task.reference,
                    style: const TextStyle(
                      fontFamily: AppFonts.mono,
                      fontSize: 12,
                      fontWeight: FontWeight.w800,
                      height: 1.4,
                      color: AppColors.tealText,
                    ),
                  ),
                  const Spacer(),
                  AppPill(
                    key: const Key('task_detail_status'),
                    label: l10n.taskStatusLabel(task.status),
                    fg: fg,
                    bg: bg,
                    dot: true,
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Text(
                l10n.trackRoute(task.origin, task.destination),
                style: AppTextStyles.heading3,
              ),
              const SizedBox(height: AppSpacing.section),
              AppCard(
                accentColor: accent,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(l10n.drvTaskPrice, style: AppTextStyles.labelSmall),
                    const SizedBox(height: 2),
                    Text(
                      task.price.display,
                      key: const Key('task_detail_price'),
                      style: const TextStyle(
                        fontFamily: AppFonts.mono,
                        fontSize: 20,
                        fontWeight: FontWeight.w800,
                        height: 1.3,
                        color: AppColors.successText,
                      ),
                    ),
                    if (task.counterPrice != null) ...[
                      const SizedBox(height: 10),
                      Text(
                        l10n.drvTaskCounterLabel,
                        style: AppTextStyles.labelSmall,
                      ),
                      Text(
                        task.counterPrice!.display,
                        key: const Key('task_detail_counter'),
                        style: AppTextStyles.bodyMedium,
                      ),
                    ],
                    if (task.assignDeadline != null) ...[
                      const SizedBox(height: 10),
                      Text(
                        l10n.drvTaskDeadline,
                        style: AppTextStyles.labelSmall,
                      ),
                      Text(
                        _deadline(context, task.assignDeadline!),
                        key: const Key('task_detail_deadline'),
                        style: AppTextStyles.bodyMedium,
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: AppSpacing.betweenCards),
              if (_proof != null)
                AppCard(
                  key: const Key('task_proof_recorded'),
                  accentColor: AppColors.success,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        l10n.tripProofSaved(_proof!.recipientName),
                        style: AppTextStyles.bodyMedium,
                      ),
                      const SizedBox(height: 4),
                      Text(
                        l10n.drvTaskProofLocal,
                        style: AppTextStyles.bodySmall,
                      ),
                    ],
                  ),
                )
              else if (awaits)
                Row(
                  children: [
                    Expanded(
                      child: ElevatedButton(
                        key: const Key('task_detail_accept'),
                        onPressed: widget.onAccept,
                        child: Text(l10n.drvAccept),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: OutlinedButton(
                        key: const Key('task_detail_reject'),
                        onPressed: widget.onReject,
                        child: Text(l10n.drvReject),
                      ),
                    ),
                  ],
                ),
              if (_proof == null) ...[
                const SizedBox(height: AppSpacing.betweenCards),
                ElevatedButton.icon(
                  key: const Key('task_detail_proof'),
                  style: ElevatedButton.styleFrom(
                    minimumSize: const Size.fromHeight(AppSizes.button),
                  ),
                  icon: const LucideIcon(LucideIcons.camera, size: 18),
                  label: Text(l10n.drvTaskProof),
                  onPressed: _proofOfDelivery,
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  (Color, Color, Color) _statusColors(TaskStatus status) {
    switch (status) {
      case TaskStatus.accepted:
        return (AppColors.successText, AppColors.successTint, AppColors.success);
      case TaskStatus.counterPending:
        return (AppColors.warningText, AppColors.warningTint, AppColors.warning);
      case TaskStatus.driverAssigned:
      case TaskStatus.offered:
      case TaskStatus.companyAccepted:
        return (AppColors.tealText, AppColors.tealSurface, AppColors.teal);
      case TaskStatus.reassignmentQueue:
        return (
          AppColors.textSecondary,
          const Color(0xFFF1F5F9),
          AppColors.neutral,
        );
    }
  }
}
