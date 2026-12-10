import '../../../../core/l10n/l10n.dart';
import '../domain/tracking.dart';

extension TrackingLabels on AppLocalizations {
  String statusLabel(TrackingStatus s) {
    switch (s) {
      case TrackingStatus.submitted:
        return trackStatusSubmitted;
      case TrackingStatus.inClearance:
        return trackStatusInClearance;
      case TrackingStatus.inTransit:
        return trackStatusInTransit;
      case TrackingStatus.delivered:
        return trackStatusDelivered;
    }
  }

  String quoteLineLabel(String id) {
    switch (id) {
      case 'freight':
        return quoteLineFreight;
      case 'clearance':
        return quoteLineClearance;
      case 'portFees':
        return quoteLinePortFees;
      case 'handling':
        return quoteLineHandling;
    }
    return id;
  }
}
