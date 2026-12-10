import 'portal_access_grant.dart';

/// Where portal grants come from. Only a mock exists until the API contract
/// is approved.
abstract interface class PortalAccessRepository {
  /// Every grant recorded for [granteeId], active or withdrawn.
  Future<List<PortalAccessGrant>> grantsFor(String granteeId);
}
