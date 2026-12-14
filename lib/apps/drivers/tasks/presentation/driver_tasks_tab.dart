import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../../../shared/auth/auth.dart';
import '../../../../shared/transport/domain/transport_repository.dart';
import '../../../../shared/transport/domain/transport_task.dart';
import '../../../../shared/transport/presentation/tasks_cubit.dart';
import '../../../../shared/transport/presentation/transport_labels.dart';
import '../../../../shared/transport/presentation/transport_widgets.dart';
import '../../trip/presentation/trips_page.dart';
import 'driver_task_detail_page.dart';

/// Tasks tab: the tasks addressed to this driver, drawn as the reference
/// cards. Accept, reject and counter keep the behaviour the shell already had.
class DriverTasksTab extends StatefulWidget {
  const DriverTasksTab({
    super.key,
    required this.state,
    required this.session,
  });

  final TasksState state;
  final AuthSession session;

  @override
  State<DriverTasksTab> createState() => _DriverTasksTabState();
}

class _DriverTasksTabState extends State<DriverTasksTab> {
  /// Tasks whose proof was recorded in this session. The reference flips such a
  /// card to a delivered strip instead of opening a screen, so the same state
  /// lives here.
  final Set<String> _proven = <String>{};

  Future<void> _proof(BuildContext context, String taskId) async {
    final proof = await showProofOfDeliveryDialog(context);
    if (proof == null || !mounted) return;
    setState(() => _proven.add(taskId));
  }

  Future<void> _counter(BuildContext context, String taskId) async {
    final l10n = context.l10n;
    final cubit = context.read<TasksCubit>();
    final price = await askPrice(
      context,
      title: l10n.drvCounterTitle,
      label: l10n.drvCounterPriceLabel,
      sendLabel: l10n.drvCounterSend,
    );
    if (price == null) return;
    await cubit.run(
      (r) => r.driverRespond(
        taskId,
        driverId: widget.session.userId,
        response: CounterPrice(price),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<TasksCubit>();
    final mine = widget.state.tasks
        .where((t) => t.involvesDriver(widget.session.userId))
        .toList(growable: false);
    return ListView(
      key: const Key('drivers_home'),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
      children: [
        AppSectionHeading(
          title: l10n.drvTasksTitle,
          actionLabel: l10n.drvTasksCount(mine.length),
        ),
        TransportErrorBanner(widget.state),
        const SizedBox(height: 8),
        if (widget.state.loading)
          const Center(child: CircularProgressIndicator())
        else if (widget.state.loadFailed)
          TextButton(
            key: const Key('drivers_retry'),
            onPressed: cubit.load,
            child: Text(l10n.trackRetry),
          )
        else if (mine.isEmpty)
          Text(l10n.trEmpty, key: const Key('drivers_empty')),
        for (final t in mine) ...[
          _TaskCard(
            task: t,
            session: widget.session,
            proofDone: _proven.contains(t.id),
            onAccept: () => cubit.run(
              (r) => r.driverRespond(
                t.id,
                driverId: widget.session.userId,
                response: const AcceptTask(),
              ),
            ),
            onReject: () => cubit.run(
              (r) => r.driverRespond(
                t.id,
                driverId: widget.session.userId,
                response: const RejectTask(),
              ),
            ),
            onCounter: () => _counter(context, t.id),
            onDetails: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => DriverTaskDetailPage(
                  task: t,
                  session: widget.session,
                  onAccept: () => cubit.run(
                    (r) => r.driverRespond(
                      t.id,
                      driverId: widget.session.userId,
                      response: const AcceptTask(),
                    ),
                  ),
                  onReject: () => cubit.run(
                    (r) => r.driverRespond(
                      t.id,
                      driverId: widget.session.userId,
                      response: const RejectTask(),
                    ),
                  ),
                ),
              ),
            ),
            onProof: () => _proof(context, t.id),
          ),
          const SizedBox(height: 10),
        ],
        const SizedBox(height: 8),
        Text(l10n.trSampleNote, style: AppTextStyles.bodySmall),
      ],
    );
  }
}

class _TaskCard extends StatelessWidget {
  const _TaskCard({
    required this.task,
    required this.session,
    required this.onAccept,
    required this.onReject,
    required this.onCounter,
    required this.onDetails,
    required this.onProof,
    required this.proofDone,
  });

  final TransportTask task;
  final AuthSession session;
  final VoidCallback onAccept;
  final VoidCallback onReject;
  final VoidCallback onCounter;
  final VoidCallback onDetails;
  final VoidCallback onProof;
  final bool proofDone;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final awaits = task.awaitsDriver(session.userId);
    final (label, fg, bg, accent) = proofDone
        ? (l10n.drvDelivered, AppColors.successText, AppColors.successTint,
            AppColors.success)
        : _status(l10n, task.status);
    return AppCard(
      key: Key('task_${task.id}'),
      accentColor: accent,
      onTap: onDetails,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(
                task.reference,
                style: const TextStyle(
                  fontFamily: AppFonts.mono,
                  fontSize: 11,
                  fontWeight: FontWeight.w800,
                  height: 1.4,
                  color: AppColors.tealText,
                ),
              ),
              const Spacer(),
              AppPill(label: label, fg: fg, bg: bg, dot: true),
            ],
          ),
          const SizedBox(height: 6),
          Row(
            children: [
              Expanded(child: _Place(label: l10n.drvFrom, value: task.origin)),
              const Padding(
                padding: EdgeInsets.symmetric(horizontal: 6),
                child: Text('→', style: AppTextStyles.bodySmall),
              ),
              Expanded(child: _Place(label: l10n.drvTo, value: task.destination)),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Text(
                task.price.display,
                style: const TextStyle(
                  fontFamily: AppFonts.mono,
                  fontSize: 13,
                  fontWeight: FontWeight.w800,
                  height: 1.4,
                  color: AppColors.successText,
                ),
              ),
              const Spacer(),
              if (task.counterPrice != null)
                Text(
                  task.counterPrice!.display,
                  key: Key('task_counter_${task.id}'),
                  style: AppTextStyles.bodySmall,
                ),
            ],
          ),
          const SizedBox(height: 10),
          if (awaits && !proofDone) ...[
            Row(
              children: [
                Expanded(
                  child: ElevatedButton(
                    key: Key('accept_${task.id}'),
                    onPressed: onAccept,
                    child: Text(l10n.drvAccept),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: OutlinedButton(
                    key: Key('reject_${task.id}'),
                    onPressed: onReject,
                    child: Text(l10n.drvReject),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: OutlinedButton(
                    key: Key('counter_${task.id}'),
                    onPressed: onCounter,
                    child: Text(l10n.drvCounter),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
          ],
          if (proofDone)
            Container(
              key: Key('task_proof_done_${task.id}'),
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              decoration: BoxDecoration(
                color: AppColors.successTint,
                borderRadius: BorderRadius.circular(AppRadius.pill),
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  const LucideIcon(
                    LucideIcons.check,
                    size: 16,
                    color: AppColors.successText,
                  ),
                  const SizedBox(width: 6),
                  Flexible(
                    child: Text(
                      l10n.drvProofStrip,
                      style: AppTextStyles.bodySmall
                          .copyWith(color: AppColors.successText),
                    ),
                  ),
                ],
              ),
            )
          else
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    key: Key('task_details_${task.id}'),
                    onPressed: onDetails,
                    child: Text(l10n.drvTaskDetails),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: ElevatedButton(
                    key: Key('task_proof_${task.id}'),
                    onPressed: onProof,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppColors.success,
                      foregroundColor: Colors.white,
                    ),
                    child: Text(l10n.drvTaskProof),
                  ),
                ),
              ],
            ),
        ],
      ),
    );
  }

  (String, Color, Color, Color) _status(
    AppLocalizations l10n,
    TaskStatus status,
  ) {
    switch (status) {
      case TaskStatus.accepted:
        return (
          l10n.taskStatusLabel(status),
          AppColors.successText,
          AppColors.successTint,
          AppColors.success,
        );
      case TaskStatus.counterPending:
        return (
          l10n.taskStatusLabel(status),
          AppColors.warningText,
          AppColors.warningTint,
          AppColors.warning,
        );
      case TaskStatus.driverAssigned:
      case TaskStatus.offered:
        return (
          l10n.taskStatusLabel(status),
          AppColors.tealText,
          AppColors.tealSurface,
          AppColors.teal,
        );
      case TaskStatus.companyAccepted:
        return (
          l10n.taskStatusLabel(status),
          AppColors.tealText,
          AppColors.tealSurface,
          AppColors.teal,
        );
      case TaskStatus.reassignmentQueue:
        return (
          l10n.taskStatusLabel(status),
          AppColors.textSecondary,
          const Color(0xFFF1F5F9),
          AppColors.neutral,
        );
    }
  }
}

class _Place extends StatelessWidget {
  const _Place({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppTextStyles.labelSmall),
        Text(
          value,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: AppTextStyles.bodyMedium.copyWith(fontWeight: FontWeight.w700),
        ),
      ],
    );
  }
}
