import 'package:flutter/material.dart';
import '../../services/operations_service.dart';
import '../../config/theme.dart';

class OpsReportsScreen extends StatefulWidget {
  const OpsReportsScreen({super.key});

  @override
  State<OpsReportsScreen> createState() => _OpsReportsScreenState();
}

class _OpsReportsScreenState extends State<OpsReportsScreen> {
  final OperationsService _opsService = OperationsService();
  Map<String, dynamic>? _shipmentReport;
  Map<String, dynamic>? _revenueReport;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadReports();
  }

  Future<void> _loadReports() async {
    setState(() => _loading = true);
    try {
      final shipments = await _opsService.getShipmentReport();
      final revenue = await _opsService.getRevenueReport();
      setState(() {
        _shipmentReport = shipments;
        _revenueReport = revenue;
        _loading = false;
      });
    } catch (e) {
      setState(() => _loading = false);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Error: $e')));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        _buildRevenueSection(),
        const SizedBox(height: 24),
        _buildShipmentSection(),
      ],
    );
  }

  Widget _buildRevenueSection() {
    final revenue = _revenueReport ?? {};
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Revenue Report', style: AppTextStyles.heading4),
            const Divider(),
            const SizedBox(height: 16),
            _buildReportRow('Total Revenue', 'SDG ${(revenue['total_revenue'] ?? 0).toStringAsFixed(2)}'),
            _buildReportRow('Average per Shipment', 'SDG ${(revenue['avg_revenue'] ?? 0).toStringAsFixed(2)}'),
            _buildReportRow('This Month', 'SDG ${(revenue['month_revenue'] ?? 0).toStringAsFixed(2)}'),
          ],
        ),
      ),
    );
  }

  Widget _buildShipmentSection() {
    final stats = _shipmentReport ?? {};
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Shipment Volume', style: AppTextStyles.heading4),
            const Divider(),
            const SizedBox(height: 16),
            _buildReportRow('Total Delivered', (stats['delivered'] ?? 0).toString()),
            _buildReportRow('In Transit', (stats['in_transit'] ?? 0).toString()),
            _buildReportRow('Cancelled', (stats['cancelled'] ?? 0).toString()),
          ],
        ),
      ),
    );
  }

  Widget _buildReportRow(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: AppTextStyles.bodyMedium),
          Text(value, style: AppTextStyles.labelLarge),
        ],
      ),
    );
  }
}
