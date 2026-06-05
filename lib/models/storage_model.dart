class StorageWarehouse {
  final String id;
  final String name;
  final String location;
  final double latitude;
  final double longitude;
  final String address;
  final String city;
  final String phone;
  final double pricePerDay; // in SDG
  final double totalCapacity; // in tons
  final double availableCapacity;
  final List<String> amenities;
  final String? imageUrl;
  final bool isActive;

  StorageWarehouse({
    required this.id,
    required this.name,
    required this.location,
    required this.latitude,
    required this.longitude,
    required this.address,
    required this.city,
    required this.phone,
    required this.pricePerDay,
    required this.totalCapacity,
    required this.availableCapacity,
    required this.amenities,
    this.imageUrl,
    required this.isActive,
  });

  factory StorageWarehouse.fromJson(Map<String, dynamic> json) {
    return StorageWarehouse(
      id: json['id'] ?? '',
      name: json['name'] ?? '',
      location: json['location'] ?? '',
      latitude: (json['latitude'] ?? 0).toDouble(),
      longitude: (json['longitude'] ?? 0).toDouble(),
      address: json['address'] ?? '',
      city: json['city'] ?? '',
      phone: json['phone'] ?? '',
      pricePerDay: (json['price_per_day'] ?? 0).toDouble(),
      totalCapacity: (json['total_capacity'] ?? 0).toDouble(),
      availableCapacity: (json['available_capacity'] ?? 0).toDouble(),
      amenities: List<String>.from(json['amenities'] ?? []),
      imageUrl: json['image_url'],
      isActive: json['is_active'] ?? true,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'location': location,
      'latitude': latitude,
      'longitude': longitude,
      'address': address,
      'city': city,
      'phone': phone,
      'price_per_day': pricePerDay,
      'total_capacity': totalCapacity,
      'available_capacity': availableCapacity,
      'amenities': amenities,
      'image_url': imageUrl,
      'is_active': isActive,
    };
  }
}

class StorageReservation {
  final String id;
  final String shipmentId;
  final String warehouseId;
  final String traderId;
  final int numberOfDays;
  final double weight; // in tons
  final double totalCost;
  final String status; // reserved, active, completed, cancelled
  final DateTime checkInDate;
  final DateTime checkOutDate;
  final DateTime? actualCheckInDate;
  final DateTime? actualCheckOutDate;
  final String? notes;
  final DateTime createdAt;

  StorageReservation({
    required this.id,
    required this.shipmentId,
    required this.warehouseId,
    required this.traderId,
    required this.numberOfDays,
    required this.weight,
    required this.totalCost,
    required this.status,
    required this.checkInDate,
    required this.checkOutDate,
    this.actualCheckInDate,
    this.actualCheckOutDate,
    this.notes,
    required this.createdAt,
  });

  factory StorageReservation.fromJson(Map<String, dynamic> json) {
    return StorageReservation(
      id: json['id'] ?? '',
      shipmentId: json['shipment_id'] ?? '',
      warehouseId: json['warehouse_id'] ?? '',
      traderId: json['trader_id'] ?? '',
      numberOfDays: json['number_of_days'] ?? 0,
      weight: (json['weight'] ?? 0).toDouble(),
      totalCost: (json['total_cost'] ?? 0).toDouble(),
      status: json['status'] ?? 'reserved',
      checkInDate: DateTime.parse(json['check_in_date'] ?? DateTime.now().toString()),
      checkOutDate: DateTime.parse(json['check_out_date'] ?? DateTime.now().toString()),
      actualCheckInDate: json['actual_check_in_date'] != null
          ? DateTime.parse(json['actual_check_in_date'])
          : null,
      actualCheckOutDate: json['actual_check_out_date'] != null
          ? DateTime.parse(json['actual_check_out_date'])
          : null,
      notes: json['notes'],
      createdAt: DateTime.parse(json['created_at'] ?? DateTime.now().toString()),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'shipment_id': shipmentId,
      'warehouse_id': warehouseId,
      'trader_id': traderId,
      'number_of_days': numberOfDays,
      'weight': weight,
      'total_cost': totalCost,
      'status': status,
      'check_in_date': checkInDate.toIso8601String(),
      'check_out_date': checkOutDate.toIso8601String(),
      'actual_check_in_date': actualCheckInDate?.toIso8601String(),
      'actual_check_out_date': actualCheckOutDate?.toIso8601String(),
      'notes': notes,
      'created_at': createdAt.toIso8601String(),
    };
  }
}
