import 'package:equatable/equatable.dart';

/// SAMPLE trip steps, in order. The real steps come from the client.
enum TripStep { toPickup, loaded, inTransit, arrived, delivered }

class ProofOfDelivery extends Equatable {
  const ProofOfDelivery({
    required this.recipientName,
    this.note = '',
    this.photoName,
  });

  final String recipientName;
  final String note;

  /// File name only; no upload until the storage decision.
  final String? photoName;

  @override
  List<Object?> get props => [recipientName, note, photoName];
}

class Trip extends Equatable {
  const Trip({
    required this.id,
    required this.reference,
    required this.origin,
    required this.destination,
    required this.driverId,
    required this.step,
    this.proof,
  });

  final String id;
  final String reference;
  final String origin;
  final String destination;
  final String driverId;
  final TripStep step;
  final ProofOfDelivery? proof;

  /// The step after this one, or null when delivered.
  TripStep? get nextStep =>
      step == TripStep.delivered ? null : TripStep.values[step.index + 1];

  /// The last move, to [TripStep.delivered], needs a proof of delivery.
  bool get nextNeedsProof => nextStep == TripStep.delivered;

  Trip copyWith({TripStep? step, ProofOfDelivery? proof}) => Trip(
        id: id,
        reference: reference,
        origin: origin,
        destination: destination,
        driverId: driverId,
        step: step ?? this.step,
        proof: proof ?? this.proof,
      );

  @override
  List<Object?> get props =>
      [id, reference, origin, destination, driverId, step, proof];
}

enum TripError { notAllowed, failed }

class TripException implements Exception {
  const TripException(this.error);

  final TripError error;
}

abstract interface class TripRepository {
  Future<List<Trip>> trips(String driverId);

  /// Moves one step forward. The step to "delivered" is refused here: it
  /// goes through [deliver] with a proof.
  Future<void> advance(String tripId);

  Future<void> deliver(String tripId, ProofOfDelivery proof);
}
