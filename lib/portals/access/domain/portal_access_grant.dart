import 'package:equatable/equatable.dart';

import 'portal_id.dart';

enum GrantStatus { active, withdrawn }

/// One administrator decision: [granteeName] may open [portal]. Withdrawing
/// keeps the record and changes [status]. This is a UI proposal, not an API
/// contract; the backend must enforce every grant.
class PortalAccessGrant extends Equatable {
  const PortalAccessGrant({
    required this.granteeId,
    required this.granteeName,
    required this.portal,
    required this.status,
    required this.grantedBy,
    required this.grantedAt,
  });

  final String granteeId;
  final String granteeName;
  final PortalId portal;
  final GrantStatus status;

  /// Name of the administrator who granted it.
  final String grantedBy;
  final DateTime grantedAt;

  bool get isActive => status == GrantStatus.active;

  @override
  List<Object?> get props =>
      [granteeId, granteeName, portal, status, grantedBy, grantedAt];
}
