import 'package:flutter/material.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../widgets/custom_app_bar.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/bottom_nav_bar.dart';
import '../../models/customs_model.dart';

class CustomsDashboardScreen extends StatefulWidget {
  const CustomsDashboardScreen({Key? key}) : super(key: key);

  @override
  State<CustomsDashboardScreen> createState() => _CustomsDashboardScreenState();
}

class _CustomsDashboardScreenState extends State<CustomsDashboardScreen> {
  int _selectedNavIndex = 0;
  String _selectedFilter = 'All Shipments';

  final CustomsOfficer _officer = CustomsOfficer(
    id: '1',
    name: 'Ahmed Hassan',
    officerId: '#C-104',
    email: 'ahmed@customs.gov.sd',
    phone: '+249912345678',
    department: 'Port Sudan Customs',
    isActive: true,
    createdAt: DateTime.now(),
  );

  final List<ClearanceRequest> _shipments = [
    ClearanceRequest(
      id: '1',
      shipmentId: 'SHP-99201',
      status: 'awaiting_docs',
      assignedOfficerId: '1',
      requiredDocuments: [
        ClearanceDocument(
          id: '1',
          name: 'Manifest_SHP201.pdf',
          type: 'manifest',
          isRequired: true,
          isUploaded: true,
        ),
        ClearanceDocument(
          id: '2',
          name: 'Commercial_Invoice.pdf',
          type: 'invoice',
          isRequired: true,
          isUploaded: false,
        ),
      ],
      uploadedDocuments: [],
      currentStage: 'document_verification',
      createdAt: DateTime.now().subtract(const Duration(hours: 2)),
    ),
    ClearanceRequest(
      id: '2',
      shipmentId: 'SHP-99188',
      status: 'in_inspection',
      assignedOfficerId: '1',
      requiredDocuments: [],
      uploadedDocuments: [],
      currentStage: 'inspection',
      createdAt: DateTime.now().subtract(const Duration(hours: 5)),
    ),
  ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: CustomAppBar(
        title: 'Customs Queue',
        showBackButton: false,
      ),
      body: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _buildOfficerHeader(),
            _buildStatsCards(),
            _buildFilterTabs(),
            _buildShipmentsList(),
          ],
        ),
      ),
      bottomNavigationBar: CustomBottomNavBar(
        currentIndex: _selectedNavIndex,
        onTap: (index) {
          setState(() => _selectedNavIndex = index);
          _handleNavigation(index);
        },
        items: [
          BottomNavItem(icon: Icons.queue, label: 'Queue'),
          BottomNavItem(icon: Icons.check_circle, label: 'Cleared'),
          BottomNavItem(icon: Icons.person, label: 'Profile'),
        ],
      ),
    );
  }

  Widget _buildOfficerHeader() {
    return Container(
      margin: const EdgeInsets.all(AppDimensions.paddingMedium),
      padding: const EdgeInsets.all(AppDimensions.paddingMedium),
      decoration: BoxDecoration(
        color: AppColors.primaryDark,
        borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Customs Queue',
                      style: const TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.bold,
                        color: AppColors.white,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      'Officer ID: ${_officer.officerId}',
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.white,
                      ),
                    ),
                  ],
                ),
              ),
              Container(
                width: 50,
                height: 50,
                decoration: BoxDecoration(
                  color: AppColors.white.withOpacity(0.2),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(Icons.person, color: AppColors.white),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildStatsCards() {
    return Padding(
      padding: const EdgeInsets.symmetric(
        horizontal: AppDimensions.paddingMedium,
        vertical: AppDimensions.paddingSmall,
      ),
      child: Row(
        children: [
          Expanded(
            child: _buildStatCard(
              title: 'PENDING',
              value: '28',
              color: AppColors.warning,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: _buildStatCard(
              title: 'CLEARED TODAY',
              value: '14',
              color: AppColors.success,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildStatCard({
    required String title,
    required String value,
    required Color color,
  }) {
    return Container(
      padding: const EdgeInsets.all(AppDimensions.paddingMedium),
      decoration: BoxDecoration(
        color: AppColors.primaryDark,
        borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: const TextStyle(
              fontSize: 12,
              color: AppColors.white,
              fontWeight: FontWeight.w500,
            ),
          ),
          const SizedBox(height: 8),
          Text(
            value,
            style: const TextStyle(
              fontSize: 24,
              fontWeight: FontWeight.bold,
              color: AppColors.white,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildFilterTabs() {
    final filters = ['All Shipments', 'High Priority', 'Document Review'];
    
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.symmetric(
        horizontal: AppDimensions.paddingMedium,
        vertical: AppDimensions.paddingSmall,
      ),
      child: Row(
        children: filters.map((filter) {
          final isSelected = _selectedFilter == filter;
          return Padding(
            padding: const EdgeInsets.only(right: 8),
            child: GestureDetector(
              onTap: () => setState(() => _selectedFilter = filter),
              child: Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: AppDimensions.paddingMedium,
                  vertical: 8,
                ),
                decoration: BoxDecoration(
                  color: isSelected ? AppColors.primaryDark : AppColors.veryLightGray,
                  borderRadius: BorderRadius.circular(AppDimensions.radiusSmall),
                ),
                child: Text(
                  filter,
                  style: TextStyle(
                    color: isSelected ? AppColors.white : AppColors.darkGray,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
            ),
          );
        }).toList(),
      ),
    );
  }

  Widget _buildShipmentsList() {
    return Column(
      children: _shipments.map((shipment) {
        return _buildShipmentCard(shipment);
      }).toList(),
    );
  }

  Widget _buildShipmentCard(ClearanceRequest shipment) {
    return Container(
      margin: const EdgeInsets.symmetric(
        horizontal: AppDimensions.paddingMedium,
        vertical: AppDimensions.paddingSmall,
      ),
      padding: const EdgeInsets.all(AppDimensions.paddingMedium),
      decoration: BoxDecoration(
        color: AppColors.white,
        borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(0.1),
            blurRadius: 10,
            offset: const Offset(0, 5),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Header with status
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                shipment.shipmentId,
                style: AppTextStyles.labelLarge,
              ),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: AppDimensions.paddingSmall,
                  vertical: 4,
                ),
                decoration: BoxDecoration(
                  color: _getStatusColor(shipment.status).withOpacity(0.1),
                  borderRadius: BorderRadius.circular(AppDimensions.radiusSmall),
                ),
                child: Text(
                  _getStatusLabel(shipment.status),
                  style: TextStyle(
                    color: _getStatusColor(shipment.status),
                    fontWeight: FontWeight.bold,
                    fontSize: 12,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            'Arrived: ${_getTimeAgo(shipment.createdAt)}',
            style: AppTextStyles.bodySmall,
          ),
          const SizedBox(height: 12),
          
          // Trader info
          Text(
            'Trader: Al-Amal Trading',
            style: AppTextStyles.bodySmall,
          ),
          const SizedBox(height: 4),
          Text(
            'Type: Industrial',
            style: AppTextStyles.bodySmall,
          ),
          const SizedBox(height: AppDimensions.paddingMedium),
          
          // Action Button
          CustomButton(
            label: shipment.status == 'awaiting_docs' 
                ? 'Review Documents' 
                : 'Update Status',
            onPressed: () {
              Navigator.of(context).pushNamed(
                '/customs_detail',
                arguments: shipment.id,
              );
            },
            type: ButtonType.primary,
            width: double.infinity,
          ),
        ],
      ),
    );
  }

  Color _getStatusColor(String status) {
    switch (status) {
      case 'awaiting_docs':
        return AppColors.warning;
      case 'in_inspection':
        return AppColors.info;
      case 'cleared':
        return AppColors.success;
      case 'rejected':
        return AppColors.error;
      default:
        return AppColors.mediumGray;
    }
  }

  String _getStatusLabel(String status) {
    switch (status) {
      case 'awaiting_docs':
        return 'Awaiting Docs';
      case 'in_inspection':
        return 'In Inspection';
      case 'cleared':
        return 'Cleared';
      case 'rejected':
        return 'Rejected';
      default:
        return 'Pending';
    }
  }

  String _getTimeAgo(DateTime dateTime) {
    final now = DateTime.now();
    final difference = now.difference(dateTime);
    
    if (difference.inMinutes < 60) {
      return '${difference.inMinutes}m ago';
    } else if (difference.inHours < 24) {
      return '${difference.inHours}h ago';
    } else {
      return '${difference.inDays}d ago';
    }
  }

  void _handleNavigation(int index) {
    switch (index) {
      case 0:
        // Queue - already here
        break;
      case 1:
        Navigator.of(context).pushNamed('/customs_cleared');
        break;
      case 2:
        Navigator.of(context).pushNamed('/customs_profile');
        break;
    }
  }
}
