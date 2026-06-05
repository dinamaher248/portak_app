class User {
  final String id;
  final String name;
  final String phone;
  final String? email;
  final String? roleName;
  final String status;
  final String? avatarUrl;
  final String? companyName;
  final String? address;
  final DateTime? lastLogin;
  final DateTime createdAt;

  User({
    required this.id,
    required this.name,
    required this.phone,
    this.email,
    this.roleName,
    this.status = 'active',
    this.avatarUrl,
    this.companyName,
    this.address,
    this.lastLogin,
    required this.createdAt,
  });

  factory User.fromJson(Map<String, dynamic> json) => User(
        id: json['id'] ?? '',
        name: json['name'] ?? '',
        phone: json['phone'] ?? '',
        email: json['email'],
        roleName: json['role_name'],
        status: json['status'] ?? 'active',
        avatarUrl: json['avatar_url'],
        companyName: json['company_name'],
        address: json['address'],
        lastLogin: json['last_login'] != null ? DateTime.tryParse(json['last_login']) : null,
        createdAt: DateTime.tryParse(json['created_at'] ?? '') ?? DateTime.now(),
      );

  Map<String, dynamic> toJson() => {
        'id': id, 'name': name, 'phone': phone,
        'email': email, 'role_name': roleName, 'status': status,
        'avatar_url': avatarUrl, 'company_name': companyName,
        'address': address,
      };

  User copyWith({
    String? name, String? email, String? avatarUrl,
    String? companyName, String? address, String? status,
  }) => User(
        id: id, name: name ?? this.name, phone: phone,
        email: email ?? this.email, roleName: roleName,
        status: status ?? this.status, avatarUrl: avatarUrl ?? this.avatarUrl,
        companyName: companyName ?? this.companyName,
        address: address ?? this.address, lastLogin: lastLogin, createdAt: createdAt,
      );

  bool get isCustomer => roleName == 'customer';
  bool get isCustomsAgent => roleName == 'customs_agent';
  bool get isDriver => roleName == 'driver';
  bool get isAdmin => roleName == 'admin';
  bool get isEmployee => roleName == 'employee';
  bool get isWarehouseManager => roleName == 'warehouse_manager';
  bool get isStaff => isAdmin || isEmployee || isWarehouseManager;
  String get initials => name.split(' ').map((p) => p.isNotEmpty ? p[0] : '').take(2).join().toUpperCase();
}

class AuthResponse {
  final String token;
  final User user;
  final DateTime expiresAt;

  AuthResponse({required this.token, required this.user, required this.expiresAt});

  factory AuthResponse.fromJson(Map<String, dynamic> json) => AuthResponse(
        token: json['token'] ?? '',
        user: User.fromJson(json['user']),
        expiresAt: DateTime.tryParse(json['expires_at'] ?? '') ?? DateTime.now(),
      );

  Map<String, dynamic> toJson() => {
        'token': token, 'user': user.toJson(),
        'expires_at': expiresAt.toIso8601String(),
      };
}
