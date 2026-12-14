import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/app/app_config.dart';
import '../../../core/icons/lucide_icons.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../../../core/widgets/app_kit.dart';
import '../../../shared/auth/auth.dart';
import '../../../shared/transport/domain/transport_repository.dart';
import '../../../shared/transport/domain/transport_task.dart';
import '../../../shared/transport/presentation/tasks_cubit.dart';
import '../account/presentation/driver_account_tab.dart';
import '../earnings/presentation/driver_earnings_tab.dart';
import '../home/presentation/driver_home_tab.dart';
import '../trip/domain/trip.dart';
import '../trip/presentation/driver_trips_tab.dart';
import '../trip/presentation/trips_cubit.dart';
import '../trip/presentation/trips_page.dart';
import 'presentation/driver_tasks_tab.dart';

/// Signed-in shell of the drivers app: five tabs drawn to the reference
/// (home, tasks, trips, earnings, account). Presentation only; the tasks and
/// trips repositories already wired to the shell stay the source of data.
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
      child: _DriverShell(session: session, trips: trips),
    );
  }
}

class _DriverShell extends StatefulWidget {
  const _DriverShell({required this.session, required this.trips});

  final AuthSession session;
  final TripRepository trips;

  @override
  State<_DriverShell> createState() => _DriverShellState();
}

class _DriverShellState extends State<_DriverShell> {
  int _tab = 0;
  List<Trip>? _trips;

  @override
  void initState() {
    super.initState();
    _loadTrips();
  }

  Future<void> _loadTrips() async {
    List<Trip> loaded;
    try {
      loaded = await widget.trips.trips(widget.session.userId);
    } catch (_) {
      loaded = const <Trip>[];
    }
    if (!mounted) return;
    setState(() => _trips = loaded);
  }

  void _select(int index) {
    if (_tab == index) return;
    setState(() => _tab = index);
  }

  Future<void> _openTripsPage() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        // The trips screen reads its cubit from above (the drivers routes
        // build one the same way), so opening it from here provides one.
        builder: (_) => BlocProvider(
          create: (_) =>
              TripsCubit(widget.trips, widget.session.userId)..load(),
          child: const TripsPage(),
        ),
      ),
    );
    if (mounted) await _loadTrips();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return BlocBuilder<TasksCubit, TasksState>(
      builder: (context, state) {
        final mine = state.tasks
            .where((t) => t.involvesDriver(widget.session.userId))
            .toList(growable: false);
        final awaiting = mine
            .where((t) => t.awaitsDriver(widget.session.userId))
            .length;
        final available = state.tasks
            .where((t) => !t.involvesDriver(widget.session.userId))
            .length;
        final trips = _trips ?? const <Trip>[];
        final delivered = trips
            .where((t) => t.step == TripStep.delivered)
            .length;
        final acceptedTotal = mine
            .where((t) => t.status == TaskStatus.accepted)
            .fold<int>(0, (sum, t) => sum + t.price.minor);
        final acceptedCount =
            mine.where((t) => t.status == TaskStatus.accepted).length;

        return Scaffold(
          backgroundColor: AppColors.pageBackground,
          body: IndexedStack(
            index: _tab,
            children: [
              DriverHomeTab(
                session: widget.session,
                trips: trips,
                awaitingCount: awaiting,
                availableCount: available,
                onOpenTrips: () => _select(2),
                onShowShipments: () => _select(1),
                onNotifications: () => showNotBuilt(context),
              ),
              DriverTasksTab(state: state, session: widget.session),
              DriverTripsTab(
                trips: trips,
                loading: _trips == null,
                onOpen: (_) => _openTripsPage(),
              ),
              DriverEarningsTab(
                acceptedTotalMinor: acceptedTotal,
                acceptedCount: acceptedCount,
                trips: trips,
              ),
              DriverAccountTab(
                session: widget.session,
                taskCount: mine.length,
                deliveredTrips: delivered,
                onSignOut: () => context.read<AuthCubit>().signOut(),
              ),
            ],
          ),
          bottomNavigationBar: AppKitNav(
            currentIndex: _tab,
            onTap: _select,
            itemKeys: const [
              Key('home_tab_0'),
              Key('home_tab_1'),
              Key('nav_trips'),
              Key('home_tab_3'),
              Key('nav_account'),
            ],
            items: [
              AppNavItemData(icon: LucideIcons.house, label: l10n.drvNavHome),
              AppNavItemData(
                icon: LucideIcons.package,
                label: l10n.drvNavTasks,
                badge: awaiting,
              ),
              AppNavItemData(icon: LucideIcons.map, label: l10n.drvNavTrips),
              AppNavItemData(icon: LucideIcons.wallet, label: l10n.drvNavEarnings),
              AppNavItemData(icon: LucideIcons.user, label: l10n.drvNavAccount),
            ],
          ),
        );
      },
    );
  }
}
