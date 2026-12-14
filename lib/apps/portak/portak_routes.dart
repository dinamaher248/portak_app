import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../core/l10n/l10n.dart';
import '../../core/navigation/navigation.dart';
import '../../shared/auth/auth.dart';
import 'account/data/mock_account_repository.dart';
import 'account/domain/account.dart';
import 'account/presentation/account_pages.dart';
import 'portak_config.dart';
import 'shipment_request/data/mock_shipment_repository.dart';
import 'shipment_request/domain/shipment_repository.dart';
import 'shipment_request/domain/shipment_request.dart';
import 'shipment_request/presentation/portak_home_page.dart';
import 'shipment_request/presentation/shipment_request_page.dart';
import 'tracking/data/mock_tracking_repository.dart';
import 'tracking/domain/tracking.dart';
import 'tracking/presentation/shipment_detail_page.dart';
import 'tracking/presentation/shipments_page.dart';
import 'wallet/data/mock_wallet_repository.dart';
import 'wallet/domain/wallet.dart';
import 'wallet/presentation/wallet_page.dart';

/// Every address of the Portak build.
///
/// - `/` home, `/request` new request (a draft arrives as `extra`)
/// - `/tracking`, `/tracking/:id` shipments and one shipment
/// - `/wallet`
/// - `/account`, `/account/{profile,settings,support,documents}`
///
/// Every data source can be replaced (the real API comes in through these);
/// the default is the mock one. Repositories live as long as the returned
/// routes, so changes survive moving between screens.
List<RouteBase> portakRoutes({
  AuthRepository Function()? authFactory,
  ShipmentRepository? shipmentRepository,
  DocumentPicker? documentPicker,
  TrackingRepository? trackingRepository,
  WalletRepository? walletRepository,
  AccountRepository? accountRepository,
}) {
  final shipments = shipmentRepository ?? MockShipmentRepository();
  final picker = documentPicker ?? MockDocumentPicker();
  final tracking = trackingRepository ?? MockTrackingRepository();
  final wallet = walletRepository ?? MockWalletRepository();
  final account = accountRepository ?? MockAccountRepository();

  return [
    authShellRoute(
      config: portakConfig,
      repositoryFactory: authFactory ?? MockAuthRepository.new,
      builder: (context, state, session, child) {
        final l10n = context.l10n;
        return buildTabShell(
          context: context,
          state: state,
          child: child,
          tabs: [
            TabDestination(
              path: '/',
              label: l10n.navHome,
              icon: Icons.home_outlined,
              keyName: 'home',
            ),
            TabDestination(
              path: '/tracking',
              label: l10n.navTracking,
              icon: Icons.local_shipping_outlined,
              keyName: 'tracking',
            ),
            TabDestination(
              path: '/wallet',
              label: l10n.navWallet,
              icon: Icons.account_balance_wallet_outlined,
              keyName: 'wallet',
            ),
            TabDestination(
              path: '/account',
              label: l10n.accNav,
              icon: Icons.person_outline,
              keyName: 'account',
            ),
          ],
        );
      },
      routes: [
        GoRoute(
          path: '/',
          builder: (context, state) => PortakHomePage(
            config: portakConfig,
            session: SessionScope.of(context),
            repository: shipments,
            picker: picker,
            tracking: tracking,
            wallet: wallet,
            account: account,
          ),
          routes: [
            GoRoute(
              path: 'request',
              builder: (context, state) => ShipmentRequestPage(
                repository: shipments,
                picker: picker,
                draft: state.extra is ShipmentRequest
                    ? state.extra! as ShipmentRequest
                    : null,
              ),
            ),
          ],
        ),
        GoRoute(
          path: '/tracking',
          builder: (context, state) => ShipmentsPage(
            tracking: tracking,
            wallet: wallet,
            onCreate: () => context.go('/request'),
          ),
          routes: [
            GoRoute(
              path: ':id',
              builder: (context, state) => ShipmentDetailPage(
                shipmentId: state.pathParameters['id']!,
                tracking: tracking,
                wallet: wallet,
              ),
            ),
          ],
        ),
        GoRoute(
          path: '/wallet',
          builder: (context, state) => WalletPage(wallet: wallet),
        ),
        GoRoute(
          path: '/account',
          builder: (context, state) => AccountPage(
            session: SessionScope.of(context),
            repository: account,
            onSignOut: context.read<AuthCubit>().signOut,
          ),
          routes: [
            GoRoute(
              path: 'profile',
              builder: (context, state) =>
                  ProfilePage(session: SessionScope.of(context)),
            ),
            GoRoute(
              path: 'settings',
              builder: (context, state) => SettingsPage(
                onSignOut: context.read<AuthCubit>().signOut,
              ),
            ),
            GoRoute(
              path: 'support',
              builder: (context, state) => SupportPage(repository: account),
            ),
            GoRoute(
              path: 'documents',
              builder: (context, state) => DocumentsPage(repository: account),
            ),
          ],
        ),
      ],
    ),
  ];
}
