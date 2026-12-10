import '../../../../core/l10n/l10n.dart';
import '../domain/shipment_request.dart';
import '../domain/shipment_rules.dart';

extension ShipmentLabels on AppLocalizations {
  String directionLabel(ShipmentDirection d) =>
      d == ShipmentDirection.inbound ? shipImport : shipExport;

  String pathLabel(ShipmentPath p) {
    switch (p) {
      case ShipmentPath.path1:
        return shipPath1;
      case ShipmentPath.path2:
        return shipPath2;
      case ShipmentPath.path3:
        return shipPath3;
    }
  }

  String serviceLabel(String id) {
    switch (id) {
      case 'customsClearance':
        return shipServiceCustomsClearance;
      case 'inlandTransport':
        return shipServiceInlandTransport;
      case 'storage':
        return shipServiceStorage;
      case 'insurance':
        return shipServiceInsurance;
    }
    return id;
  }

  String stepTitle(int step) {
    switch (step) {
      case ShipmentRules.directionStep:
        return shipStepDirection;
      case ShipmentRules.pathStep:
        return shipStepPath;
      case ShipmentRules.servicesStep:
        return shipStepServices;
      case ShipmentRules.detailsStep:
        return shipStepDetails;
      case ShipmentRules.documentsStep:
        return shipStepDocuments;
      default:
        return shipStepReview;
    }
  }

  String errorLabel(ShipmentError e) {
    switch (e) {
      case ShipmentError.noDirection:
        return shipErrNoDirection;
      case ShipmentError.noPath:
        return shipErrNoPath;
      case ShipmentError.noServices:
        return shipErrNoServices;
      case ShipmentError.missingOrigin:
        return shipErrMissingOrigin;
      case ShipmentError.missingDestination:
        return shipErrMissingDestination;
      case ShipmentError.missingGoods:
        return shipErrMissingGoods;
      case ShipmentError.missingFactory:
        return shipErrMissingFactory;
      case ShipmentError.missingInvoice:
        return shipErrMissingInvoice;
      case ShipmentError.noDocuments:
        return shipErrNoDocuments;
    }
  }
}
