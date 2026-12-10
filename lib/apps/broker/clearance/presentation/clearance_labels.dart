import '../../../../core/l10n/l10n.dart';
import '../domain/clearance.dart';

extension ClearanceLabels on AppLocalizations {
  String clearanceStatusLabel(ClearanceStatus s) {
    switch (s) {
      case ClearanceStatus.documentsReview:
        return brkStatusDocsReview;
      case ClearanceStatus.awaitingDocuments:
        return brkStatusAwaitingDocs;
      case ClearanceStatus.dutiesAssessed:
        return brkStatusDuties;
      case ClearanceStatus.cleared:
        return brkStatusCleared;
    }
  }

  String documentReviewLabel(DocumentReview r) {
    switch (r) {
      case DocumentReview.pending:
        return brkDocPending;
      case DocumentReview.accepted:
        return brkDocAccepted;
      case DocumentReview.rejected:
        return brkDocRejected;
    }
  }

  String clearanceErrorLabel(ClearanceError e) =>
      e == ClearanceError.notAllowed ? brkErrNotAllowed : brkErrFailed;
}
