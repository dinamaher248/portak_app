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
    this.quote,
    this.paid = false,
  });

  final String id;
  final String reference;
  final String origin;
  final String destination;

  /// Oldest first; never empty.
  final List<TrackingEvent> events;
  final Quote? quote;
  final bool paid;

  TrackingStatus get status => events.last.status;

  /// OPEN rule (SAMPLE): the quote must be accepted, and not paid yet.
  bool get canPay => quote?.decision == QuoteDecision.accepted && !paid;

  TrackedShipment copyWith({Quote? quote, bool? paid}) => TrackedShipment(
        id: id,
        reference: reference,
        origin: origin,
        destination: destination,
        events: events,
        quote: quote ?? this.quote,
        paid: paid ?? this.paid,
      );

  @override
  List<Object?> get props =>
      [id, reference, origin, destination, events, quote, paid];
}

abstract interface class TrackingRepository {
  Future<List<TrackedShipment>> shipments();

  Future<TrackedShipment> shipment(String id);

  Future<TrackedShipment> decideQuote(String id, {required bool accept});

  /// Marks the shipment paid after the wallet took the approved amount.
  Future<TrackedShipment> markPaid(String id);
}
