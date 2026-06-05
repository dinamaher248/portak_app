class Shipment {
  final String id;
  final String trackingNumber;
  final String? userId;
  final String name;
  final String category;
  final String? description;
  final double weight;
  final String? dimensions;
  final int quantity;
  final String sourcePort;
  final String destination;
  final String deliveryOption;
  final String status;
  final double cost;
  final double customsFee;
  final double customsTax;
  final double additionalFees;
  final String? driverName;
  final String? driverId;
  final String? customsAgentId;
  final String? customsAgentName;
  final String? warehouseId;
  final String? warehouseName;
  final String? customerName;
  final String? customerPhone;
  final String? customsNotes;
  final String? holdReason;
  final DateTime? eta;
  final DateTime? deliveredAt;
  final String? notes;
  final DateTime createdAt;
  final DateTime? updatedAt;

  Shipment({
    required this.id,
    required this.trackingNumber,
    this.userId,
    required this.name,
    required this.category,
    this.description,
    required this.weight,
    this.dimensions,
    this.quantity = 1,
    required this.sourcePort,
    required this.destination,
    this.deliveryOption = 'standard',
    required this.status,
    required this.cost,
    this.customsFee = 0,
    this.customsTax = 0,
    this.additionalFees = 0,
    this.driverName,
    this.driverId,
    this.customsAgentId,
    this.customsAgentName,
    this.warehouseId,
    this.warehouseName,
    this.customerName,
    this.customerPhone,
    this.customsNotes,
    this.holdReason,
    this.eta,
    this.deliveredAt,
    this.notes,
    required this.createdAt,
    this.updatedAt,
  });

  factory Shipment.fromJson(Map<String, dynamic> json) => Shipment(
        id: json['id'] ?? '',
        trackingNumber: json['tracking_number'] ?? '',
        userId: json['user_id'],
        name: json['name'] ?? '',
        category: json['category'] ?? '',
        description: json['description'],
        weight: (json['weight'] ?? 0).toDouble(),
        dimensions: json['dimensions'],
        quantity: json['quantity'] ?? 1,
        sourcePort: json['source_port'] ?? '',
        destination: json['destination'] ?? '',
        deliveryOption: json['delivery_option'] ?? 'standard',
        status: json['status'] ?? 'pending',
        cost: (json['cost'] ?? 0).toDouble(),
        customsFee: (json['customs_fee'] ?? 0).toDouble(),
        customsTax: (json['customs_tax'] ?? 0).toDouble(),
        additionalFees: (json['additional_fees'] ?? 0).toDouble(),
        driverName: json['driver_name'],
        driverId: json['driver_profile_id'] ?? json['driver_id'],
        customsAgentId: json['customs_agent_id'],
        customsAgentName: json['customs_agent_name'],
        warehouseId: json['warehouse_id'],
        warehouseName: json['warehouse_name'],
        customerName: json['customer_name'],
        customerPhone: json['customer_phone'],
        customsNotes: json['customs_notes'],
        holdReason: json['hold_reason'],
        eta: json['eta'] != null ? DateTime.tryParse(json['eta']) : null,
        deliveredAt: json['delivered_at'] != null ? DateTime.tryParse(json['delivered_at']) : null,
        notes: json['notes'],
        createdAt: DateTime.tryParse(json['created_at'] ?? '') ?? DateTime.now(),
        updatedAt: json['updated_at'] != null ? DateTime.tryParse(json['updated_at']) : null,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'tracking_number': trackingNumber,
        'name': name,
        'category': category,
        'description': description,
        'weight': weight,
        'source_port': sourcePort,
        'destination': destination,
        'delivery_option': deliveryOption,
        'status': status,
        'cost': cost,
      };

  double get totalCost => cost + customsFee + customsTax + additionalFees;

  String get statusLabel {
    const labels = {
      'pending': 'Pending',
      'in_clearance': 'In Clearance',
      'customs_hold': 'On Hold',
      'customs_released': 'Customs Released',
      'in_warehouse': 'In Warehouse',
      'assigned_driver': 'Driver Assigned',
      'in_transit': 'In Transit',
      'delivered': 'Delivered',
      'cancelled': 'Cancelled',
    };
    return labels[status] ?? status;
  }
}

class ShipmentDetail extends Shipment {
  final List<TrackingEvent> history;
  final List<Map<String, dynamic>> documents;

  ShipmentDetail({
    required super.id,
    required super.trackingNumber,
    super.userId,
    required super.name,
    required super.category,
    super.description,
    required super.weight,
    super.dimensions,
    super.quantity,
    required super.sourcePort,
    required super.destination,
    super.deliveryOption,
    required super.status,
    required super.cost,
    super.customsFee,
    super.customsTax,
    super.additionalFees,
    super.driverName,
    super.driverId,
    super.customsAgentId,
    super.customsAgentName,
    super.warehouseId,
    super.warehouseName,
    super.customerName,
    super.customerPhone,
    super.customsNotes,
    super.holdReason,
    super.eta,
    super.deliveredAt,
    super.notes,
    required super.createdAt,
    super.updatedAt,
    this.history = const [],
    this.documents = const [],
  });

  factory ShipmentDetail.fromJson(Map<String, dynamic> json) {
    final base = Shipment.fromJson(json);
    return ShipmentDetail(
      id: base.id,
      trackingNumber: base.trackingNumber,
      userId: base.userId,
      name: base.name,
      category: base.category,
      description: base.description,
      weight: base.weight,
      dimensions: base.dimensions,
      quantity: base.quantity,
      sourcePort: base.sourcePort,
      destination: base.destination,
      deliveryOption: base.deliveryOption,
      status: base.status,
      cost: base.cost,
      customsFee: base.customsFee,
      customsTax: base.customsTax,
      additionalFees: base.additionalFees,
      driverName: base.driverName,
      driverId: base.driverId,
      customsAgentId: base.customsAgentId,
      customsAgentName: base.customsAgentName,
      warehouseId: base.warehouseId,
      warehouseName: base.warehouseName,
      customerName: base.customerName,
      customerPhone: base.customerPhone,
      customsNotes: base.customsNotes,
      holdReason: base.holdReason,
      eta: base.eta,
      deliveredAt: base.deliveredAt,
      notes: base.notes,
      createdAt: base.createdAt,
      updatedAt: base.updatedAt,
      history: (json['history'] as List? ?? []).map((e) => TrackingEvent.fromJson(e)).toList(),
      documents: List<Map<String, dynamic>>.from(json['documents'] ?? []),
    );
  }
}

class TrackingEvent {
  final String id;
  final String shipmentId;
  final String status;
  final String? location;
  final String? notes;
  final String? changedByName;
  final DateTime createdAt;

  TrackingEvent({
    required this.id,
    required this.shipmentId,
    required this.status,
    this.location,
    this.notes,
    this.changedByName,
    required this.createdAt,
  });

  factory TrackingEvent.fromJson(Map<String, dynamic> json) => TrackingEvent(
        id: json['id'] ?? '',
        shipmentId: json['shipment_id'] ?? '',
        status: json['status'] ?? '',
        location: json['location'],
        notes: json['notes'],
        changedByName: json['changed_by_name'],
        createdAt: DateTime.tryParse(json['created_at'] ?? '') ?? DateTime.now(),
      );

  String get statusLabel {
    const labels = {
      'pending': 'Order Created',
      'in_clearance': 'Customs Clearance',
      'customs_hold': 'Customs Hold',
      'customs_released': 'Customs Released',
      'in_warehouse': 'At Warehouse',
      'assigned_driver': 'Driver Assigned',
      'in_transit': 'Out for Delivery',
      'delivered': 'Delivered',
      'cancelled': 'Cancelled',
    };
    return labels[status] ?? status;
  }
}

// Legacy compatibility
class ShipmentTracking {
  final List<TrackingEvent> events;
  ShipmentTracking({required this.events});
}
