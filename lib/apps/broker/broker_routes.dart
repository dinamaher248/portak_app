import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../core/l10n/l10n.dart';
import '../../core/navigation/navigation.dart';
import '../../shared/account/simple_account_page.dart';
import '../../shared/auth/auth.dart';
import 'broker_config.dart';
import 'clearance/data/mock_clearance_repository.dart';
import 'clearance/domain/clearance.dart';
import 'clearance/presentation/broker_home_page.dart';
import 'clearance/presentation/clearance_cubit.dart';
import 'clearance/presentation/clearance_detail_page.dart';

/// Every address of the Portak Broker build.
///
/// - `/` clearance requests
/// - `/clearance/:id` one request (documents, duties, clearance)
/// - `/account`
///
/// Every data source can be replaced (the real API comes in through these);
/// the default is the mock one.
List<RouteBase> brokerRoutes({
  AuthRepository Function()? authFactory,
  ClearanceRepository? clearanceRepository,
}) {
  final clearance = clearanceRepository ?? MockClearanceRepository();

  return [
    authShellRoute(
      config: brokerConfig,
      repositoryFactory: authFactory ?? MockAuthRepository.new,
      builder: (context, state, session, child) {
        final l10n = context.l10n;
        // One cubit for the list and the detail screen.
        return BlocProvider(
          create: (_) => ClearanceCubit(clearance)..load(),
          child: Builder(
            builder: (context) => buildTabShell(
              context: context,
              state: state,
              child: child,
              tabs: [
                TabDestination(
                  path: '/',
                  label: l10n.navClearance,
                  icon: Icons.assignment_turned_in_outlined,
                  keyName: 'clearance',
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
          builder: (context, state) => BrokerHomePage(
            config: brokerConfig,
            session: SessionScope.of(context),
            repository: clearance,
          ),
          routes: [
            GoRoute(
              path: 'clearance/:id',
              builder: (context, state) =>
                  ClearanceDetailPage(caseId: state.pathParameters['id']!),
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
