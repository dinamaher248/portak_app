import 'package:flutter/material.dart';
import '../../../config/theme.dart';
import '../../../widgets/custom_app_bar.dart';
import '../../../widgets/custom_button.dart';

class StorageScreen extends StatelessWidget {
  const StorageScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: const CustomAppBar(
        title: 'Warehouse Storage',
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _buildInfoCard(),
            const SizedBox(height: 24),
            const Text('My Stored Items', style: AppTextStyles.heading4),
            const SizedBox(height: 16),
            _buildStoredItemCard(
              name: 'Spare Parts Batch',
              warehouse: 'Khartoum North Warehouse',
              date: 'Stored since Oct 12, 2023',
              days: 15,
              cost: '45,000 SDG',
            ),
            const SizedBox(height: 12),
            _buildStoredItemCard(
              name: 'Textile Rolls',
              warehouse: 'Port Sudan Central',
              date: 'Stored since Oct 20, 2023',
              days: 7,
              cost: '12,500 SDG',
            ),
            const SizedBox(height: 32),
            CustomButton(
              label: 'Book New Storage',
              onPressed: () {
                Navigator.pushNamed(context, '/storage_selection');
              },
              width: double.infinity,
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildInfoCard() {
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: AppColors.primaryDark,
        borderRadius: BorderRadius.circular(16),
      ),
      child: const Row(
        children: [
          Icon(Icons.inventory_2, color: Colors.white, size: 40),
          SizedBox(width: 16),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Storage Summary',
                  style: TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.bold),
                ),
                SizedBox(height: 4),
                Text(
                  'You have 2 items currently stored across 2 warehouses.',
                  style: TextStyle(color: Colors.white70, fontSize: 13),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildStoredItemCard({
    required String name,
    required String warehouse,
    required String date,
    required int days,
    required String cost,
  }) {
    return Card(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(name, style: AppTextStyles.labelLarge),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  decoration: BoxDecoration(
                    color: AppColors.secondary.withOpacity(0.1),
                    borderRadius: BorderRadius.circular(4),
                  ),
                  child: Text(
                    '$days Days',
                    style: const TextStyle(color: AppColors.secondary, fontSize: 12, fontWeight: FontWeight.bold),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Text(warehouse, style: AppTextStyles.bodyMedium),
            const SizedBox(height: 4),
            Text(date, style: AppTextStyles.bodySmall),
            const Divider(height: 24),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                const Text('Accrued Cost:', style: AppTextStyles.bodyMedium),
                Text(cost, style: const TextStyle(fontWeight: FontWeight.bold, color: AppColors.error)),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
