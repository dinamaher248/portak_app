import 'package:flutter/widgets.dart';

import '../access/domain/portal_id.dart';
import '../shell/portal_module_page.dart';

/// Storage Partner module. Storage behaviour is unconfirmed, so its screens
/// stay isolated until the client answers the open storage questions.
class StoragePartnerModulePage extends StatelessWidget {
  const StoragePartnerModulePage({super.key});

  @override
  Widget build(BuildContext context) =>
      const PortalModulePage(portal: PortalId.storagePartner);
}
