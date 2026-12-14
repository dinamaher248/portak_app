import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/app/app_config.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../../../shared/auth/auth.dart';
import '../../account/presentation/broker_account_tab.dart';
import '../../home/presentation/broker_home_tab.dart';
import '../domain/clearance.dart';
import 'broker_documents_tab.dart';
import 'broker_tasks_tab.dart';
import 'clearance_cubit.dart';

/// Signed-in shell of the broker app: four tabs drawn to the reference
/// (home, tasks, documents, account). Presentation only; the clearance
/// repository stays the source of data.
class BrokerHomePage extends StatelessWidget {
  const BrokerHomePage({
    super.key,
    required this.config,
    required this.session,
    required this.repository,
  });

  final AppConfig config;
  final AuthSession session;
  final ClearanceRepository repository;

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) => ClearanceCubit(repository)..load(),
      child: _BrokerShellView(session: session),
    );
  }
}

class _BrokerShellView extends StatefulWidget {
  const _BrokerShellView({required this.session});

  final AuthSession session;

  @override
  State<_BrokerShellView> createState() => _BrokerShellViewState();
}

class _BrokerShellViewState extends State<_BrokerShellView> {
  int _tab = 0;

  void _select(int index) {
    if (_tab == index) return;
    setState(() => _tab = index);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return BlocBuilder<ClearanceCubit, ClearanceState>(
      builder: (context, state) {
        final open =
            state.cases.where((c) => c.status != ClearanceStatus.cleared).length;
        final cleared = state.cases
            .where((c) => c.status == ClearanceStatus.cleared)
            .length;
        return Scaffold(
          backgroundColor: AppColors.pageBackground,
          body: IndexedStack(
            index: _tab,
            children: [
              BrokerHomeTab(
                session: widget.session,
                cases: state.cases,
                onOpenCase: (c) => openCase(context, c),
                onShowAll: () => _select(1),
                onNotifications: () => showNotBuilt(context),
              ),
              BrokerTasksTab(state: state),
              BrokerDocumentsTab(cases: state.cases),
              BrokerAccountTab(
                session: widget.session,
                caseCount: state.cases.length,
                clearedCount: cleared,
                onSignOut: () => context.read<AuthCubit>().signOut(),
              ),
            ],
          ),
          bottomNavigationBar: AppKitNav(
            currentIndex: _tab,
            onTap: _select,
            itemKeys: const [
              Key('brk_tab_0'),
              Key('brk_tab_1'),
              Key('brk_tab_2'),
              Key('nav_account'),
            ],
            items: [
              AppNavItemData(icon: LucideIcons.house, label: l10n.brkNavHome),
              AppNavItemData(
                icon: LucideIcons.fileCheck,
                label: l10n.brkNavTasks,
                badge: open,
              ),
              AppNavItemData(icon: LucideIcons.upload, label: l10n.brkNavDocs),
              AppNavItemData(icon: LucideIcons.user, label: l10n.brkNavAccount),
            ],
          ),
        );
      },
    );
  }
}
