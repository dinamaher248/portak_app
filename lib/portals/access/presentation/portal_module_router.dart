import 'package:flutter/widgets.dart';

import '../../admin/admin_module_page.dart';
import '../../china_partner/china_partner_module_page.dart';
import '../../storage_partner/storage_partner_module_page.dart';
import '../../shell/portal_module_page.dart';
import '../domain/portal_id.dart';

/// Builds a portal's module screen for the person [granteeId].
typedef PortalModuleBuilder = Widget Function(PortalId portal, String granteeId);

/// The module screen for a portal.
Widget moduleFor(PortalId portal) {
  switch (portal) {
    case PortalId.admin:
      return const AdminModulePage();
    case PortalId.chinaPartner:
      return const ChinaPartnerModulePage();
    case PortalId.storagePartner:
      return const StoragePartnerModulePage();
    case PortalId.transportCompany:
      return const PortalModulePage(portal: PortalId.transportCompany);
  }
}
