import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../core/l10n/l10n.dart';
import '../../core/navigation/navigation.dart';
import '../../shared/account/simple_account_page.dart';
import '../../shared/auth/auth.dart';
import '../../shared/transport/data/mock_transport_repository.dart';
import '../../shared/transport/domain/transport_repository.dart';
import 'drivers_config.dart';
import 'tasks/drivers_home_page.dart';
import 'trip/data/mock_trip_repository.dart';
import 'trip/domain/trip.dart';
import 'trip/presentation/trips_cubit.dart';
import 'trip/presentation/trips_page.dart';

/// Every address of the Portak Drivers build.
///
/// - `/` assigned tasks
/// - `/trips`, `/trips/:id` trips and one trip (steps, proof of delivery)
/// - `/account`
///
/// Every data source can be replaced (the real API comes in through these);
/// the default is the mock one.
List<RouteBase> driversRoutes({
  AuthRepository Function()? authFactory,
  TransportRepository? transportRepository,
  TripRepository? tripRepository,
}) {
  final transport = transportRepository ?? MockTransportRepository();
  final trips = tripRepository ?? MockTripRepository();

  return [
    authShellRoute(
      config: driversConfig,
      repositoryFactory: authFactory ?? MockAuthRepository.new,
      builder: (context, state, session, child) {
        final l10n = context.l10n;
        // One trips cubit for the list and the detail screen.
        return BlocProvider(
          create: (_) => TripsCubit(trips, session.userId)..load(),
          child: Builder(
            builder: (context) => buildTabShell(
              context: context,
              state: state,
              child: child,
              tabs: [
                TabDestination(
                  path: '/',
                  label: l10n.navTasks,
                  icon: Icons.assignment_outlined,
                  keyName: 'tasks',
                ),
                TabDestination(
                  path: '/trips',
                  label: l10n.navTrips,
                  icon: Icons.route_outlined,
                  keyName: 'trips',
                ),
                TabDestination(
                  path: '/account',
                  label: l10n.accNav,
                  icon: Icons.person_outline,
                  keyName: 'account',
                ),
              ],
            ),
          ),
        );
      },
      routes: [
        GoRoute(
          path: '/',
          builder: (context, state) => DriversHomePage(
            config: driversConfig,
            session: SessionScope.of(context),
            repository: transport,
            trips: trips,
          ),
        ),
        GoRoute(
          path: '/trips',
          builder: (context, state) => const TripsPage(),
          routes: [
            GoRoute(
              path: ':id',
              builder: (context, state) =>
                  TripDetailPage(tripId: state.pathParameters['id']!),
            ),
          ],
        ),
        GoRoute(
          path: '/account',
          builder: (context, state) => const SimpleAccountPage(),
        ),
      ],
    ),
  ];
}
