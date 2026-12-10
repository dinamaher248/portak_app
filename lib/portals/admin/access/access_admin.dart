import '../../access/domain/portal_access_grant.dart';
import '../../access/domain/portal_id.dart';

/// What the administrator can do with grants: list them, withdraw one, grant
/// one again. Adding a brand-new person is OPEN (how a person is identified
/// is not decided). A UI proposal, not an API contract; the backend must
/// enforce every grant.
abstract interface class AccessAdminRepository {
  Future<List<PortalAccessGrant>> grants();

  Future<void> withdraw(String granteeId, PortalId portal);

  Future<void> grantAgain(String granteeId, PortalId portal, String actor);
}

class MockAccessAdminRepository implements AccessAdminRepository {
  MockAccessAdminRepository({
    this.latency = const Duration(milliseconds: 100),
    List<PortalAccessGrant>? seeds,
  }) : _grants = List.of(seeds ?? _samples);

  final Duration latency;
  final List<PortalAccessGrant> _grants;

  // SAMPLE people; names and dates are invented.
  static final List<PortalAccessGrant> _samples = [
    PortalAccessGrant(
      granteeId: 'demo-china',
      granteeName: 'Demo China partner',
      portal: PortalId.chinaPartner,
      status: GrantStatus.active,
      grantedBy: 'Demo administrator',
      grantedAt: DateTime(2026, 12, 1),
    ),
    PortalAccessGrant(
      granteeId: 'demo-storage',
      granteeName: 'Demo storage partner',
      portal: PortalId.storagePartner,
      status: GrantStatus.active,
      grantedBy: 'Demo administrator',
      grantedAt: DateTime(2026, 12, 1),
    ),
    PortalAccessGrant(
      granteeId: 'demo-transport',
      granteeName: 'Demo transport company',
      portal: PortalId.transportCompany,
      status: GrantStatus.active,
      grantedBy: 'Demo administrator',
      grantedAt: DateTime(2026, 12, 1),
    ),
    PortalAccessGrant(
      granteeId: 'demo-withdrawn',
      granteeName: 'Demo former partner',
      portal: PortalId.chinaPartner,
      status: GrantStatus.withdrawn,
      grantedBy: 'Demo administrator',
      grantedAt: DateTime(2026, 12, 1),
    ),
  ];

  int _index(String id, PortalId portal) =>
      _grants.indexWhere((g) => g.granteeId == id && g.portal == portal);

  PortalAccessGrant _with(PortalAccessGrant g, GrantStatus s, String by) =>
      PortalAccessGrant(
        granteeId: g.granteeId,
        granteeName: g.granteeName,
        portal: g.portal,
        status: s,
        grantedBy: by,
        grantedAt: g.grantedAt,
      );

  @override
  Future<List<PortalAccessGrant>> grants() async {
    await Future<void>.delayed(latency);
    return List.unmodifiable(_grants);
  }

  @override
  Future<void> withdraw(String granteeId, PortalId portal) async {
    await Future<void>.delayed(latency);
    final i = _index(granteeId, portal);
    if (i < 0) return;
    // The record stays; only its status changes.
    _grants[i] = _with(_grants[i], GrantStatus.withdrawn, _grants[i].grantedBy);
  }

  @override
  Future<void> grantAgain(
    String granteeId,
    PortalId portal,
    String actor,
  ) async {
    await Future<void>.delayed(latency);
    final i = _index(granteeId, portal);
    if (i < 0) return;
    _grants[i] = _with(_grants[i], GrantStatus.active, actor);
  }
}
