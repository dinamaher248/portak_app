import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../domain/partner_jobs.dart';
import 'partner_jobs_cubit.dart';

/// The list of a partner's requests with the one next action for each.
/// Used by the China and Storage portals; each supplies its own stage names.
class PartnerJobsPage extends StatelessWidget {
  const PartnerJobsPage({
    super.key,
    required this.title,
    required this.note,
    required this.repository,
    required this.stageLabels,
    required this.canDecline,
  });

  final String title;
  final String note;
  final PartnerJobsRepository repository;

  /// One label per stage, in order.
  final List<String> stageLabels;
  final bool canDecline;

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) => PartnerJobsCubit(repository)..load(),
      child: Scaffold(
        appBar: AppBar(title: Text(title)),
        body: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 640),
            child: _Body(
              note: note,
              stageLabels: stageLabels,
              canDecline: canDecline,
            ),
          ),
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.note,
    required this.stageLabels,
    required this.canDecline,
  });

  final String note;
  final List<String> stageLabels;
  final bool canDecline;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<PartnerJobsCubit>();
    return BlocBuilder<PartnerJobsCubit, PartnerJobsState>(
      builder: (context, state) {
        if (state.loading) return const CircularProgressIndicator();
        if (state.loadFailed) {
          return Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(l10n.partnerLoadFailed),
              TextButton(
                key: const Key('partner_retry'),
                style: TextButton.styleFrom(
                  minimumSize: const Size(AppSizes.minTouch, AppSizes.minTouch),
                ),
                onPressed: cubit.load,
                child: Text(l10n.partnerRetry),
              ),
            ],
          );
        }
        return ListView(
          padding: const EdgeInsets.all(AppSpacing.screen),
          children: [
            if (state.error != null)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                child: Text(
                  l10n.partnerErr,
                  key: const Key('partner_error'),
                  style: AppTextStyles.bodyMedium
                      .copyWith(color: AppColors.error),
                ),
              ),
            if (state.jobs.isEmpty)
              Text(l10n.partnerEmpty, key: const Key('partner_empty')),
            for (final j in state.jobs)
              Card(
                key: Key('partner_job_${j.id}'),
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.screen),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Directionality(
                        textDirection: TextDirection.ltr,
                        child: Text(j.reference, style: AppTextStyles.heading3),
                      ),
                      const SizedBox(height: AppSpacing.xs),
                      Text(
                        j.declined
                            ? l10n.partnerDeclined
                            : stageLabels[j.stage],
                        key: Key('partner_stage_${j.id}'),
                      ),
                      if (!j.declined) ...[
                        if (j.stage < stageLabels.length - 1) ...[
                          const SizedBox(height: AppSpacing.sm),
                          ElevatedButton(
                            key: Key('partner_next_${j.id}'),
                            style: ElevatedButton.styleFrom(
                              minimumSize:
                                  const Size.fromHeight(AppSizes.button),
                            ),
                            onPressed: () => cubit.advance(j.id),
                            child: Text(
                              l10n.partnerMoveTo(stageLabels[j.stage + 1]),
                            ),
                          ),
                        ],
                        if (canDecline && j.stage == 0) ...[
                          const SizedBox(height: AppSpacing.xs),
                          TextButton(
                            key: Key('partner_decline_${j.id}'),
                            style: TextButton.styleFrom(
                              minimumSize: const Size.fromHeight(
                                AppSizes.minTouch,
                              ),
                            ),
                            onPressed: () => cubit.decline(j.id),
                            child: Text(l10n.partnerDecline),
                          ),
                        ],
                      ],
                    ],
                  ),
                ),
              ),
            const SizedBox(height: AppSpacing.sm),
            Text(note, style: AppTextStyles.bodySmall),
          ],
        );
      },
    );
  }
}
