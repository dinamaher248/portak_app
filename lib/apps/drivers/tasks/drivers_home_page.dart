import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/app/app_config.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/layout/layout.dart';
import '../../../core/theme/theme.dart';
import '../../../shared/auth/auth.dart';
import '../../../shared/transport/domain/transport_repository.dart';
import '../../../shared/transport/presentation/tasks_cubit.dart';
import '../../../shared/transport/presentation/transport_widgets.dart';
import '../trip/domain/trip.dart';
import '../trip/presentation/trips_page.dart';

/// Signed-in home of the drivers build: tasks the office or the company
/// addressed to this driver. A driver sees only their own tasks; there is no
/// list of open tasks to browse.
class DriversHomePage extends StatelessWidget {
  const DriversHomePage({
    super.key,
    required this.config,
    required this.session,
    required this.repository,
    required this.trips,
  });

  final AppConfig config;
  final AuthSession session;
  final TransportRepository repository;
  final TripRepository trips;

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) => TasksCubit(repository)..load(),
      child: _DriverTasksView(session: session, trips: trips),
    );
  }
}

class _DriverTasksView extends StatelessWidget {
  const _DriverTasksView({required this.session, required this.trips});

  final AuthSession session;
  final TripRepository trips;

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
        driverId: session.userId,
        response: CounterPrice(price),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<TasksCubit>();
    return AdaptiveShell(
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: BlocBuilder<TasksCubit, TasksState>(
            builder: (context, state) {
              final mine = state.tasks
                  .where((t) => t.involvesDriver(session.userId))
                  .toList();
              return ListView(
                key: const Key('drivers_home'),
                padding: const EdgeInsets.all(AppSpacing.section),
                children: [
                  Text(l10n.drvTitle, style: AppTextStyles.heading2),
                  const SizedBox(height: AppSpacing.sm),
                  Text(
                    l10n.signedInAs(session.displayName),
                    key: const Key('signed_in_as'),
                    style: AppTextStyles.bodySecondary,
                  ),
                  const SizedBox(height: AppSpacing.betweenCards),
                  OutlinedButton(
                    key: const Key('nav_trips'),
                    style: OutlinedButton.styleFrom(
                      minimumSize: const Size.fromHeight(AppSizes.button),
                    ),
                    onPressed: () => Navigator.of(context).push<void>(
                      MaterialPageRoute(
                        builder: (_) => TripsPage(
                          repository: trips,
                          driverId: session.userId,
                        ),
                      ),
                    ),
                    child: Text(l10n.tripNav),
                  ),
                  TransportErrorBanner(state),
                  const SizedBox(height: AppSpacing.betweenCards),
                  if (state.loading)
                    const Center(child: CircularProgressIndicator())
                  else if (state.loadFailed)
                    TextButton(
                      key: const Key('drivers_retry'),
                      onPressed: cubit.load,
                      child: Text(l10n.trackRetry),
                    )
                  else if (mine.isEmpty)
                    Text(l10n.trEmpty, key: const Key('drivers_empty')),
                  for (final t in mine)
                    TaskCard(
                      task: t,
                      actions: !t.awaitsDriver(session.userId)
                          ? const []
                          : [
                              TaskButton(
                                key: Key('accept_${t.id}'),
                                primary: true,
                                label: l10n.drvAccept,
                                onPressed: () => cubit.run(
                                  (r) => r.driverRespond(
                                    t.id,
                                    driverId: session.userId,
                                    response: const AcceptTask(),
                                  ),
                                ),
                              ),
                              TaskButton(
                                key: Key('reject_${t.id}'),
                                label: l10n.drvReject,
                                onPressed: () => cubit.run(
                                  (r) => r.driverRespond(
                                    t.id,
                                    driverId: session.userId,
                                    response: const RejectTask(),
                                  ),
                                ),
                              ),
                              TaskButton(
                                key: Key('counter_${t.id}'),
                                label: l10n.drvCounter,
                                onPressed: () => _counter(context, t.id),
                              ),
                            ],
                    ),
                  const SizedBox(height: AppSpacing.sm),
                  Text(l10n.trSampleNote, style: AppTextStyles.bodySmall),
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
              );
            },
          ),
        ),
      ),
    );
  }
}
