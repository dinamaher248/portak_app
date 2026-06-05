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
    return Scaffold(
      appBar: const CustomAppBar(
        title: 'Select Storage',
      ),
      body: Column(
        children: [
          Expanded(
            child: SingleChildScrollView(
              padding: const EdgeInsets.only(bottom: 24),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _buildStorageInfoCard(),
                  _buildDaysSelector(),
                  _buildWarehousesList(),
                ],
              ),
            ),
          ),
          _buildBottomActionArea(),
        ],
      ),
    );
  }

  Widget _buildStorageInfoCard() {
    return Container(
      margin: const EdgeInsets.all(AppDimensions.paddingMedium),
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [AppColors.primaryDark, AppColors.primaryLight],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
        boxShadow: [
          BoxShadow(
            color: AppColors.primaryDark.withOpacity(0.3),
            blurRadius: 10,
            offset: const Offset(0, 5),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: Colors.white.withOpacity(0.2),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: const Icon(Icons.inventory_2, color: Colors.white, size: 20),
              ),
              const SizedBox(width: 12),
              const Text(
                'Storage Booking',
                style: TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.bold,
                  color: AppColors.white,
                ),
              ),
            ],
          ),
          const SizedBox(height: 20),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              _infoItem('Shipment Weight', '${_shipmentWeight.toStringAsFixed(2)} Tons'),
              _infoItem('Shipment ID', widget.shipmentId),
            ],
          ),
        ],
      ),
    );
  }

  Widget _infoItem(String label, String value) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: TextStyle(
            color: Colors.white.withOpacity(0.7),
            fontSize: 12,
          ),
        ),
        const SizedBox(height: 4),
        Text(
          value,
          style: const TextStyle(
            fontSize: 16,
            fontWeight: FontWeight.bold,
            color: AppColors.white,
          ),
        ),
      ],
    );
  }

  Widget _buildDaysSelector() {
    return Container(
      margin: const EdgeInsets.symmetric(horizontal: AppDimensions.paddingMedium),
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
        border: Border.all(color: AppColors.lightGray),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Storage Duration', style: AppTextStyles.labelLarge),
          const SizedBox(height: 16),
          Row(
            children: [
              _durationBtn(Icons.remove, () {
                if (_selectedDays > 1) setState(() => _selectedDays--);
              }),
              Expanded(
                child: Container(
                  alignment: Alignment.center,
                  child: Text(
                    '$_selectedDays Day${_selectedDays > 1 ? 's' : ''}',
                    style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                  ),
                ),
              ),
              _durationBtn(Icons.add, () {
                if (_selectedDays < 30) setState(() => _selectedDays++);
              }),
            ],
          ),
        ],
      ),
    );
  }

  Widget _durationBtn(IconData icon, VoidCallback onTap) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: AppColors.primaryDark.withOpacity(0.1),
          borderRadius: BorderRadius.circular(12),
        ),
        child: Icon(icon, color: AppColors.primaryDark),
      ),
    );
  }

  Widget _buildWarehousesList() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Padding(
          padding: EdgeInsets.fromLTRB(AppDimensions.paddingMedium, 24, AppDimensions.paddingMedium, 12),
          child: Text('Available Warehouses', style: AppTextStyles.heading4),
        ),
        ..._warehouses.map(_buildWarehouseCard).toList(),
      ],
    );
  }

  Widget _buildWarehouseCard(StorageWarehouse warehouse) {
    final isSelected = _selectedWarehouseId == warehouse.id;
    final capacityPercent = (warehouse.totalCapacity - warehouse.availableCapacity) / warehouse.totalCapacity;

    return GestureDetector(
      onTap: () => setState(() => _selectedWarehouseId = warehouse.id),
      child: Container(
        margin: const EdgeInsets.symmetric(
          horizontal: AppDimensions.paddingMedium,
          vertical: 8,
        ),
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: isSelected ? AppColors.primaryDark.withOpacity(0.02) : Colors.white,
          border: Border.all(
            color: isSelected ? AppColors.primaryDark : AppColors.lightGray,
            width: isSelected ? 2 : 1,
          ),
          borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Text(
                    warehouse.name,
                    style: AppTextStyles.labelLarge.copyWith(
                      color: isSelected ? AppColors.primaryDark : AppColors.darkGray,
                    ),
                  ),
                ),
                if (isSelected)
                  const Icon(Icons.check_circle, color: AppColors.primaryDark, size: 20),
              ],
            ),
            const SizedBox(height: 4),
            Text(warehouse.address, style: AppTextStyles.bodySmall),
            const SizedBox(height: 16),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text('Capacity:', style: AppTextStyles.bodySmall),
                Text('${(capacityPercent * 100).toInt()}% full', style: AppTextStyles.labelSmall),
              ],
            ),
            const SizedBox(height: 6),
            ClipRRect(
              borderRadius: BorderRadius.circular(4),
              child: LinearProgressIndicator(
                value: capacityPercent,
                backgroundColor: AppColors.lightGray,
                color: capacityPercent > 0.8 ? AppColors.error : AppColors.primaryDark,
                minHeight: 6,
              ),
            ),
            const SizedBox(height: 16),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Row(
                  children: warehouse.amenities.take(2).map((a) => Container(
                    margin: const EdgeInsets.only(right: 8),
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                    decoration: BoxDecoration(
                      color: AppColors.veryLightGray,
                      borderRadius: BorderRadius.circular(4),
                    ),
                    child: Text(a, style: const TextStyle(fontSize: 10)),
                  )).toList(),
                ),
                Text(
                  'SDG ${warehouse.pricePerDay}/day',
                  style: const TextStyle(fontWeight: FontWeight.bold, color: AppColors.secondary),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildBottomActionArea() {
    double totalCost = 0;
    if (_selectedWarehouseId != null) {
      final selectedWarehouse = _warehouses.firstWhere((w) => w.id == _selectedWarehouseId);
      totalCost = selectedWarehouse.pricePerDay * _selectedDays.toDouble();
    }

    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: Colors.white,
        boxShadow: [
          BoxShadow(color: Colors.black.withOpacity(0.05), blurRadius: 10, offset: const Offset(0, -5)),
        ],
      ),
      child: SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (_selectedWarehouseId != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 16),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('Total Storage Cost', style: AppTextStyles.bodyLarge),
                    Text(
                      'SDG ${totalCost.toStringAsFixed(2)}',
                      style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold, color: AppColors.primaryDark),
                    ),
                  ],
                ),
              ),
            CustomButton(
              label: 'Confirm Storage Booking',
              onPressed: _selectedWarehouseId == null
                  ? null
                  : () {
                      Navigator.pop(context, {
                        'warehouseId': _selectedWarehouseId,
                        'days': _selectedDays,
                        'totalCost': totalCost,
                      });
                    },
              width: double.infinity,
            ),
          ],
        ),
      ),
    );
  }
}
