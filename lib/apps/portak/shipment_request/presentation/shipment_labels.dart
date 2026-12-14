import '../../../../core/l10n/l10n.dart';
import '../domain/shipment_request.dart';
import '../domain/shipment_rules.dart';

/// Arabic display names for the places the app's own sample data carries.
/// Anything else stays exactly as the customer typed it.
const Map<String, String> _placesAr = {
  'shanghai': 'شنغهاي',
  'port sudan': 'بورتسودان',
  'khartoum': 'الخرطوم',
};

extension ShipmentLabels on AppLocalizations {
  /// The cargo types the app already names, shared with the shipment cards.
  String cargoLabel(String id) {
    switch (id) {
      case 'general':
        return trackCargoGeneral;
      case 'food':
        return trackCargoFood;
      case 'building':
        return trackCargoBuilding;
    }
    return trackCargoOther;
  }

  /// A place as it should read in [languageCode].
  String placeLabel(String value, String languageCode) {
    if (languageCode != 'ar') return value;
    return _placesAr[value.trim().toLowerCase()] ?? value;
  }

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
