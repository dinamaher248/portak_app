import 'package:equatable/equatable.dart';

import '../../../../shared/transport/domain/price.dart';

/// SAMPLE statuses. The real clearance steps come from the client and the API
/// contract; they live here and in clearance_rules.dart only.
enum ClearanceStatus { documentsReview, awaitingDocuments, dutiesAssessed, cleared }

enum DocumentReview { pending, accepted, rejected }

class ClearanceDocument extends Equatable {
  const ClearanceDocument(this.name, [this.review = DocumentReview.pending]);

  final String name;
  final DocumentReview review;

  @override
  List<Object?> get props => [name, review];
}

class ClearanceCase extends Equatable {
  const ClearanceCase({
    required this.id,
    required this.reference,
    required this.goods,
    required this.documents,
    required this.status,
    this.duties,
  });

  final String id;
  final String reference;
  final String goods;
  final List<ClearanceDocument> documents;
  final ClearanceStatus status;
  final Price? duties;

  ClearanceCase copyWith({
    List<ClearanceDocument>? documents,
    ClearanceStatus? status,
    Price? duties,
  }) =>
      ClearanceCase(
        id: id,
        reference: reference,
        goods: goods,
        documents: documents ?? this.documents,
        status: status ?? this.status,
        duties: duties ?? this.duties,
      );

  @override
  List<Object?> get props => [id, reference, goods, documents, status, duties];
}

enum ClearanceError { notAllowed, failed }

class ClearanceException implements Exception {
  const ClearanceException(this.error);

  final ClearanceError error;
}

abstract interface class ClearanceRepository {
  Future<List<ClearanceCase>> cases();

  Future<void> reviewDocument(
    String caseId,
    String documentName, {
    required bool accept,
  });

  Future<void> assessDuties(String caseId, Price duties);

  Future<void> markCleared(String caseId);
}
