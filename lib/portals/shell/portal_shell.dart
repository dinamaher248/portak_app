import 'package:flutter/widgets.dart';

import '../../shared/auth/auth.dart';
import '../access/data/mock_portal_access_repository.dart';
import '../access/presentation/portal_home_page.dart';
import 'portal_config.dart';

/// First screen of the portals build: mock sign-in, then only the portals
/// granted to the person who signed in.
class PortalShell extends StatelessWidget {
  const PortalShell({super.key});

  @override
  Widget build(BuildContext context) {
    return SignInGate(
      config: portalConfig,
      repositoryFactory: MockAuthRepository.new,
      signedInBuilder: (context, session) => PortalHomePage(
        repository: MockPortalAccessRepository(),
        granteeId: session.userId,
        actions: const [SignOutButton()],
      ),
    );
  }
}
