import '../../../../core/api/api.dart';
import '../../../../shared/transport/domain/price.dart';
import '../domain/clearance.dart';

/// The customs broker's cases against the API.
///
/// A case's documents are reviewed by id, but the screen addresses them by
/// name, so the last list is kept and searched. The server's document kinds
/// are the names the screen shows.
class ApiClearanceRepository implements ClearanceRepository {
  ApiClearanceRepository(this._client);

  final ApiClient _client;

  /// case id -> document kind -> document id.
  final Map<String, Map<String, int>> _documentIds = <String, Map<String, int>>{};

  @override
  Future<List<ClearanceCase>> cases() async {
    final list = await _guard(() => _client.getList('/broker/cases'));
    return <ClearanceCase>[
      for (final item in list) _case(asJsonMap(item)),
    ];
  }

  @override
  Future<void> reviewDocument(
    String caseId,
    String documentName, {
    required bool accept,
  }) async {
    final documentId = _documentIds[caseId]?[documentName];
    if (documentId == null) throw const ClearanceException(ClearanceError.failed);
    await _guard(
      () => _client.postObject(
        '/broker/cases/$caseId/documents/$documentId/review',
        body: <String, Object?>{
          'decision': accept ? 'accept' : 'reject',
          if (!accept) 'reason': 'Rejected by the broker',
        },
      ),
    );
  }

  @override
  Future<void> assessDuties(String caseId, Price duties) async {
    await _guard(
      () => _client.postObject(
        '/broker/cases/$caseId/duties',
        body: <String, Object?>{
          'currency': duties.currency,
          'lines': <Object?>[
            <String, Object?>{
              'label': 'Duties',
              'amount_minor': duties.minor,
            },
          ],
        },
      ),
    );
  }

  @override
  Future<void> markCleared(String caseId) async {
    await _guard(() => _client.postObject('/broker/cases/$caseId/clear'));
  }

  ClearanceCase _case(Map<String, Object?> map) {
    final id = asString(map['id']) ?? '';
    final shipment = asJsonMap(map['shipment']);
    final documents = <ClearanceDocument>[];
    final ids = <String, int>{};
    for (final item in asJsonMapList(map['documents'])) {
      final kind = asString(item['kind']) ?? '';
      final documentId = asInt(item['id']);
      if (documentId != null) ids[kind] = documentId;
      documents.add(
        ClearanceDocument(kind, _review(asString(item['status']))),
      );
    }
    _documentIds[id] = ids;
    return ClearanceCase(
      id: id,
      reference: asString(shipment['tracking_number']) ?? '',
      goods: asString(shipment['country']) ?? '',
      documents: documents,
      status: _status(asString(map['status'])),
      duties: _duties(map['duties']),
    );
  }

  DocumentReview _review(String? status) {
    switch (status) {
      case 'accepted':
      case 'verified':
        return DocumentReview.accepted;
      case 'rejected':
        return DocumentReview.rejected;
      default:
        return DocumentReview.pending;
    }
  }

  ClearanceStatus _status(String? status) {
    switch (status) {
      case 'cleared':
        return ClearanceStatus.cleared;
      case 'duties_assessed':
        return ClearanceStatus.dutiesAssessed;
      case 'awaiting_documents':
        return ClearanceStatus.awaitingDocuments;
      default:
        return ClearanceStatus.documentsReview;
    }
  }

  Price? _duties(Object? value) {
    final map = asJsonMap(value);
    if (map.isEmpty) return null;
    return Price(
      asInt(map['total_minor']) ?? 0,
      currency: asString(map['currency']) ?? 'SDG',
    );
  }

  Future<T> _guard<T>(Future<T> Function() call) async {
    try {
      return await call();
    } on ApiException catch (error) {
      throw ClearanceException(
        error.isConflict ? ClearanceError.notAllowed : ClearanceError.failed,
      );
    } on ApiTransportException {
      throw const ClearanceException(ClearanceError.failed);
    }
  }
}
