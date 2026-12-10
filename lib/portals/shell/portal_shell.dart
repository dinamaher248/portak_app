import 'package:flutter/widgets.dart';

import '../../shared/transport/data/mock_transport_repository.dart';
import '../admin/access/access_admin.dart';
import '../admin/admin_module_page.dart';
import '../transport_company/transport_company_page.dart';
import '../access/domain/portal_id.dart';
import '../access/presentation/portal_module_router.dart';

import '../../shared/auth/auth.dart';
import '../access/data/mock_portal_access_repository.dart';
import '../access/domain/portal_access_repository.dart';
import '../access/presentation/portal_home_page.dart';
import 'portal_config.dart';

/// First screen of the portals build: mock sign-in, then only the portals
/// granted to the person who signed in.
class PortalShell extends StatefulWidget {
  const PortalShell({super.key, this.accessRepository});

  /// For tests; the default is the mock grants.
  final PortalAccessRepository? accessRepository;

  @override
  State<PortalShell> createState() => _PortalShellState();
}

class _PortalShellState extends State<PortalShell> {
  // One copy shared by the Admin office screen and the company screen, so
  // an offer made in one shows in the other.
  final MockTransportRepository _transport = MockTransportRepository();

  final MockAccessAdminRepository _access = MockAccessAdminRepository();

  Widget _module(PortalId portal, String granteeId) {
    switch (portal) {
      case PortalId.admin:
        return AdminModulePage(
          transport: _transport,
          access: _access,
          actor: granteeId,
        );
      case PortalId.transportCompany:
        return TransportCompanyPage(
          companyId: granteeId,
          repository: _transport,
        );
      default:
        return moduleFor(portal);
    }
  }

  @override
  Widget build(BuildContext context) {
    return SignInGate(
      config: portalConfig,
      repositoryFactory: MockAuthRepository.new,
      signedInBuilder: (context, session) => PortalHomePage(
        repository: widget.accessRepository ?? MockPortalAccessRepository(),
        granteeId: session.userId,
        actions: const [SignOutButton()],
        moduleBuilder: _module,
      ),
    );
  }
}
