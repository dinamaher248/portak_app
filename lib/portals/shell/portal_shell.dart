import 'package:flutter/widgets.dart';

import '../access/data/mock_portal_access_repository.dart';
import '../access/presentation/portal_home_page.dart';

/// First screen of the portals build. Sign-in is added in Stage 3.1; until
/// then nobody is signed in, so the list of portals is empty.
class PortalShell extends StatelessWidget {
  const PortalShell({super.key});

  @override
  Widget build(BuildContext context) =>
      PortalHomePage(repository: MockPortalAccessRepository());
}
