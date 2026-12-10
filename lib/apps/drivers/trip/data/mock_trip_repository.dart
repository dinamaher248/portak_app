import '../domain/trip.dart';

/// Made-up trips for the sample driver accounts. Nothing is saved after
/// closing.
class MockTripRepository implements TripRepository {
  MockTripRepository({this.latency = const Duration(milliseconds: 200)});

  final Duration latency;

  final Map<String, Trip> _trips = {
    'trip-1': const Trip(
      id: 'trip-1',
      reference: 'TRIP-1001',
      origin: 'Port Sudan',
      destination: 'Atbara',
      driverId: 'demo-driver',
      step: TripStep.toPickup,
    ),
    'trip-2': const Trip(
      id: 'trip-2',
      reference: 'TRIP-1002',
      origin: 'Port Sudan',
      destination: 'Kassala',
      driverId: 'demo-driver',
      step: TripStep.arrived,
    ),
    'trip-3': const Trip(
      id: 'trip-3',
      reference: 'TRIP-1003',
      origin: 'Port Sudan',
      destination: 'Gedaref',
      driverId: 'demo-company-driver',
      step: TripStep.loaded,
    ),
  };

  Future<void> _wait() => Future<void>.delayed(latency);

  Trip _get(String id) {
    final t = _trips[id];
    if (t == null) throw const TripException(TripError.failed);
    return t;
  }

  @override
  Future<List<Trip>> trips(String driverId) async {
    await _wait();
    return _trips.values.where((t) => t.driverId == driverId).toList();
  }

  @override
  Future<void> advance(String tripId) async {
    await _wait();
    final t = _get(tripId);
    if (t.nextStep == null || t.nextNeedsProof) {
      throw const TripException(TripError.notAllowed);
    }
    _trips[tripId] = t.copyWith(step: t.nextStep);
  }

  @override
  Future<void> deliver(String tripId, ProofOfDelivery proof) async {
    await _wait();
    final t = _get(tripId);
    if (!t.nextNeedsProof || proof.recipientName.trim().isEmpty) {
      throw const TripException(TripError.notAllowed);
    }
    _trips[tripId] = t.copyWith(step: TripStep.delivered, proof: proof);
  }
}
