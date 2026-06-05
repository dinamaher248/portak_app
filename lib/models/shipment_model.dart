class Shipment {
  final String id;
  final String trackingNumber;
  final String name;
  final String category;
  final String description;
  final double weight; // in kg
  final String sourcePort;
  final String destination;
  final String status; // pending, in_clearance, in_transit, delivered
  final double cost;
  final String? driverName;
  final String? driverId;
  final DateTime createdAt;
  final DateTime? estimatedDelivery;
  final DateTime? deliveredAt;
  final String? notes;
  final List<String>? images;
  final ShipmentTracking? tracking;

  Shipment({
    required this.id,
    required this.trackingNumber,
    required this.name,
    required this.category,
    required this.description,
    required this.weight,
    required this.sourcePort,
    required this.destination,
    required this.status,
    required this.cost,
    this.driverName,
    this.driverId,
    required this.createdAt,
    this.estimatedDelivery,
    this.deliveredAt,
    this.notes,
    this.images,
    this.tracking,
  });

  // Convert JSON to Shipment
  factory Shipment.fromJson(Map<String, dynamic> json) {
    return Shipment(
      id: json['id'] ?? '',
      trackingNumber: json['tracking_number'] ?? '',
      name: json['name'] ?? '',
      category: json['category'] ?? '',
      description: json['description'] ?? '',
      weight: (json['weight'] ?? 0).toDouble(),
      sourcePort: json['source_port'] ?? '',
      destination: json['destination'] ?? '',
      status: json['status'] ?? 'pending',
      cost: (json['cost'] ?? 0).toDouble(),
      driverName: json['driver_name'],
      driverId: json['driver_id'],
      createdAt: DateTime.parse(json['created_at'] ?? DateTime.now().toString()),
      estimatedDelivery: json['estimated_delivery'] != null
          ? DateTime.parse(json['estimated_delivery'])
          : null,
      deliveredAt: json['delivered_at'] != null
          ? DateTime.parse(json['delivered_at'])
          : null,
      notes: json['notes'],
      images: List<String>.from(json['images'] ?? []),
      tracking: json['tracking'] != null
          ? ShipmentTracking.fromJson(json['tracking'])
          : null,
    );
  }

  // Convert Shipment to JSON
  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'tracking_number': trackingNumber,
      'name': name,
      'category': category,
      'description': description,
      'weight': weight,
      'source_port': sourcePort,
      'destination': destination,
      'status': status,
      'cost': cost,
      'driver_name': driverName,
      'driver_id': driverId,
      'created_at': createdAt.toIso8601String(),
      'estimated_delivery': estimatedDelivery?.toIso8601String(),
      'delivered_at': deliveredAt?.toIso8601String(),
      'notes': notes,
      'images': images,
      'tracking': tracking?.toJson(),
    };
  }

  // Copy with method for immutability
  Shipment copyWith({
    String? id,
    String? trackingNumber,
    String? name,
    String? category,
    String? description,
    double? weight,
    String? sourcePort,
    String? destination,
    String? status,
    double? cost,
    String? driverName,
    String? driverId,
    DateTime? createdAt,
    DateTime? estimatedDelivery,
    DateTime? deliveredAt,
    String? notes,
    List<String>? images,
    ShipmentTracking? tracking,
  }) {
    return Shipment(
      id: id ?? this.id,
      trackingNumber: trackingNumber ?? this.trackingNumber,
      name: name ?? this.name,
      category: category ?? this.category,
      description: description ?? this.description,
      weight: weight ?? this.weight,
      sourcePort: sourcePort ?? this.sourcePort,
      destination: destination ?? this.destination,
      status: status ?? this.status,
      cost: cost ?? this.cost,
      driverName: driverName ?? this.driverName,
      driverId: driverId ?? this.driverId,
      createdAt: createdAt ?? this.createdAt,
      estimatedDelivery: estimatedDelivery ?? this.estimatedDelivery,
      deliveredAt: deliveredAt ?? this.deliveredAt,
      notes: notes ?? this.notes,
      images: images ?? this.images,
      tracking: tracking ?? this.tracking,
    );
  }
}

class ShipmentTracking {
  final String currentLocation;
  final double latitude;
  final double longitude;
  final DateTime lastUpdate;
  final List<TrackingEvent> events;

  ShipmentTracking({
    required this.currentLocation,
    required this.latitude,
    required this.longitude,
    required this.lastUpdate,
    required this.events,
  });

  factory ShipmentTracking.fromJson(Map<String, dynamic> json) {
    return ShipmentTracking(
      currentLocation: json['current_location'] ?? '',
      latitude: (json['latitude'] ?? 0).toDouble(),
      longitude: (json['longitude'] ?? 0).toDouble(),
      lastUpdate: DateTime.parse(json['last_update'] ?? DateTime.now().toString()),
      events: List<TrackingEvent>.from(
        (json['events'] as List?)?.map((e) => TrackingEvent.fromJson(e)) ?? [],
      ),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'current_location': currentLocation,
      'latitude': latitude,
      'longitude': longitude,
      'last_update': lastUpdate.toIso8601String(),
      'events': events.map((e) => e.toJson()).toList(),
    };
  }
}

class TrackingEvent {
  final String status;
  final String location;
  final DateTime timestamp;
  final String? description;

  TrackingEvent({
    required this.status,
    required this.location,
    required this.timestamp,
    this.description,
  });

  factory TrackingEvent.fromJson(Map<String, dynamic> json) {
    return TrackingEvent(
      status: json['status'] ?? '',
      location: json['location'] ?? '',
      timestamp: DateTime.parse(json['timestamp'] ?? DateTime.now().toString()),
      description: json['description'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'status': status,
      'location': location,
      'timestamp': timestamp.toIso8601String(),
      'description': description,
    };
  }
}
