import 'clearance.dart';

/// OPEN (SAMPLE) rules of a clearance request. Change them here only.
class ClearanceRules {
  const ClearanceRules._();

  static bool canReview(ClearanceCase c) =>
      c.status == ClearanceStatus.documentsReview ||
      c.status == ClearanceStatus.awaitingDocuments;

  /// Duties can be set when there is at least one document and all are accepted.
  static bool canAssessDuties(ClearanceCase c) =>
      c.status == ClearanceStatus.documentsReview &&
      c.documents.isNotEmpty &&
      c.documents.every((d) => d.review == DocumentReview.accepted);

  static bool canClear(ClearanceCase c) =>
      c.status == ClearanceStatus.dutiesAssessed && c.duties != null;

  /// A rejected document sends the request back to the customer.
  static ClearanceStatus statusAfterReview(List<ClearanceDocument> documents) =>
      documents.any((d) => d.review == DocumentReview.rejected)
          ? ClearanceStatus.awaitingDocuments
          : ClearanceStatus.documentsReview;
}
