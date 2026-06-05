import 'package:flutter/material.dart';
import '../config/theme.dart';
import '../config/constants.dart';
import '../models/shipment_model.dart';

class ShipmentCard extends StatelessWidget {
  final Shipment shipment;
  final VoidCallback? onTap;
  final VoidCallback? onTrackTap;

  const ShipmentCard({
    Key? key,
    required this.shipment,
    this.onTap,
    this.onTrackTap,
  }) : super(key: key);

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.symmetric(
        horizontal: AppDimensions.paddingMedium,
        vertical: AppDimensions.paddingSmall,
      ),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppDimensions.radiusMedium),
        child: Padding(
          padding: const EdgeInsets.all(AppDimensions.paddingMedium),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _buildHeader(),
              const SizedBox(height: AppDimensions.paddingMedium),
              _buildRoute(),
              const SizedBox(height: AppDimensions.paddingMedium),
              _buildDetails(),
              if (shipment.driverName != null) ...[
                const SizedBox(height: AppDimensions.paddingMedium),
                _buildDriver(),
              ],
              const SizedBox(height: AppDimensions.paddingMedium),
              _buildAction(),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildHeader() {
    return Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                shipment.name,
                style: AppTextStyles.labelLarge,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
              const SizedBox(height: 4),
              Text(
                'Tracking: ${shipment.trackingNumber}',
                style: AppTextStyles.bodySmall,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ],
          ),
        ),
        _buildStatusBadge(),
      ],
    );
  }

  Widget _buildRoute() {
    return Row(
      children: [
        Expanded(
          child: Text(
            shipment.sourcePort,
            style: AppTextStyles.bodyMedium,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
          ),
        ),
        const Icon(Icons.arrow_forward, color: AppColors.primaryDark),
        Expanded(
          child: Text(
            shipment.destination,
            style: AppTextStyles.bodyMedium,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            textAlign: TextAlign.end,
          ),
        ),
      ],
    );
  }

  Widget _buildDetails() {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        _detail('ETA', _formatDate(shipment.estimatedDelivery)),
        _detail('Weight', '${shipment.weight} kg'),
        _detail('Cost', '${shipment.cost} SDG'),
      ],
    );
  }

  Widget _buildDriver() {
    return Container(
      padding: const EdgeInsets.all(AppDimensions.paddingSmall),
      decoration: BoxDecoration(
        color: AppColors.veryLightGray,
        borderRadius: BorderRadius.circular(AppDimensions.radiusMedium),
      ),
      child: Row(
        children: [
          const Icon(Icons.person, size: 16, color: AppColors.primaryDark),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              'Driver: ${shipment.driverName}',
              style: AppTextStyles.bodySmall,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildAction() {
    return SizedBox(
      width: double.infinity,
      child: ElevatedButton(
        onPressed: onTrackTap,
        style: ElevatedButton.styleFrom(
          backgroundColor: AppColors.primaryDark,
        ),
        child: const Text('Track Shipment'),
      ),
    );
  }

  Widget _detail(String label, String value) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppTextStyles.labelSmall),
        const SizedBox(height: 2),
        Text(value, style: AppTextStyles.bodySmall),
      ],
    );
  }

  Widget _buildStatusBadge() {
    final status = shipment.status;

    Color bg;
    Color fg;
    String text;

    switch (status) {
      case 'in_clearance':
        bg = AppColors.inClearance.withOpacity(0.15);
        fg = AppColors.inClearance;
        text = 'In Clearance';
        break;
      case 'in_transit':
        bg = AppColors.inTransit.withOpacity(0.15);
        fg = AppColors.inTransit;
        text = 'In Transit';
        break;
      case 'delivered':
        bg = AppColors.delivered.withOpacity(0.15);
        fg = AppColors.delivered;
        text = 'Delivered';
        break;
      default:
        bg = AppColors.lightGray;
        fg = AppColors.mediumGray;
        text = 'Pending';
    }

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(AppDimensions.radiusSmall),
      ),
      child: Text(
        text,
        style: TextStyle(
          color: fg,
          fontSize: 12,
          fontWeight: FontWeight.bold,
        ),
      ),
    );
  }

  String _formatDate(DateTime? date) {
    if (date == null) return 'N/A';
    return '${date.day.toString().padLeft(2, '0')}/${date.month.toString().padLeft(2, '0')}/${date.year}';
  }
}