import 'package:flutter/material.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../widgets/custom_app_bar.dart';
import '../../widgets/custom_button.dart';
import '../../models/storage_model.dart';

class StorageSelectionScreen extends StatefulWidget {
  final String shipmentId;

  const StorageSelectionScreen({
    Key? key,
    required this.shipmentId,
  }) : super(key: key);

  @override
  State<StorageSelectionScreen> createState() => _StorageSelectionScreenState();
}

class _StorageSelectionScreenState extends State<StorageSelectionScreen> {
  String? _selectedWarehouseId;
  int _selectedDays = 1;
  final double _shipmentWeight = 2.5;

  final List<StorageWarehouse> _warehouses = [
    StorageWarehouse(
      id: '1',
      name: 'Khartoum Central Warehouse',
      location: 'Khartoum',
      latitude: 15.5527,
      longitude: 32.5353,
      address: 'Block 5, Industrial Area',
      city: 'Khartoum',
      phone: '+249183456789',
      pricePerDay: 500,
      totalCapacity: 1000,
      availableCapacity: 450,
      amenities: ['Climate Control', 'Security', '24/7 Monitoring'],
      isActive: true,
    ),
    StorageWarehouse(
      id: '2',
      name: 'Port Sudan Storage Hub',
      location: 'Port Sudan',
      latitude: 19.6173,
      longitude: 37.2169,
      address: 'Near Port Authority',
      city: 'Port Sudan',
      phone: '+249341234567',
      pricePerDay: 400,
      totalCapacity: 800,
      availableCapacity: 320,
      amenities: ['Port Access', 'Customs Ready', 'Security'],
      isActive: true,
    ),
    StorageWarehouse(
      id: '3',
      name: 'Omdurman Logistics Center',
      location: 'Omdurman',
      latitude: 15.6468,
      longitude: 32.4892,
      address: 'West Bank Industrial',
      city: 'Omdurman',
      phone: '+249187654321',
      pricePerDay: 450,
      totalCapacity: 600,
      availableCapacity: 280,
      amenities: ['Easy Access', 'Security', 'Parking'],
      isActive: true,
    ),
  ];

  @override
  Widget build(BuildContext context) {
    final validIds = _warehouses.map((e) => e.id).toSet();

    if (_selectedWarehouseId != null &&
        !validIds.contains(_selectedWarehouseId)) {
      _selectedWarehouseId = null;
    }

    return Scaffold(
      appBar: const CustomAppBar(
        title: 'Select Storage',
        showBackButton: true,
      ),
      body: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _buildStorageInfoCard(),
            _buildDaysSelector(),
            _buildWarehousesList(),
            _buildPricingCard(),
            _buildActionButtons(),
          ],
        ),
      ),
    );
  }

  Widget _buildStorageInfoCard() {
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
          const Text(
            'Temporary Storage',
            style: TextStyle(
              fontSize: 16,
              fontWeight: FontWeight.bold,
              color: AppColors.white,
            ),
          ),
          const SizedBox(height: 12),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Shipment Weight',
                    style: AppTextStyles.labelSmall.copyWith(
                      color: AppColors.white,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    '${_shipmentWeight.toStringAsFixed(2)} Tons',
                    style: const TextStyle(
                      fontSize: 18,
                      fontWeight: FontWeight.bold,
                      color: AppColors.white,
                    ),
                  ),
                ],
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(
                    'Shipment ID',
                    style: AppTextStyles.labelSmall.copyWith(
                      color: AppColors.white,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    widget.shipmentId,
                    style: const TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.bold,
                      color: AppColors.white,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildDaysSelector() {
    return Container(
      margin: const EdgeInsets.symmetric(
        horizontal: AppDimensions.paddingMedium,
        vertical: AppDimensions.paddingSmall,
      ),
      padding: const EdgeInsets.all(AppDimensions.paddingMedium),
      decoration: BoxDecoration(
        color: AppColors.white,
        borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Storage Duration', style: AppTextStyles.heading4),
          const SizedBox(height: AppDimensions.paddingMedium),
          Row(
            children: [
              IconButton(
                onPressed: _selectedDays > 1
                    ? () => setState(() => _selectedDays--)
                    : null,
                icon: const Icon(Icons.remove_circle),
                color: AppColors.primaryDark,
              ),
              Expanded(
                child: Container(
                  padding: const EdgeInsets.symmetric(vertical: 12),
                  color: AppColors.veryLightGray,
                  child: Text(
                    '$_selectedDays Day${_selectedDays > 1 ? 's' : ''}',
                    textAlign: TextAlign.center,
                  ),
                ),
              ),
              IconButton(
                onPressed: _selectedDays < 30
                    ? () => setState(() => _selectedDays++)
                    : null,
                icon: const Icon(Icons.add_circle),
                color: AppColors.primaryDark,
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildWarehousesList() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Padding(
          padding: EdgeInsets.all(AppDimensions.paddingMedium),
          child: Text('Available Warehouses', style: AppTextStyles.heading4),
        ),
        ..._warehouses.map(_buildWarehouseCard).toList(),
      ],
    );
  }

  Widget _buildWarehouseCard(StorageWarehouse warehouse) {
    final isSelected = _selectedWarehouseId == warehouse.id;

    return GestureDetector(
      onTap: () => setState(() => _selectedWarehouseId = warehouse.id),
      child: Container(
        margin: const EdgeInsets.symmetric(
          horizontal: AppDimensions.paddingMedium,
          vertical: AppDimensions.paddingSmall,
        ),
        padding: const EdgeInsets.all(AppDimensions.paddingMedium),
        decoration: BoxDecoration(
          color: isSelected
              ? AppColors.primaryDark.withOpacity(0.05)
              : AppColors.white,
          border: Border.all(
            color: isSelected ? AppColors.primaryDark : AppColors.lightGray,
          ),
          borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(warehouse.name),
            const SizedBox(height: 8),
            Text(warehouse.city),
            const SizedBox(height: 8),
            LinearProgressIndicator(
              value: (warehouse.totalCapacity - warehouse.availableCapacity) /
                  warehouse.totalCapacity,
            ),
            const SizedBox(height: 8),
            Text('SDG ${warehouse.pricePerDay} / day'),
          ],
        ),
      ),
    );
  }

  Widget _buildPricingCard() {
    if (_selectedWarehouseId == null) {
      return const Padding(
        padding: EdgeInsets.all(AppDimensions.paddingMedium),
        child: Text('Select warehouse to see cost'),
      );
    }

    final selectedWarehouse =
    _warehouses.firstWhere((w) => w.id == _selectedWarehouseId);

    final totalCost =
        selectedWarehouse.pricePerDay * _selectedDays;

    return Container(
      margin: const EdgeInsets.all(AppDimensions.paddingMedium),
      padding: const EdgeInsets.all(AppDimensions.paddingMedium),
      color: AppColors.veryLightGray,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Cost Breakdown'),
          Text('Daily: SDG ${selectedWarehouse.pricePerDay}'),
          Text('Days: $_selectedDays'),
          Text('Total: SDG $totalCost'),
        ],
      ),
    );
  }

  Widget _buildActionButtons() {
    return Padding(
      padding: const EdgeInsets.all(AppDimensions.paddingMedium),
      child: Row(
        children: [
          Expanded(
            child: CustomButton(
              label: 'Cancel',
              onPressed: () => Navigator.pop(context),
              type: ButtonType.outline,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: CustomButton(
              label: 'Confirm Storage',
              onPressed: _selectedWarehouseId == null
                  ? () {
                Navigator.pop(context, {
                  'warehouseId': _selectedWarehouseId,
                  'days': _selectedDays,
                });
              }
                  : null,
              type: ButtonType.primary,
            ),
          ),
        ],
      ),
    );
  }
}