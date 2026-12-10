import '../domain/partner_jobs.dart';

/// In-memory jobs for a partner portal. Nothing is saved after closing.
class MockPartnerJobsRepository implements PartnerJobsRepository {
  MockPartnerJobsRepository({
    required List<PartnerJob> seeds,
    required this.lastStage,
    required this.canDecline,
    this.latency = const Duration(milliseconds: 200),
  }) : _jobs = {for (final j in seeds) j.id: j};

  final int lastStage;
  final bool canDecline;
  final Duration latency;
  final Map<String, PartnerJob> _jobs;

  PartnerJob _get(String id) {
    final j = _jobs[id];
    if (j == null) throw const PartnerException(PartnerError.failed);
    return j;
  }

  @override
  Future<List<PartnerJob>> jobs() async {
    await Future<void>.delayed(latency);
    return _jobs.values.toList();
  }

  @override
  Future<void> advance(String id) async {
    await Future<void>.delayed(latency);
    final j = _get(id);
    if (j.declined || j.stage >= lastStage) {
      throw const PartnerException(PartnerError.notAllowed);
    }
    _jobs[id] = j.copyWith(stage: j.stage + 1);
  }

  @override
  Future<void> decline(String id) async {
    await Future<void>.delayed(latency);
    final j = _get(id);
    if (!canDecline || j.declined || j.stage != 0) {
      throw const PartnerException(PartnerError.notAllowed);
    }
    _jobs[id] = j.copyWith(declined: true);
  }
}
