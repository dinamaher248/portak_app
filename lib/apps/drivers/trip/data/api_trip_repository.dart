import '../../../../core/api/api.dart';
import '../domain/trip.dart';

/// The driver's trips against the API.
///
/// The server's steps are `pending_driver_response`, `driver_accepted`,
/// `in_transit`, `delivered`; the screen's sample steps line up with them in
/// the same order, which is why [advance] can stay one call per step. A trip
/// the server has cancelled or reassigned is left out of the list.
class ApiTripRepository implements TripRepository {
  ApiTripRepository(this._client);

  final ApiClient _client;

  /// Server status of each trip, so [advance] knows which call to make.
  final Map<String, String> _statuses = <String, String>{};

  @override
  Future<List<Trip>> trips(String driverId) async {
    final list = await _guard(() => _client.getList('/driver/trips'));
    final trips = <Trip>[];
    for (final item in list) {
      final map = asJsonMap(item);
      final status = asString(map['status']) ?? '';
      if (status == 'cancelled') continue;
      final trip = _trip(map, status);
      _statuses[trip.id] = status;
      trips.add(trip);
    }
    return trips;
  }

  @override
  Future<void> advance(String tripId) async {
    final status = _statuses[tripId];
    switch (status) {
      case 'pending_driver_response':
        await _guard(() => _client.postObject('/driver/trips/$tripId/accept'));
        _statuses[tripId] = 'driver_accepted';
        return;
      case 'driver_accepted':
        await _guard(() => _client.postObject('/driver/trips/$tripId/start'));
        _statuses[tripId] = 'in_transit';
        return;
      default:
        // From the road the only move left is delivery, which needs a proof.
        throw const TripException(TripError.notAllowed);
    }
  }

  @override
  Future<void> deliver(String tripId, ProofOfDelivery proof) async {
    await _guard(
      () => _client.postObject(
        '/driver/trips/$tripId/deliver',
        body: <String, Object?>{
          'recipient_name': proof.recipientName,
          if (proof.note.trim().isNotEmpty) 'note': proof.note.trim(),
        },
      ),
    );
    _statuses[tripId] = 'delivered';
  }

  Trip _trip(Map<String, Object?> map, String status) {
    final shipment = asJsonMap(map['shipment']);
    final vehicle = asJsonMap(map['vehicle']);
    return Trip(
      id: asString(map['id']) ?? '',
      reference: asString(shipment['tracking_number']) ??
          asString(map['job_id']) ??
          '',
      origin: asString(map['origin']) ?? '',
      destination: asString(map['destination']) ?? '',
      driverId: asInt(asJsonMap(map['driver'])['id'])?.toString() ?? '',
      step: _step(status),
      proof: _proof(map['delivery'], vehicle),
    );
  }

  ProofOfDelivery? _proof(Object? delivery, Map<String, Object?> vehicle) {
    final map = asJsonMap(delivery);
    if (map.isEmpty) return null;
    final plate = asString(vehicle['plate_number']);
    final note = asString(map['note']);
    return ProofOfDelivery(
      recipientName: asString(map['recipient_name']) ?? '',
      note: <String>[
        if (note != null) note,
        if (plate != null) plate,
      ].join(' · '),
      photoName: asString(map['proof_file_id']),
    );
  }

  TripStep _step(String status) {
    switch (status) {
      case 'driver_accepted':
        return TripStep.loaded;
      case 'in_transit':
        return TripStep.inTransit;
      case 'delivered':
        return TripStep.delivered;
      case 'pending_driver_response':
      default:
        return TripStep.toPickup;
    }
  }

  Future<T> _guard<T>(Future<T> Function() call) async {
    try {
      return await call();
    } on ApiException catch (error) {
      throw TripException(
        error.isConflict ? TripError.notAllowed : TripError.failed,
      );
    } on ApiTransportException {
      throw const TripException(TripError.failed);
    }
  }
}
