class User {
  final String id;
  final String name;
  final String email;
  final String phone;
  final String? profileImage;
  final String userType; // trader, driver, admin
  final String? companyName;
  final String? companyRegistration;
  final String? address;
  final String? city;
  final bool isVerified;
  final DateTime createdAt;
  final DateTime? lastLogin;
  final Map<String, dynamic>? metadata;

  User({
    required this.id,
    required this.name,
    required this.email,
    required this.phone,
    this.profileImage,
    required this.userType,
    this.companyName,
    this.companyRegistration,
    this.address,
    this.city,
    required this.isVerified,
    required this.createdAt,
    this.lastLogin,
    this.metadata,
  });

  factory User.fromJson(Map<String, dynamic> json) {
    return User(
      id: json['id'] ?? '',
      name: json['name'] ?? '',
      email: json['email'] ?? '',
      phone: json['phone'] ?? '',
      profileImage: json['profile_image'],
      userType: json['user_type'] ?? 'trader',
      companyName: json['company_name'],
      companyRegistration: json['company_registration'],
      address: json['address'],
      city: json['city'],
      isVerified: json['is_verified'] ?? false,
      createdAt: DateTime.parse(json['created_at'] ?? DateTime.now().toString()),
      lastLogin: json['last_login'] != null
          ? DateTime.parse(json['last_login'])
          : null,
      metadata: json['metadata'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'email': email,
      'phone': phone,
      'profile_image': profileImage,
      'user_type': userType,
      'company_name': companyName,
      'company_registration': companyRegistration,
      'address': address,
      'city': city,
      'is_verified': isVerified,
      'created_at': createdAt.toIso8601String(),
      'last_login': lastLogin?.toIso8601String(),
      'metadata': metadata,
    };
  }

  User copyWith({
    String? id,
    String? name,
    String? email,
    String? phone,
    String? profileImage,
    String? userType,
    String? companyName,
    String? companyRegistration,
    String? address,
    String? city,
    bool? isVerified,
    DateTime? createdAt,
    DateTime? lastLogin,
    Map<String, dynamic>? metadata,
  }) {
    return User(
      id: id ?? this.id,
      name: name ?? this.name,
      email: email ?? this.email,
      phone: phone ?? this.phone,
      profileImage: profileImage ?? this.profileImage,
      userType: userType ?? this.userType,
      companyName: companyName ?? this.companyName,
      companyRegistration: companyRegistration ?? this.companyRegistration,
      address: address ?? this.address,
      city: city ?? this.city,
      isVerified: isVerified ?? this.isVerified,
      createdAt: createdAt ?? this.createdAt,
      lastLogin: lastLogin ?? this.lastLogin,
      metadata: metadata ?? this.metadata,
    );
  }
}

class AuthResponse {
  final String token;
  final User user;
  final DateTime expiresAt;

  AuthResponse({
    required this.token,
    required this.user,
    required this.expiresAt,
  });

  factory AuthResponse.fromJson(Map<String, dynamic> json) {
    return AuthResponse(
      token: json['token'] ?? '',
      user: User.fromJson(json['user']),
      expiresAt: DateTime.parse(json['expires_at'] ?? DateTime.now().toString()),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'token': token,
      'user': user.toJson(),
      'expires_at': expiresAt.toIso8601String(),
    };
  }
}
