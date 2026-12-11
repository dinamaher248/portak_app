import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../core/l10n/l10n.dart';
import '../../core/theme/theme.dart';
import '../../shared/transport/domain/transport_repository.dart';
import '../../shared/transport/domain/transport_task.dart';
import '../../shared/transport/presentation/tasks_cubit.dart';
import '../../shared/transport/presentation/transport_widgets.dart';

/// Transport company module: answer the office's offers (accepting is final,
/// there is no counter price), assign a driver before the deadline, and watch
/// the tasks in progress.
class TransportCompanyPage extends StatelessWidget {
  const TransportCompanyPage({
    super.key,
    required this.companyId,
    required this.repository,
  });

  final String companyId;
  final TransportRepository repository;

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) => TasksCubit(repository)..load(),
      child: _CompanyView(companyId: companyId),
    );
  }
}

class _CompanyView extends StatelessWidget {
  const _CompanyView({required this.companyId});

  final String companyId;

  Future<void> _chooseDriver(BuildContext context, TasksState state, String taskId) async {
    final l10n = context.l10n;
    final cubit = context.read<TasksCubit>();
    final chosen = await showDialog<String>(
      context: context,
      builder: (_) => BlocProvider.value(
        value: cubit,
        // Read the drivers when the dialog is drawn, so it always shows the
        // latest list.
        child: BlocBuilder<TasksCubit, TasksState>(
          builder: (context, live) {
            final drivers = live.parties
                .where((p) =>
                    p.kind == PartyKind.companyDriver &&
                    p.companyId == companyId)
                .toList();
            return SimpleDialog(
              key: const Key('driver_dialog'),
              title: Text(l10n.coChooseDriver),
              children: [
                for (final d in drivers)
                  SimpleDialogOption(
                    key: Key('driver_${d.id}'),
                    padding: const EdgeInsets.symmetric(
                      horizontal: AppSpacing.section,
                      vertical: AppSpacing.betweenCards,
                    ),
                    onPressed: () => Navigator.of(context).pop(d.id),
                    child: Text(d.name),
                  ),
              ],
            );
          },
        ),
      ),
    );
    if (chosen == null) return;
    await cubit.run(
      (r) => r.assignDriver(taskId, companyId: companyId, driverId: chosen),
    );
  }

  Widget _list(List<Widget> items, AppLocalizations l10n) => ListView(
        padding: const EdgeInsets.all(AppSpacing.screen),
        children: items.isEmpty
            ? [Text(l10n.trEmpty, key: const Key('company_empty'))]
            : items,
      );

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<TasksCubit>();
    return BlocBuilder<TasksCubit, TasksState>(
      builder: (context, state) {
        final mine = state.tasks.where((t) => t.assigneeId == companyId).toList();
        final offers = mine.where((t) => t.status == TaskStatus.offered).toList();
        final assign =
            mine.where((t) => t.status == TaskStatus.companyAccepted).toList();
        final active = mine
            .where(
              (t) =>
                  t.status == TaskStatus.driverAssigned ||
                  t.status == TaskStatus.counterPending ||
                  t.status == TaskStatus.accepted,
            )
            .toList();
        return DefaultTabController(
          length: 3,
          child: Scaffold(
            key: const Key('company_page'),
            appBar: AppBar(
              title: Text(l10n.coTitle),
              bottom: TabBar(
                tabs: [
                  Tab(key: const Key('company_tab_offers'), text: l10n.coTabOffers),
                  Tab(key: const Key('company_tab_assign'), text: l10n.coTabAssign),
                  Tab(key: const Key('company_tab_active'), text: l10n.coTabActive),
                ],
              ),
            ),
            body: Column(
              children: [
                TransportErrorBanner(state),
                Expanded(
                  child: state.loading
                      ? const Center(child: CircularProgressIndicator())
                      : TabBarView(
                          children: [
                            _list([
                              for (final t in offers)
                                TaskCard(
                                  task: t,
                                  actions: [
                                    TaskButton(
                                      key: Key('co_accept_${t.id}'),
                                      primary: true,
                                      label: l10n.coAcceptOffer,
                                      onPressed: () => cubit.run(
                                        (r) => r.companyRespond(
                                          t.id,
                                          companyId: companyId,
                                          accept: true,
                                        ),
                                      ),
                                    ),
                                    TaskButton(
                                      key: Key('co_reject_${t.id}'),
                                      label: l10n.coRejectOffer,
                                      onPressed: () => cubit.run(
                                        (r) => r.companyRespond(
                                          t.id,
                                          companyId: companyId,
                                          accept: false,
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                            ], l10n),
                            _list([
                              for (final t in assign)
                                TaskCard(
                                  task: t,
                                  actions: [
                                    if (t.assignDeadline != null)
                                      _TimeLeft(task: t),
                                    TaskButton(
                                      key: Key('co_assign_${t.id}'),
                                      primary: true,
                                      label: l10n.coAssignDriver,
                                      onPressed: () =>
                                          _chooseDriver(context, state, t.id),
                                    ),
                                  ],
                                ),
                            ], l10n),
                            _list([
                              for (final t in active) TaskCard(task: t),
                            ], l10n),
                          ],
                        ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

class _TimeLeft extends StatelessWidget {
  const _TimeLeft({required this.task});

  final TransportTask task;

  @override
  Widget build(BuildContext context) {
    final left = task.assignDeadline!.difference(DateTime.now());
    final minutes = left.isNegative ? 0 : left.inMinutes + 1;
    return Text(
      context.l10n.coTimeLeft('$minutes'),
      key: Key('co_time_left_${task.id}'),
    );
  }
}
