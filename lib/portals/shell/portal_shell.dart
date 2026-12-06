import 'package:flutter/widgets.dart';

import '../../core/app/app.dart';
import 'portal_config.dart';

/// Placeholder home of the portals build. Access management and the portal
/// modules arrive in a later stage.
class PortalShell extends StatelessWidget {
  const PortalShell({super.key});

  @override
  Widget build(BuildContext context) =>
      const PlaceholderPage(config: portalConfig);
}
