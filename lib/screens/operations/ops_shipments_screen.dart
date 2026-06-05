import 'package:flutter/material.dart';
import '../../services/shipment_service.dart';
import '../../models/shipment_model.dart';
import '../../config/theme.dart';

class OpsShipmentsScreen extends StatefulWidget {
  const OpsShipmentsScreen({super.key});

  @override
  State<OpsShipmentsScreen> createState() => _OpsShipmentsScreenState();
}

class _OpsShipmentsScreenState extends State<OpsShipmentsScreen> {
  final ShipmentService _shipmentService = ShipmentService();
  List<Shipment> _shipments = [];
  bool _loading = true;
  int _currentPage = 1;
  String? _statusFilter;
  String _searchQuery = '';

  @override
  void initState() {
    super.initState();
    _loadShipments();
  }

  Future<void> _loadShipments() async {
    setState(() => _loading = true);
    try {
      final result = await _shipmentService.getShipments(
        page: _currentPage,
        status: _statusFilter,
        search: _searchQuery.isEmpty ? null : _searchQuery,
      );
      setState(() {
        _shipments = result.data;
        _loading = false;
      });
    } catch (e) {
      setState(() => _loading = false);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Error loading shipments: $e')),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        _buildFilters(),
        Expanded(
          child: _loading 
            ? const Center(child: CircularProgressIndicator())
            : _shipments.isEmpty
              ? const Center(child: Text('No shipments found'))
              : RefreshIndicator(
                  onRefresh: _loadShipments,
                  child: ListView.builder(
                    padding: const EdgeInsets.all(8),
                    itemCount: _shipments.length,
                    itemBuilder: (context, index) {
                      final shipment = _shipments[index];
                      return _buildShipmentCard(shipment);
                    },
                  ),
                ),
        ),
      ],
    );
  }

  Widget _buildFilters() {
    return Padding(
      padding: const EdgeInsets.all(16),
      child: Row(
        children: [
          Expanded(
            child: TextField(
              decoration: const InputDecoration(
                hintText: 'Search tracking #, name...',
                prefixIcon: Icon(Icons.search),
              ),
              onChanged: (val) {
                setState(() => _searchQuery = val);
              },
              onSubmitted: (_) => _loadShipments(),
            ),
          ),
          const SizedBox(width: 16),
          DropdownButton<String>(
            value: _statusFilter,
            hint: const Text('All Status'),
            items: [
              const DropdownMenuItem(value: null, child: Text('All Status')),
              ...['pending', 'in_clearance', 'customs_released', 'in_transit', 'delivered']
                  .map((s) => DropdownMenuItem(value: s, child: Text(s.replaceAll('_', ' ').toUpperCase()))),
            ],
            onChanged: (val) {
              setState(() => _statusFilter = val);
              _loadShipments();
            },
          ),
        ],
      ),
    );
  }

  Widget _buildShipmentCard(Shipment shipment) {
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        title: Text(shipment.trackingNumber, style: const TextStyle(fontWeight: FontWeight.bold)),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('${shipment.name} - ${shipment.destination}'),
            Text('Status: ${shipment.statusLabel}', style: TextStyle(color: _getStatusColor(shipment.status))),
          ],
        ),
        trailing: const Icon(Icons.chevron_right),
        onTap: () {
          Navigator.pushNamed(context, '/shipment_details', arguments: shipment.id);
        },
      ),
    );
  }

  Color _getStatusColor(String status) {
    switch (status) {
      case 'delivered': return Colors.green;
      case 'in_transit': return Colors.orange;
      case 'in_clearance': return Colors.blue;
      case 'customs_hold': return Colors.red;
      default: return Colors.grey;
    }
  }
}
