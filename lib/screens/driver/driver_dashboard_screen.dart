import 'package:flutter/material.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../widgets/custom_app_bar.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/bottom_nav_bar.dart';
import '../../models/driver_model.dart';

class DriverDashboardScreen extends StatefulWidget {
  const DriverDashboardScreen({Key? key}) : super(key: key);

  @override
  State<DriverDashboardScreen> createState() => _DriverDashboardScreenState();
}

class _DriverDashboardScreenState extends State<DriverDashboardScreen> {
  int _selectedNavIndex = 0;
  
  // Sample driver data
  final Driver _driver = Driver(
    id: '1',
    name: 'Osman Mahjoub',
    phone: '+249123456789',
    email: 'osman@portak.com',
    licenseNumber: 'LIC-2024-001',
    licenseExpiry: DateTime.now().add(const Duration(days: 365)),
    vehicleType: 'truck',
    vehicleNumber: 'SD-2024-001',
    vehicleCapacity: '25',
    isActive: true,
    rating: 4.8,
    totalTrips: 156,
    totalEarnings: 45000,
    createdAt: DateTime.now(),
  );

  // Sample jobs data
  final List<DeliveryJob> _availableJobs = [
    DeliveryJob(
      id: '1',
      shipmentId: 'PSH-001',
      driverId: '',
      status: 'pending',
      paymentAmount: 4500,
      pickupLocation: 'Port Sudan, Yard 4B',
      dropoffLocation: 'Khartoum Industrial Area',
      createdAt: DateTime.now(),
    ),
    DeliveryJob(
      id: '2',
      shipmentId: 'PSH-002',
      driverId: '',
      status: 'pending',
      paymentAmount: 8200,
      pickupLocation: 'Port Sudan, Yard 2A',
      dropoffLocation: 'Omdurman',
      createdAt: DateTime.now(),
    ),
  ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: CustomAppBar(
        title: 'Driver Dashboard',
        showBackButton: false,
      ),
      body: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // Driver Header
            _buildDriverHeader(),
            
            // Today's Earnings
            _buildEarningsCard(),
            
            // Available Jobs
            _buildAvailableJobsSection(),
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
          BottomNavItem(icon: Icons.work, label: 'Jobs'),
          BottomNavItem(icon: Icons.history, label: 'Activity'),
          BottomNavItem(icon: Icons.attach_money, label: 'Earnings'),
          BottomNavItem(icon: Icons.person, label: 'Profile'),
        ],
      ),
    );
  }

  Widget _buildDriverHeader() {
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
                      _driver.name,
                      style: const TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.bold,
                        color: AppColors.white,
                      ),
                    ),
                    const SizedBox(height: 4),
                    const Text(
                      'ACTIVE DRIVER',
                      style: TextStyle(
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
              const SizedBox(width: 12),
              Container(
                width: 50,
                height: 50,
                decoration: BoxDecoration(
                  color: AppColors.white.withOpacity(0.2),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(Icons.notifications, color: AppColors.white),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildEarningsCard() {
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
          Text(
            'TODAY\'S EARNINGS',
            style: AppTextStyles.labelSmall,
          ),
          const SizedBox(height: 8),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'SDG 14,250',
                    style: AppTextStyles.heading3,
                  ),
                ],
              ),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: AppDimensions.paddingSmall,
                  vertical: 4,
                ),
                decoration: BoxDecoration(
                  color: AppColors.success.withOpacity(0.1),
                  borderRadius: BorderRadius.circular(AppDimensions.radiusSmall),
                ),
                child: Text(
                  '+12.5%',
                  style: TextStyle(
                    color: AppColors.success,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            '3 Trips Completed',
            style: AppTextStyles.bodySmall,
          ),
        ],
      ),
    );
  }

  Widget _buildAvailableJobsSection() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(
            horizontal: AppDimensions.paddingMedium,
            vertical: AppDimensions.paddingMedium,
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'Available Jobs (${_availableJobs.length})',
                style: AppTextStyles.heading4,
              ),
              TextButton(
                onPressed: () {
                  // Show live updates
                },
                child: const Text('Live Updates'),
              ),
            ],
          ),
        ),
        ..._availableJobs.map((job) {
          return _buildJobCard(job);
        }).toList(),
        const SizedBox(height: AppDimensions.paddingLarge),
      ],
    );
  }

  Widget _buildJobCard(DeliveryJob job) {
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
          // Header with payment
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'General Cargo (50 Boxes)',
                style: AppTextStyles.labelLarge,
              ),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: AppDimensions.paddingSmall,
                  vertical: 4,
                ),
                decoration: BoxDecoration(
                  color: AppColors.primaryDark,
                  borderRadius: BorderRadius.circular(AppDimensions.radiusSmall),
                ),
                child: Text(
                  'SDG ${job.paymentAmount.toStringAsFixed(0)}',
                  style: const TextStyle(
                    color: AppColors.white,
                    fontWeight: FontWeight.bold,
                    fontSize: 12,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            'Industrial parts - 2.4 Tons',
            style: AppTextStyles.bodySmall,
          ),
          const SizedBox(height: AppDimensions.paddingMedium),
          
          // Pickup and Dropoff
          Row(
            children: [
              Icon(Icons.location_on, color: AppColors.primaryDark, size: 16),
              const SizedBox(width: 8),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('PICKUP', style: AppTextStyles.labelSmall),
                    Text(job.pickupLocation, style: AppTextStyles.bodySmall),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Icon(Icons.location_on, color: AppColors.secondary, size: 16),
              const SizedBox(width: 8),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('DROP-OFF', style: AppTextStyles.labelSmall),
                    Text(job.dropoffLocation, style: AppTextStyles.bodySmall),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: AppDimensions.paddingMedium),
          
          // Action Buttons
          Row(
            children: [
              Expanded(
                child: CustomButton(
                  label: 'Accept Job',
                  onPressed: () {
                    _showJobAcceptDialog(job);
                  },
                  type: ButtonType.primary,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: CustomButton(
                  label: 'Details',
                  onPressed: () {
                    Navigator.of(context).pushNamed('/driver_job_details', arguments: job.id);
                  },
                  type: ButtonType.outline,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  void _showJobAcceptDialog(DeliveryJob job) {
    showDialog(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Accept Job?'),
        content: Text(
          'Accept delivery job for SDG ${job.paymentAmount.toStringAsFixed(0)}?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Cancel'),
          ),
          TextButton(
            onPressed: () {
              Navigator.pop(context);
              ScaffoldMessenger.of(context).showSnackBar(
                const SnackBar(content: Text('Job accepted successfully!')),
              );
            },
            child: const Text('Accept'),
          ),
        ],
      ),
    );
  }

  void _handleNavigation(int index) {
    switch (index) {
      case 0:
        // Jobs - already here
        break;
      case 1:
        Navigator.of(context).pushNamed('/driver_activity');
        break;
      case 2:
        Navigator.of(context).pushNamed('/driver_earnings');
        break;
      case 3:
        Navigator.of(context).pushNamed('/driver_profile');
        break;
    }
  }
}
