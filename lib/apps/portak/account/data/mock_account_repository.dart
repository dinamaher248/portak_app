import '../domain/account.dart';

/// Made-up documents and a local-only support inbox.
class MockAccountRepository implements AccountRepository {
  MockAccountRepository({this.latency = const Duration(milliseconds: 100)});

  final Duration latency;
  final List<SupportMessage> _messages = [];
  int _next = 1;

  @override
  Future<List<CustomerDocument>> documents() async {
    await Future<void>.delayed(latency);
    return const [
      CustomerDocument(
        id: 'doc-1',
        name: 'invoice-sample.pdf',
        kind: DocumentKind.invoice,
        shipmentRef: 'SAMPLE-001',
      ),
      CustomerDocument(
        id: 'doc-2',
        name: 'packing-sample.pdf',
        kind: DocumentKind.packingList,
        shipmentRef: 'SAMPLE-001',
      ),
      CustomerDocument(
        id: 'doc-3',
        name: 'other-sample.pdf',
        kind: DocumentKind.other,
        shipmentRef: 'SAMPLE-002',
      ),
    ];
  }

  @override
  Future<List<SupportMessage>> supportMessages() async {
    await Future<void>.delayed(latency);
    return List.unmodifiable(_messages.reversed);
  }

  @override
  Future<void> sendSupport(String text) async {
    await Future<void>.delayed(latency);
    final t = text.trim();
    if (t.isEmpty) throw const SupportException(SupportError.empty);
    if (t.length > SupportRules.maxMessageLength) {
      throw const SupportException(SupportError.tooLong);
    }
    _messages.add(SupportMessage(id: 'msg-${_next++}', text: t));
  }
}
