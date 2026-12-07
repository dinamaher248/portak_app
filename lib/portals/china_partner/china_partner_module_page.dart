import 'package:flutter/widgets.dart';

import '../access/domain/portal_id.dart';
import '../shell/portal_module_page.dart';

/// China Partner module (Import Path 1 only). Its screens arrive in
/// Stage 3.7.
class ChinaPartnerModulePage extends StatelessWidget {
  const ChinaPartnerModulePage({super.key});

  @override
  Widget build(BuildContext context) =>
      const PortalModulePage(portal: PortalId.chinaPartner);
}
