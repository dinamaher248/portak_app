import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../broker_theme.dart';
import '../../home/presentation/broker_home_tab.dart';
import '../domain/clearance.dart';
import 'clearance_cubit.dart';
import 'clearance_detail_page.dart';

/// Tasks tab: every clearance case with the reference's review and status
/// actions. Review opens the case screen that owns the document decisions.
class BrokerTasksTab extends StatelessWidget {
  const BrokerTasksTab({super.key, required this.state});

  final ClearanceState state;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<ClearanceCubit>();
    return ListView(
      key: const Key('brk_tasks'),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
      children: [
        AppSectionHeading(
          title: l10n.brkTasksTitle,
          actionLabel: l10n.brkTasksCount(state.cases.length),
        ),
        const SizedBox(height: 8),
        if (state.loading)
          const Center(child: CircularProgressIndicator())
        else if (state.loadFailed)
          TextButton(
            key: const Key('broker_retry'),
            onPressed: cubit.load,
            child: Text(l10n.trackRetry),
          )
        else if (state.cases.isEmpty)
          Text(l10n.brkEmpty, key: const Key('broker_empty')),
        for (final c in state.cases) ...[
          BrokerCaseCard(
            c: c,
            onTap: () => openCase(context, c),
          ),
          const SizedBox(height: 6),
          Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  key: Key('review_${c.id}'),
                  onPressed: () => openCase(context, c),
                  child: Text(l10n.brkReview),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: ElevatedButton(
                  key: Key('update_${c.id}'),
                  onPressed: () => showNotBuilt(context),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: BrokerColors.action,
                    foregroundColor: AppColors.surface,
                  ),
                  child: Text(l10n.brkUpdateStatus),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
        ],
        Text(l10n.brkSampleNote, style: AppTextStyles.bodySmall),
      ],
    );
  }
}

/// Opens the case screen, keeping the same cubit so its actions reload this
/// list.
void openCase(BuildContext context, ClearanceCase c) {
  Navigator.of(context).push<void>(
    MaterialPageRoute(
      builder: (_) => BlocProvider.value(
        value: context.read<ClearanceCubit>(),
        child: ClearanceDetailPage(caseId: c.id),
      ),
    ),
  );
}
