import 'package:equatable/equatable.dart';

import '../../wallet/domain/wallet.dart';

/// SAMPLE statuses. The real list comes with the API contract.
enum TrackingStatus { submitted, inClearance, inTransit, delivered }

class TrackingEvent extends Equatable {
  const TrackingEvent({required this.status, required this.at});

  final TrackingStatus status;
  final DateTime at;

  @override
  List<Object?> get props => [status, at];
}

enum QuoteLineKind { service, fee }

/// [labelId] picks the translated name (see tracking_labels.dart).
class QuoteLine extends Equatable {
  const QuoteLine(this.labelId, this.kind, this.amount);

  final String labelId;
  final QuoteLineKind kind;
  final Money amount;

  @override
  List<Object?> get props => [labelId, kind, amount];
}

enum QuoteDecision { pending, accepted, declined }

/// A price offer. Accepting it is not paying: payment is a separate step that
/// needs the customer's approval of the exact amount.
class Quote extends Equatable {
  const Quote({required this.lines, this.decision = QuoteDecision.pending});

  final List<QuoteLine> lines;
  final QuoteDecision decision;

  Money get total => lines.fold(
        const Money(0),
        (sum, line) => sum + line.amount,
      );

  Quote copyWith({QuoteDecision? decision}) =>
      Quote(lines: lines, decision: decision ?? this.decision);

  @override
  List<Object?> get props => [lines, decision];
}

class TrackedShipment extends Equatable {
  const TrackedShipment({
    required this.id,
    required this.reference,
    required this.origin,
    required this.destination,
    required this.events,
    this.originAr,
    this.destinationAr,
    this.quote,
    this.paid = false,
    this.customerName,
    this.gpsActive = false,
    this.eta,
    this.distanceKm,
    this.weightTons,
    this.cargoTypeId,
    this.expectedWarehouseAt,
    this.expectedDeliveryAt,
  });

  final String id;
  final String reference;
  final String origin;
  final String destination;

  /// The same cities in Arabic, when the data carries them. English, and any
  /// shipment without them, falls back to the Latin name.
  final String? originAr;
  final String? destinationAr;

  /// Oldest first; never empty.
  final List<TrackingEvent> events;
  final Quote? quote;
  final bool paid;

  /// Display fields the reference card shows. They are optional: when a
  /// shipment has none, the card falls back instead of inventing a value.
  final String? customerName;
  final bool gpsActive;
  final DateTime? eta;
  final double? distanceKm;

  /// Cargo details the reference list card shows. Optional for the same
  /// reason as the fields above: absent means the row is left out.
  final double? weightTons;
  final String? cargoTypeId;

  /// Planned steps the reference timeline shows after the events that already
  /// happened. Display only: each carries an expected date and no event, and
  /// is left out of the timeline when null.
  final DateTime? expectedWarehouseAt;
  final DateTime? expectedDeliveryAt;

  /// The origin as it should read in [languageCode].
  String originLabel(String languageCode) =>
      languageCode == 'ar' ? (originAr ?? origin) : origin;

  /// The destination as it should read in [languageCode].
  String destinationLabel(String languageCode) =>
      languageCode == 'ar' ? (destinationAr ?? destination) : destination;

  TrackingStatus get status => events.last.status;

  /// OPEN rule (SAMPLE): the quote must be accepted, and not paid yet.
  bool get canPay => quote?.decision == QuoteDecision.accepted && !paid;

  TrackedShipment copyWith({Quote? quote, bool? paid}) => TrackedShipment(
        id: id,
        reference: reference,
        origin: origin,
        destination: destination,
        events: events,
        originAr: originAr,
        destinationAr: destinationAr,
        quote: quote ?? this.quote,
        paid: paid ?? this.paid,
        customerName: customerName,
        gpsActive: gpsActive,
        eta: eta,
        distanceKm: distanceKm,
        weightTons: weightTons,
        cargoTypeId: cargoTypeId,
        expectedWarehouseAt: expectedWarehouseAt,
        expectedDeliveryAt: expectedDeliveryAt,
      );

  @override
  List<Object?> get props => [
        id,
        reference,
        origin,
        destination,
        originAr,
        destinationAr,
        events,
        quote,
        paid,
        customerName,
        gpsActive,
        eta,
        distanceKm,
        weightTons,
        cargoTypeId,
        expectedWarehouseAt,
        expectedDeliveryAt,
      ];
}

abstract interface class TrackingRepository {
  Future<List<TrackedShipment>> shipments();

  Future<TrackedShipment> shipment(String id);

  Future<TrackedShipment> decideQuote(String id, {required bool accept});

  /// Marks the shipment paid after the wallet took the approved amount.
  Future<TrackedShipment> markPaid(String id);
}
