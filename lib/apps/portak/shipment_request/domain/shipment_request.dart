import 'package:equatable/equatable.dart';

enum ShipmentDirection { inbound, outbound }

/// Import paths 1 to 3. Their exact meaning comes from the client; the screens
/// only carry the number until it is confirmed.
enum ShipmentPath { path1, path2, path3 }

/// A request the customer is filling in. Everything is optional until the
/// step that needs it is validated.
class ShipmentRequest extends Equatable {
  const ShipmentRequest({
    this.id,
    this.direction,
    this.path,
    this.serviceIds = const [],
    this.origin = '',
    this.destination = '',
    this.goods = '',
    this.cargoTypeId,
    this.factoryName = '',
    this.invoiceNumber = '',
    this.documents = const [],
    this.updatedAt,
  });

  /// Null until the first draft save.
  final String? id;
  final ShipmentDirection? direction;
  final ShipmentPath? path;
  final List<String> serviceIds;
  final String origin;
  final String destination;
  final String goods;

  /// One of the cargo types the app already names (general, food, building,
  /// other). Null until the customer picks one.
  final String? cargoTypeId;
  final String factoryName;
  final String invoiceNumber;

  /// File names only; the real upload waits for the storage decision.
  final List<String> documents;
  final DateTime? updatedAt;

  ShipmentRequest copyWith({
    String? id,
    ShipmentDirection? direction,
    ShipmentPath? path,
    bool clearPath = false,
    List<String>? serviceIds,
    String? origin,
    String? destination,
    String? goods,
    String? cargoTypeId,
    String? factoryName,
    String? invoiceNumber,
    List<String>? documents,
    DateTime? updatedAt,
  }) {
    return ShipmentRequest(
      id: id ?? this.id,
      direction: direction ?? this.direction,
      path: clearPath ? null : (path ?? this.path),
      serviceIds: serviceIds ?? this.serviceIds,
      origin: origin ?? this.origin,
      destination: destination ?? this.destination,
      goods: goods ?? this.goods,
      cargoTypeId: cargoTypeId ?? this.cargoTypeId,
      factoryName: factoryName ?? this.factoryName,
      invoiceNumber: invoiceNumber ?? this.invoiceNumber,
      documents: documents ?? this.documents,
      updatedAt: updatedAt ?? this.updatedAt,
    );
  }

  @override
  List<Object?> get props => [
        id,
        direction,
        path,
        serviceIds,
        origin,
        destination,
        goods,
        cargoTypeId,
        factoryName,
        invoiceNumber,
        documents,
        updatedAt,
      ];
}
