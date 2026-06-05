class Driver {
  final String id;
  final String name;
  final String phone;
  final String email;
  final String licenseNumber;
  final DateTime licenseExpiry;
  final String vehicleType; // truck, van, car
  final String vehicleNumber;
  final String vehicleCapacity; // in tons
  final bool isActive;
  final double rating;
  final int totalTrips;
  final double totalEarnings;
  final String? profileImage;
  final DateTime createdAt;
  final Map<String, dynamic>? metadata;

  Driver({
    required this.id,
    required this.name,
    required this.phone,
    required this.email,
    required this.licenseNumber,
    required this.licenseExpiry,
    required this.vehicleType,
    required this.vehicleNumber,
    required this.vehicleCapacity,
    required this.isActive,
    required this.rating,
    required this.totalTrips,
    required this.totalEarnings,
    this.profileImage,
    required this.createdAt,
    this.metadata,
  });

  factory Driver.fromJson(Map<String, dynamic> json) {
    return Driver(
      id: json['id'] ?? '',
      name: json['name'] ?? '',
      phone: json['phone'] ?? '',
      email: json['email'] ?? '',
      licenseNumber: json['license_number'] ?? '',
      licenseExpiry: DateTime.parse(json['license_expiry'] ?? DateTime.now().toString()),
      vehicleType: json['vehicle_type'] ?? 'truck',
      vehicleNumber: json['vehicle_number'] ?? '',
      vehicleCapacity: json['vehicle_capacity'] ?? '0',
      isActive: json['is_active'] ?? true,
      rating: (json['rating'] ?? 0).toDouble(),
      totalTrips: json['total_trips'] ?? 0,
      totalEarnings: (json['total_earnings'] ?? 0).toDouble(),
      profileImage: json['profile_image'],
      createdAt: DateTime.parse(json['created_at'] ?? DateTime.now().toString()),
      metadata: json['metadata'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'phone': phone,
      'email': email,
      'license_number': licenseNumber,
      'license_expiry': licenseExpiry.toIso8601String(),
      'vehicle_type': vehicleType,
      'vehicle_number': vehicleNumber,
      'vehicle_capacity': vehicleCapacity,
      'is_active': isActive,
      'rating': rating,
      'total_trips': totalTrips,
      'total_earnings': totalEarnings,
      'profile_image': profileImage,
      'created_at': createdAt.toIso8601String(),
      'metadata': metadata,
    };
  }
}

class DeliveryJob {
  final String id;
  final String shipmentId;
  final String driverId;
  final String status; // pending, accepted, in_progress, completed, cancelled
  final double paymentAmount;
  final String pickupLocation;
  final String dropoffLocation;
  final DateTime createdAt;
  final DateTime? acceptedAt;
  final DateTime? completedAt;
  final String? notes;
  final List<String>? proofImages;
  final double? latitude;
  final double? longitude;

  DeliveryJob({
    required this.id,
    required this.shipmentId,
    required this.driverId,
    required this.status,
    required this.paymentAmount,
    required this.pickupLocation,
    required this.dropoffLocation,
    required this.createdAt,
    this.acceptedAt,
    this.completedAt,
    this.notes,
    this.proofImages,
    this.latitude,
    this.longitude,
  });

  factory DeliveryJob.fromJson(Map<String, dynamic> json) {
    return DeliveryJob(
      id: json['id'] ?? '',
      shipmentId: json['shipment_id'] ?? '',
      driverId: json['driver_id'] ?? '',
      status: json['status'] ?? 'pending',
      paymentAmount: (json['payment_amount'] ?? 0).toDouble(),
      pickupLocation: json['pickup_location'] ?? '',
      dropoffLocation: json['dropoff_location'] ?? '',
      createdAt: DateTime.parse(json['created_at'] ?? DateTime.now().toString()),
      acceptedAt: json['accepted_at'] != null ? DateTime.parse(json['accepted_at']) : null,
      completedAt: json['completed_at'] != null ? DateTime.parse(json['completed_at']) : null,
      notes: json['notes'],
      proofImages: List<String>.from(json['proof_images'] ?? []),
      latitude: (json['latitude'] ?? 0).toDouble(),
      longitude: (json['longitude'] ?? 0).toDouble(),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'shipment_id': shipmentId,
      'driver_id': driverId,
      'status': status,
      'payment_amount': paymentAmount,
      'pickup_location': pickupLocation,
      'dropoff_location': dropoffLocation,
      'created_at': createdAt.toIso8601String(),
      'accepted_at': acceptedAt?.toIso8601String(),
      'completed_at': completedAt?.toIso8601String(),
      'notes': notes,
      'proof_images': proofImages,
      'latitude': latitude,
      'longitude': longitude,
    };
  }
}
