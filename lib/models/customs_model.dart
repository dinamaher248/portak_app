class CustomsOfficer {
  final String id;
  final String name;
  final String officerId;
  final String email;
  final String phone;
  final String department;
  final String? profileImage;
  final bool isActive;
  final DateTime createdAt;

  CustomsOfficer({
    required this.id,
    required this.name,
    required this.officerId,
    required this.email,
    required this.phone,
    required this.department,
    this.profileImage,
    required this.isActive,
    required this.createdAt,
  });

  factory CustomsOfficer.fromJson(Map<String, dynamic> json) {
    return CustomsOfficer(
      id: json['id'] ?? '',
      name: json['name'] ?? '',
      officerId: json['officer_id'] ?? '',
      email: json['email'] ?? '',
      phone: json['phone'] ?? '',
      department: json['department'] ?? '',
      profileImage: json['profile_image'],
      isActive: json['is_active'] ?? true,
      createdAt: DateTime.parse(json['created_at'] ?? DateTime.now().toString()),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'officer_id': officerId,
      'email': email,
      'phone': phone,
      'department': department,
      'profile_image': profileImage,
      'is_active': isActive,
      'created_at': createdAt.toIso8601String(),
    };
  }
}

class ClearanceRequest {
  final String id;
  final String shipmentId;
  final String status; // pending, awaiting_docs, in_inspection, cleared, rejected
  final String? assignedOfficerId;
  final List<ClearanceDocument> requiredDocuments;
  final List<ClearanceDocument> uploadedDocuments;
  final String? notes;
  final DateTime createdAt;
  final DateTime? clearedAt;
  final String? clearanceStamp;
  final String currentStage; // document_verification, inspection, final_approval

  ClearanceRequest({
    required this.id,
    required this.shipmentId,
    required this.status,
    this.assignedOfficerId,
    required this.requiredDocuments,
    required this.uploadedDocuments,
    this.notes,
    required this.createdAt,
    this.clearedAt,
    this.clearanceStamp,
    required this.currentStage,
  });

  factory ClearanceRequest.fromJson(Map<String, dynamic> json) {
    return ClearanceRequest(
      id: json['id'] ?? '',
      shipmentId: json['shipment_id'] ?? '',
      status: json['status'] ?? 'pending',
      assignedOfficerId: json['assigned_officer_id'],
      requiredDocuments: List<ClearanceDocument>.from(
        (json['required_documents'] as List?)?.map((d) => ClearanceDocument.fromJson(d)) ?? [],
      ),
      uploadedDocuments: List<ClearanceDocument>.from(
        (json['uploaded_documents'] as List?)?.map((d) => ClearanceDocument.fromJson(d)) ?? [],
      ),
      notes: json['notes'],
      createdAt: DateTime.parse(json['created_at'] ?? DateTime.now().toString()),
      clearedAt: json['cleared_at'] != null ? DateTime.parse(json['cleared_at']) : null,
      clearanceStamp: json['clearance_stamp'],
      currentStage: json['current_stage'] ?? 'document_verification',
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'shipment_id': shipmentId,
      'status': status,
      'assigned_officer_id': assignedOfficerId,
      'required_documents': requiredDocuments.map((d) => d.toJson()).toList(),
      'uploaded_documents': uploadedDocuments.map((d) => d.toJson()).toList(),
      'notes': notes,
      'created_at': createdAt.toIso8601String(),
      'cleared_at': clearedAt?.toIso8601String(),
      'clearance_stamp': clearanceStamp,
      'current_stage': currentStage,
    };
  }
}

class ClearanceDocument {
  final String id;
  final String name;
  final String type; // manifest, invoice, certificate, other
  final String? fileUrl;
  final bool isRequired;
  final bool isUploaded;
  final DateTime? uploadedAt;
  final String? uploadedBy;

  ClearanceDocument({
    required this.id,
    required this.name,
    required this.type,
    this.fileUrl,
    required this.isRequired,
    required this.isUploaded,
    this.uploadedAt,
    this.uploadedBy,
  });

  factory ClearanceDocument.fromJson(Map<String, dynamic> json) {
    return ClearanceDocument(
      id: json['id'] ?? '',
      name: json['name'] ?? '',
      type: json['type'] ?? 'other',
      fileUrl: json['file_url'],
      isRequired: json['is_required'] ?? false,
      isUploaded: json['is_uploaded'] ?? false,
      uploadedAt: json['uploaded_at'] != null ? DateTime.parse(json['uploaded_at']) : null,
      uploadedBy: json['uploaded_by'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'type': type,
      'file_url': fileUrl,
      'is_required': isRequired,
      'is_uploaded': isUploaded,
      'uploaded_at': uploadedAt?.toIso8601String(),
      'uploaded_by': uploadedBy,
    };
  }
}
