import '../../../core/demo/demo_mode.dart';
import '../domain/portal_access_grant.dart';
import '../domain/portal_access_repository.dart';
import '../domain/portal_id.dart';

/// Sample grants for demo mode. Outside demo mode nothing is granted, so the
/// screens show their empty state. Names and dates are invented.
class MockPortalAccessRepository implements PortalAccessRepository {
  MockPortalAccessRepository({
    bool? demo,
    this.latency = const Duration(milliseconds: 400),
  }) : demo = demo ?? DemoMode.enabled;

  final bool demo;
  final Duration latency;

  static final DateTime _sampleDate = DateTime(2026, 12, 1);

  static final List<PortalAccessGrant> _samples = [
    PortalAccessGrant(
      granteeId: 'demo-admin',
      granteeName: 'Demo administrator',
      portal: PortalId.admin,
      status: GrantStatus.active,
      grantedBy: 'Demo owner',
      grantedAt: _sampleDate,
    ),
    PortalAccessGrant(
      granteeId: 'demo-china',
      granteeName: 'Demo China partner',
      portal: PortalId.chinaPartner,
      status: GrantStatus.active,
      grantedBy: 'Demo administrator',
      grantedAt: _sampleDate,
    ),
    PortalAccessGrant(
      granteeId: 'demo-storage',
      granteeName: 'Demo storage partner',
      portal: PortalId.storagePartner,
      status: GrantStatus.active,
      grantedBy: 'Demo administrator',
      grantedAt: _sampleDate,
    ),
    PortalAccessGrant(
      granteeId: 'demo-transport',
      granteeName: 'Demo transport company',
      portal: PortalId.transportCompany,
      status: GrantStatus.active,
      grantedBy: 'Demo administrator',
      grantedAt: _sampleDate,
    ),
    // Withdrawn on purpose: a withdrawn grant must not open anything.
    PortalAccessGrant(
      granteeId: 'demo-withdrawn',
      granteeName: 'Demo former partner',
      portal: PortalId.chinaPartner,
      status: GrantStatus.withdrawn,
      grantedBy: 'Demo administrator',
      grantedAt: _sampleDate,
    ),
  ];

  @override
  Future<List<PortalAccessGrant>> grantsFor(String granteeId) async {
    await Future<void>.delayed(latency);
    if (!demo) return const [];
    return _samples.where((g) => g.granteeId == granteeId).toList();
  }
}
