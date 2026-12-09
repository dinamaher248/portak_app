import '../../../../shared/transport/domain/price.dart';
import '../domain/clearance.dart';
import '../domain/clearance_rules.dart';

/// Three made-up clearance requests. Nothing is saved after closing.
class MockClearanceRepository implements ClearanceRepository {
  MockClearanceRepository({this.latency = const Duration(milliseconds: 200)});

  final Duration latency;

  final Map<String, ClearanceCase> _cases = {
    'clr-1': const ClearanceCase(
      id: 'clr-1',
      reference: 'CLR-1001',
      goods: 'Spare parts',
      status: ClearanceStatus.documentsReview,
      documents: [
        ClearanceDocument('bill_of_lading_1.pdf'),
        ClearanceDocument('invoice_1.pdf'),
      ],
    ),
    'clr-2': const ClearanceCase(
      id: 'clr-2',
      reference: 'CLR-1002',
      goods: 'Textiles',
      status: ClearanceStatus.documentsReview,
      documents: [
        ClearanceDocument('bill_of_lading_2.pdf', DocumentReview.accepted),
        ClearanceDocument('invoice_2.pdf', DocumentReview.accepted),
      ],
    ),
    'clr-3': const ClearanceCase(
      id: 'clr-3',
      reference: 'CLR-1003',
      goods: 'Machinery',
      status: ClearanceStatus.dutiesAssessed,
      duties: Price(45000),
      documents: [
        ClearanceDocument('bill_of_lading_3.pdf', DocumentReview.accepted),
      ],
    ),
  };

  Future<void> _wait() => Future<void>.delayed(latency);

  ClearanceCase _get(String id) {
    final c = _cases[id];
    if (c == null) throw const ClearanceException(ClearanceError.failed);
    return c;
  }

  Never _notAllowed() =>
      throw const ClearanceException(ClearanceError.notAllowed);

  @override
  Future<List<ClearanceCase>> cases() async {
    await _wait();
    return _cases.values.toList();
  }

  @override
  Future<void> reviewDocument(
    String caseId,
    String documentName, {
    required bool accept,
  }) async {
    await _wait();
    final c = _get(caseId);
    if (!ClearanceRules.canReview(c) ||
        !c.documents.any((d) => d.name == documentName)) {
      _notAllowed();
    }
    final documents = [
      for (final d in c.documents)
        d.name == documentName
            ? ClearanceDocument(
                d.name,
                accept ? DocumentReview.accepted : DocumentReview.rejected,
              )
            : d,
    ];
    _cases[caseId] = c.copyWith(
      documents: documents,
      status: ClearanceRules.statusAfterReview(documents),
    );
  }

  @override
  Future<void> assessDuties(String caseId, Price duties) async {
    await _wait();
    final c = _get(caseId);
    if (!ClearanceRules.canAssessDuties(c)) _notAllowed();
    _cases[caseId] =
        c.copyWith(status: ClearanceStatus.dutiesAssessed, duties: duties);
  }

  @override
  Future<void> markCleared(String caseId) async {
    await _wait();
    final c = _get(caseId);
    if (!ClearanceRules.canClear(c)) _notAllowed();
    _cases[caseId] = c.copyWith(status: ClearanceStatus.cleared);
  }
}
