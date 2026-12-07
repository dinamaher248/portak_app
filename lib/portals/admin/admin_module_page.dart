import 'package:flutter/widgets.dart';

import '../access/domain/portal_id.dart';
import '../shell/portal_module_page.dart';

/// Admin Dashboard module. Its screens arrive in Stage 3.7.
class AdminModulePage extends StatelessWidget {
  const AdminModulePage({super.key});

  @override
  Widget build(BuildContext context) =>
      const PortalModulePage(portal: PortalId.admin);
}
