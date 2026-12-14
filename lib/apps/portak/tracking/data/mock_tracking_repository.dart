import '../../wallet/domain/wallet.dart';
import '../domain/tracking.dart';

/// Three made-up shipments in different states. No server is called.
class MockTrackingRepository implements TrackingRepository {
  MockTrackingRepository({this.latency = const Duration(milliseconds: 300)});

  final Duration latency;

  static final DateTime _base = DateTime(2026, 12, 1, 9);

  static TrackingEvent _event(TrackingStatus s, int days) =>
      TrackingEvent(status: s, at: _base.add(Duration(days: days)));

  final Map<String, TrackedShipment> _items = {
    'ship-1001': TrackedShipment(
      id: 'ship-1001',
      reference: 'SAMPLE-1001',
      origin: 'Shanghai',
      destination: 'Port Sudan',
      originAr: 'شنغهاي',
      destinationAr: 'بورتسودان',
      customerName: 'شركة النيل للتجارة',
      gpsActive: true,
      eta: DateTime(2026, 12, 28, 16, 30),
      expectedWarehouseAt: DateTime(2026, 12, 28),
      expectedDeliveryAt: DateTime(2026, 12, 29),
      distanceKm: 824,
      weightTons: 12.5,
      cargoTypeId: 'general',
      events: [
        _event(TrackingStatus.submitted, 0),
        _event(TrackingStatus.inClearance, 2),
        _event(TrackingStatus.inTransit, 4),
      ],
      quote: const Quote(
        decision: QuoteDecision.accepted,
        lines: [
          QuoteLine('freight', QuoteLineKind.service, Money(25000)),
          QuoteLine('clearance', QuoteLineKind.service, Money(5000)),
          QuoteLine('portFees', QuoteLineKind.fee, Money(2000)),
        ],
      ),
    ),
    'ship-1002': TrackedShipment(
      id: 'ship-1002',
      reference: 'SAMPLE-1002',
      origin: 'Dubai',
      destination: 'Port Sudan',
      originAr: 'دبي',
      destinationAr: 'بورتسودان',
      customerName: 'مجموعة دلتا للاستيراد',
      weightTons: 8.2,
      cargoTypeId: 'food',
      events: [_event(TrackingStatus.submitted, 5)],
      quote: const Quote(
        lines: [
          QuoteLine('freight', QuoteLineKind.service, Money(80000)),
          QuoteLine('handling', QuoteLineKind.fee, Money(10000)),
        ],
      ),
    ),
    'ship-1003': TrackedShipment(
      id: 'ship-1003',
      reference: 'SAMPLE-1003',
      origin: 'Istanbul',
      destination: 'Khartoum',
      originAr: 'إسطنبول',
      destinationAr: 'الخرطوم',
      customerName: 'الوطنية للبناء',
      weightTons: 25,
      cargoTypeId: 'building',
      paid: true,
      events: [
        _event(TrackingStatus.submitted, -20),
        _event(TrackingStatus.inClearance, -17),
        _event(TrackingStatus.inTransit, -12),
        _event(TrackingStatus.delivered, -3),
      ],
      quote: const Quote(
        decision: QuoteDecision.accepted,
        lines: [QuoteLine('freight', QuoteLineKind.service, Money(40000))],
      ),
    ),
  };

  Future<void> _wait() => Future<void>.delayed(latency);

  @override
  Future<List<TrackedShipment>> shipments() async {
    await _wait();
    return _items.values.toList();
  }

  @override
  Future<TrackedShipment> shipment(String id) async {
    await _wait();
    return _items[id]!;
  }

  @override
  Future<TrackedShipment> decideQuote(String id, {required bool accept}) async {
    await _wait();
    final item = _items[id]!;
    final quote = item.quote;
    if (quote == null || quote.decision != QuoteDecision.pending) return item;
    return _items[id] = item.copyWith(
      quote: quote.copyWith(
        decision: accept ? QuoteDecision.accepted : QuoteDecision.declined,
      ),
    );
  }

  @override
  Future<TrackedShipment> markPaid(String id) async {
    await _wait();
    return _items[id] = _items[id]!.copyWith(paid: true);
  }
}
