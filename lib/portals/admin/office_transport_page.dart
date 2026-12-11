import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../core/l10n/l10n.dart';
import '../../core/theme/theme.dart';
import '../../shared/transport/domain/transport_repository.dart';
import '../../shared/transport/domain/transport_task.dart';
import '../../shared/transport/presentation/tasks_cubit.dart';
import '../../shared/transport/presentation/transport_labels.dart';
import '../../shared/transport/presentation/transport_widgets.dart';

/// Office and Admin: offer queued tasks one at a time to a company or an
/// independent driver, decide counter prices, and set the driver assignment
/// deadline.
class OfficeTransportPage extends StatelessWidget {
  const OfficeTransportPage({super.key, required this.repository});

  final TransportRepository repository;

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) => TasksCubit(repository)..load(),
      child: const _OfficeView(),
    );
  }
}

class _OfficeView extends StatelessWidget {
  const _OfficeView();

  Future<void> _offer(BuildContext context, TasksState state, String taskId) async {
    final l10n = context.l10n;
    final cubit = context.read<TasksCubit>();
    final chosen = await showDialog<String>(
      context: context,
      builder: (_) => BlocProvider.value(
        value: cubit,
        // Read the parties when the dialog is drawn, so it always shows the
        // latest list.
        child: BlocBuilder<TasksCubit, TasksState>(
          builder: (context, live) => SimpleDialog(
            key: const Key('party_dialog'),
            title: Text(l10n.offChooseParty),
            children: [
              for (final p in live.parties.where((p) => p.canReceiveOffer))
                SimpleDialogOption(
                  key: Key('party_${p.id}'),
                  padding: const EdgeInsets.symmetric(
                    horizontal: AppSpacing.section,
                    vertical: AppSpacing.betweenCards,
                  ),
                  onPressed: () => Navigator.of(context).pop(p.id),
                  child: Text('${p.name} · ${l10n.partyKindLabel(p.kind)}'),
                ),
            ],
          ),
        ),
      ),
    );
    if (chosen == null) return;
    await cubit.run((r) => r.offer(taskId, partyId: chosen));
  }

  Future<void> _modify(BuildContext context, String taskId) async {
    final l10n = context.l10n;
    final cubit = context.read<TasksCubit>();
    final price = await askPrice(
      context,
      title: l10n.offModifyPrice,
      label: l10n.offNewPrice,
      sendLabel: l10n.offSend,
    );
    if (price == null) return;
    await cubit.run((r) => r.modifyPrice(taskId, price: price));
  }

  Widget _list(List<Widget> items, AppLocalizations l10n) => ListView(
        padding: const EdgeInsets.all(AppSpacing.screen),
        children: items.isEmpty
            ? [Text(l10n.trEmpty, key: const Key('office_empty'))]
            : items,
      );

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<TasksCubit>();
    return BlocBuilder<TasksCubit, TasksState>(
      builder: (context, state) {
        final queue = state.tasks
            .where((t) => t.status == TaskStatus.reassignmentQueue)
            .toList();
        final counters = state.tasks
            .where((t) => t.status == TaskStatus.counterPending)
            .toList();
        return DefaultTabController(
          length: 4,
          child: Scaffold(
            key: const Key('office_page'),
            appBar: AppBar(
              title: Text(l10n.offTitle),
              bottom: TabBar(
                isScrollable: true,
                tabs: [
                  Tab(key: const Key('office_tab_queue'), text: l10n.offTabQueue),
                  Tab(key: const Key('office_tab_counters'), text: l10n.offTabCounters),
                  Tab(key: const Key('office_tab_all'), text: l10n.offTabAll),
                  Tab(key: const Key('office_tab_settings'), text: l10n.offTabSettings),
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
                              for (final t in queue)
                                TaskCard(
                                  task: t,
                                  actions: [
                                    TaskButton(
                                      key: Key('offer_${t.id}'),
                                      primary: true,
                                      label: l10n.offOfferTo,
                                      onPressed: () => _offer(context, state, t.id),
                                    ),
                                  ],
                                ),
                            ], l10n),
                            _list([
                              for (final t in counters)
                                TaskCard(
                                  task: t,
                                  actions: [
                                    TaskButton(
                                      key: Key('counter_accept_${t.id}'),
                                      primary: true,
                                      label: l10n.offAcceptCounter,
                                      onPressed: () =>
                                          cubit.run((r) => r.acceptCounter(t.id)),
                                    ),
                                    TaskButton(
                                      key: Key('counter_modify_${t.id}'),
                                      label: l10n.offModifyPrice,
                                      onPressed: () => _modify(context, t.id),
                                    ),
                                    TaskButton(
                                      key: Key('counter_decline_${t.id}'),
                                      label: l10n.offDeclineCounter,
                                      onPressed: () =>
                                          cubit.run((r) => r.declineCounter(t.id)),
                                    ),
                                  ],
                                ),
                            ], l10n),
                            _list([for (final t in state.tasks) TaskCard(task: t)], l10n),
                            _DeadlineSettings(deadline: state.deadline),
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

class _DeadlineSettings extends StatefulWidget {
  const _DeadlineSettings({required this.deadline});

  final Duration deadline;

  @override
  State<_DeadlineSettings> createState() => _DeadlineSettingsState();
}

class _DeadlineSettingsState extends State<_DeadlineSettings> {
  late final TextEditingController _minutes =
      TextEditingController(text: '${widget.deadline.inMinutes}');
  bool _invalid = false;
  bool _saved = false;

  @override
  void dispose() {
    _minutes.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final value = int.tryParse(_minutes.text.trim());
    if (value == null || value < 1) {
      setState(() {
        _invalid = true;
        _saved = false;
      });
      return;
    }
    final cubit = context.read<TasksCubit>();
    await cubit.run((r) => r.setAssignmentDeadline(Duration(minutes: value)));
    if (mounted) {
      setState(() {
        _invalid = false;
        _saved = true;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return ListView(
      padding: const EdgeInsets.all(AppSpacing.screen),
      children: [
        Text(l10n.offDeadlineTitle, style: AppTextStyles.sectionTitle),
        const SizedBox(height: AppSpacing.sm),
        Text(l10n.offDeadlineNote, style: AppTextStyles.bodySmall),
        const SizedBox(height: AppSpacing.betweenCards),
        TextField(
          key: const Key('deadline_input'),
          controller: _minutes,
          keyboardType: TextInputType.number,
          textDirection: TextDirection.ltr,
          decoration: InputDecoration(
            labelText: l10n.offDeadlineTitle,
            errorText: _invalid ? l10n.offDeadlineInvalid : null,
          ),
        ),
        const SizedBox(height: AppSpacing.betweenCards),
        ElevatedButton(
          key: const Key('deadline_save'),
          style: ElevatedButton.styleFrom(
            minimumSize: const Size.fromHeight(AppSizes.button),
          ),
          onPressed: _save,
          child: Text(l10n.offSave),
        ),
        if (_saved)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.sm),
            child: Text(l10n.offSaved, key: const Key('deadline_saved')),
          ),
      ],
    );
  }
}
