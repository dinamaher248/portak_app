import '../domain/shipment_repository.dart';
import '../domain/shipment_request.dart';

/// In-memory drafts and submissions. Nothing is saved after the app closes
/// and no server is called.
class MockShipmentRepository implements ShipmentRepository {
  MockShipmentRepository({
    this.latency = const Duration(milliseconds: 400),
    DateTime Function()? clock,
  }) : _clock = clock ?? DateTime.now;

  final Duration latency;
  final DateTime Function() _clock;
  final Map<String, ShipmentRequest> _drafts = {};
  int _nextId = 1;
  int _nextReference = 1;

  /// Sample reference numbers, clearly not real.
  final List<String> submitted = [];

  @override
  Future<List<ShipmentRequest>> drafts() async {
    await Future<void>.delayed(latency);
    final list = _drafts.values.toList()
      ..sort((a, b) => b.updatedAt!.compareTo(a.updatedAt!));
    return list;
  }

  @override
  Future<ShipmentRequest> saveDraft(ShipmentRequest request) async {
    await Future<void>.delayed(latency);
    final saved = request.copyWith(
      id: request.id ?? 'draft-${_nextId++}',
      updatedAt: _clock(),
    );
    _drafts[saved.id!] = saved;
    return saved;
  }

  @override
  Future<void> deleteDraft(String id) async {
    await Future<void>.delayed(latency);
    _drafts.remove(id);
  }

  @override
  Future<String> submit(ShipmentRequest request) async {
    await Future<void>.delayed(latency);
    final id = request.id;
    if (id != null) _drafts.remove(id);
    final reference = 'SAMPLE-${(_nextReference++).toString().padLeft(4, '0')}';
    submitted.add(reference);
    return reference;
  }
}

/// Returns a made-up file name each time.
class MockDocumentPicker implements DocumentPicker {
  int _count = 0;

  @override
  Future<String?> pick() async => 'policy_sample_${++_count}.pdf';
}
