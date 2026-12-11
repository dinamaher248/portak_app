import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/app/app_config.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/layout/layout.dart';
import '../../../../core/theme/theme.dart';
import '../../../../shared/auth/auth.dart';
import 'clearance_cubit.dart';
import 'clearance_labels.dart';

/// Home tab of the broker build: the clearance requests. The
/// [ClearanceCubit] comes from above (the broker routes), so the list and the
/// detail screen share it.
class BrokerHomePage extends StatelessWidget {
  const BrokerHomePage({
    super.key,
    required this.config,
    required this.session,
  });

  final AppConfig config;
  final AuthSession session;

  @override
  Widget build(BuildContext context) => _BrokerView(session: session);
}

class _BrokerView extends StatelessWidget {
  const _BrokerView({required this.session});

  final AuthSession session;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return AdaptiveShell(
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: BlocBuilder<ClearanceCubit, ClearanceState>(
            builder: (context, state) => ListView(
              key: const Key('broker_home'),
              padding: const EdgeInsets.all(AppSpacing.section),
              children: [
                Text(l10n.brkTitle, style: AppTextStyles.heading2),
                const SizedBox(height: AppSpacing.sm),
                Text(
                  l10n.signedInAs(session.displayName),
                  key: const Key('signed_in_as'),
                  style: AppTextStyles.bodySecondary,
                ),
                const SizedBox(height: AppSpacing.betweenCards),
                if (state.loading)
                  const Center(child: CircularProgressIndicator())
                else if (state.loadFailed)
                  TextButton(
                    key: const Key('broker_retry'),
                    onPressed: context.read<ClearanceCubit>().load,
                    child: Text(l10n.trackRetry),
                  )
                else if (state.cases.isEmpty)
                  Text(l10n.brkEmpty, key: const Key('broker_empty')),
                for (final c in state.cases)
                  Card(
                    child: ListTile(
                      key: Key('case_${c.id}'),
                      minTileHeight: AppSizes.input,
                      title: Directionality(
                        textDirection: TextDirection.ltr,
                        child: Text(c.reference, textAlign: TextAlign.start),
                      ),
                      subtitle: Text(
                        '${c.goods}\n${l10n.clearanceStatusLabel(c.status)}',
                      ),
                      isThreeLine: true,
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/clearance/${c.id}'),
                    ),
                  ),
                const SizedBox(height: AppSpacing.sm),
                Text(l10n.brkSampleNote, style: AppTextStyles.bodySmall),
                const SizedBox(height: AppSpacing.section),
                Center(
                  child: ConstrainedBox(
                    constraints:
                        const BoxConstraints(minHeight: AppSizes.minTouch),
                    child: TextButton(
                      key: const Key('sign_out'),
                      onPressed: () => context.read<AuthCubit>().signOut(),
                      child: Text(l10n.signOut),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
