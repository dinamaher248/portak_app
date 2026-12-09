import 'shipment_request.dart';

/// Why a step cannot continue.
enum ShipmentError {
  noDirection,
  noPath,
  noServices,
  missingOrigin,
  missingDestination,
  missingGoods,
  missingFactory,
  missingInvoice,
  noDocuments,
}

/// A service the customer can pick. SAMPLE catalog: the real list and which
/// services need factory and invoice data are OPEN (Import Path 3).
class ShipmentService {
  const ShipmentService(this.id, {this.needsFactoryAndInvoice = false});

  final String id;
  final bool needsFactoryAndInvoice;
}

/// The rules of the request form. Every value marked SAMPLE is a placeholder
/// until the client answers; changing an answer means editing this file only.
class ShipmentRules {
  const ShipmentRules._();

  static const int stepCount = 6;
  static const int directionStep = 0;
  static const int pathStep = 1;
  static const int servicesStep = 2;
  static const int detailsStep = 3;
  static const int documentsStep = 4;
  static const int reviewStep = 5;

  /// SAMPLE catalog.
  static const List<ShipmentService> services = [
    ShipmentService('customsClearance', needsFactoryAndInvoice: true),
    ShipmentService('inlandTransport'),
    ShipmentService('storage'),
    ShipmentService('insurance'),
  ];

  /// SAMPLE: at least one document (the policy) is required.
  static const int minDocuments = 1;

  /// Only imports choose a path.
  static bool usesPath(ShipmentDirection? direction) =>
      direction == ShipmentDirection.inbound;

  /// OPEN (Path 3): factory and invoice fields appear on Path 3 when a
  /// selected service needs them.
  static bool needsFactoryAndInvoice(ShipmentRequest request) {
    if (request.path != ShipmentPath.path3) return false;
    return services.any(
      (s) => s.needsFactoryAndInvoice && request.serviceIds.contains(s.id),
    );
  }

  /// The first problem of [step], or null when the step is complete.
  static ShipmentError? validate(int step, ShipmentRequest r) {
    switch (step) {
      case directionStep:
        return r.direction == null ? ShipmentError.noDirection : null;
      case pathStep:
        return usesPath(r.direction) && r.path == null
            ? ShipmentError.noPath
            : null;
      case servicesStep:
        return r.serviceIds.isEmpty ? ShipmentError.noServices : null;
      case detailsStep:
        if (r.origin.trim().isEmpty) return ShipmentError.missingOrigin;
        if (r.destination.trim().isEmpty) {
          return ShipmentError.missingDestination;
        }
        if (r.goods.trim().isEmpty) return ShipmentError.missingGoods;
        if (needsFactoryAndInvoice(r)) {
          if (r.factoryName.trim().isEmpty) return ShipmentError.missingFactory;
          if (r.invoiceNumber.trim().isEmpty) {
            return ShipmentError.missingInvoice;
          }
        }
        return null;
      case documentsStep:
        return r.documents.length < minDocuments
            ? ShipmentError.noDocuments
            : null;
      default:
        return null;
    }
  }

  /// First incomplete step before the review, or null when all are complete.
  static int? firstIncompleteStep(ShipmentRequest r) {
    for (var step = 0; step < reviewStep; step++) {
      if (validate(step, r) != null) return step;
    }
    return null;
  }
}
