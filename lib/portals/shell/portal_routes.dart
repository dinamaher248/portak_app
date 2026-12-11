import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';

import '../../shared/auth/auth.dart';
import '../../shared/transport/data/mock_transport_repository.dart';
import '../../shared/transport/domain/transport_repository.dart';
import '../access/data/mock_portal_access_repository.dart';
import '../access/domain/portal_access_repository.dart';
import '../access/domain/portal_id.dart';
import '../access/presentation/portal_guard.dart';
import '../access/presentation/portal_home_page.dart';
import '../admin/access/access_admin.dart';
import '../admin/admin_module_page.dart';
import '../china_partner/china_partner_module_page.dart';
import '../partners/domain/partner_jobs.dart';
import '../storage_partner/storage_partner_module_page.dart';
import '../transport_company/transport_company_page.dart';
import 'portal_config.dart';

/// Every address of the portals build.
///
/// - `/` the portals granted to the person signed in
/// - `/portal/:name` one portal (admin, chinaPartner, storagePartner,
///   transportCompany), opened only with an active grant
///
/// Every data source can be replaced (the real API comes in through these);
/// the default is the mock one.
List<RouteBase> portalRoutes({
  AuthRepository Function()? authFactory,
  PortalAccessRepository? accessRepository,
  TransportRepository? transportRepository,
  AccessAdminRepository? accessAdminRepository,
  PartnerJobsRepository? chinaJobsRepository,
  PartnerJobsRepository? storageJobsRepository,
}) {
  final access = accessRepository ?? MockPortalAccessRepository();
  // One copy shared by the Admin office screen and the company screen, so an
  // offer made in one shows in the other.
  final transport = transportRepository ?? MockTransportRepository();
  final accessAdmin = accessAdminRepository ?? MockAccessAdminRepository();

  Widget module(PortalId portal, String granteeId) {
    switch (portal) {
      case PortalId.admin:
        return AdminModulePage(
          transport: transport,
          access: accessAdmin,
          actor: granteeId,
        );
      case PortalId.transportCompany:
        return TransportCompanyPage(
          companyId: granteeId,
          repository: transport,
        );
      case PortalId.chinaPartner:
        return ChinaPartnerModulePage(repository: chinaJobsRepository);
      case PortalId.storagePartner:
        return StoragePartnerModulePage(repository: storageJobsRepository);
    }
  }

  return [
    authShellRoute(
      config: portalConfig,
      repositoryFactory: authFactory ?? MockAuthRepository.new,
      builder: (context, state, session, child) => child,
      routes: [
        GoRoute(
          path: '/',
          builder: (context, state) => PortalHomePage(
            repository: access,
            granteeId: SessionScope.of(context).userId,
            actions: const [SignOutButton()],
            moduleBuilder: module,
            onOpen: (portal) => context.push('/portal/${portal.name}'),
          ),
        ),
        GoRoute(
          path: '/portal/:name',
          builder: (context, state) {
            final name = state.pathParameters['name'];
            PortalId? portal;
            for (final p in PortalId.values) {
              if (p.name == name) portal = p;
            }
            final granteeId = SessionScope.of(context).userId;
            return PortalGuard(
              repository: access,
              granteeId: granteeId,
              portal: portal,
              builder: (portal) => module(portal, granteeId),
            );
          },
        ),
      ],
    ),
  ];
}
