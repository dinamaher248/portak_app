import '../../../core/l10n/l10n.dart';
import '../domain/portal_id.dart';

extension PortalIdName on PortalId {
  String displayName(AppLocalizations l10n) {
    switch (this) {
      case PortalId.admin:
        return l10n.portalNameAdmin;
      case PortalId.chinaPartner:
        return l10n.portalNameChina;
      case PortalId.storagePartner:
        return l10n.portalNameStorage;
      case PortalId.transportCompany:
        return l10n.portalNameTransport;
    }
  }
}
