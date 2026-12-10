import '../../../../core/l10n/l10n.dart';
import '../domain/trip.dart';

extension TripLabels on AppLocalizations {
  String tripStepLabel(TripStep s) {
    switch (s) {
      case TripStep.toPickup:
        return tripStepToPickup;
      case TripStep.loaded:
        return tripStepLoaded;
      case TripStep.inTransit:
        return tripStepInTransit;
      case TripStep.arrived:
        return tripStepArrived;
      case TripStep.delivered:
        return tripStepDelivered;
    }
  }
}
