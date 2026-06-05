import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:intl/intl.dart';
import '../../providers/auth_provider.dart';
import '../../providers/shipment_provider.dart';
import '../../models/shipment_model.dart';
import '../../config/theme.dart';

class CustomsShipmentDetailsScreen extends StatefulWidget {
  const CustomsShipmentDetailsScreen({super.key});

  @override
  State<CustomsShipmentDetailsScreen> createState() => _CustomsShipmentDetailsScreenState();
}

class _CustomsShipmentDetailsScreenState extends State<CustomsShipmentDetailsScreen>
    with SingleTickerProviderStateMixin {
  late TabController _tabController;
  Shipment? _shipment;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 3, vsync: this);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final args = ModalRoute.of(context)?.settings.arguments;
    if (args is Shipment) _shipment = args;
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_shipment == null) {
      return Scaffold(
        appBar: AppBar(title: const Text('Shipment Details')),
        body: const Center(child: Text('No shipment data')),
      );
    }
    final s = _shipment!;
    return Scaffold(
      backgroundColor: Colors.grey[50],
      appBar: AppBar(
        title: Text(s.trackingNumber),
        backgroundColor: AppTheme.primaryColor,
        foregroundColor: Colors.white,
        actions: [
          IconButton(
            icon: const Icon(Icons.upload_file),
            onPressed: () => Navigator.pushNamed(context, '/customs/upload', arguments: s),
            tooltip: 'Upload Documents',
          ),
          if (s.status != 'customs_released' && s.status != 'delivered')
            PopupMenuButton<String>(
              onSelected: (v) {
                if (v == 'update') Navigator.pushNamed(context, '/customs/update', arguments: s);
                if (v == 'costs') Navigator.pushNamed(context, '/customs/costs', arguments: s);
              },
              itemBuilder: (_) => [
                const PopupMenuItem(value: 'update', child: Text('Update Status')),
                const PopupMenuItem(value: 'costs', child: Text('Enter Costs')),
              ],
            ),
        ],
        bottom: TabBar(
          controller: _tabController,
          labelColor: Colors.white,
          unselectedLabelColor: Colors.white60,
          indicatorColor: Colors.white,
          tabs: const [
            Tab(text: 'Info'),
            Tab(text: 'Tracking'),
            Tab(text: 'Costs'),
          ],
        ),
      ),
      body: TabBarView(
        controller: _tabController,
        children: [
          _InfoTab(shipment: s),
          _TrackingTab(shipmentId: s.id),
          _CostsTab(shipment: s),
        ],
      ),
      bottomNavigationBar: _shipment!.status != 'customs_released'
          ? _ActionBar(shipment: s)
          : null,
    );
  }
}

class _InfoTab extends StatelessWidget {
  final Shipment shipment;
  const _InfoTab({required this.shipment});

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Column(
        children: [
          _StatusCard(shipment: shipment),
          const SizedBox(height: 16),
          _InfoCard(title: 'Shipment Details', items: [
            _InfoRow('Name', shipment.name),
            _InfoRow('Category', shipment.category),
            _InfoRow('Weight', '${shipment.weight} kg'),
            _InfoRow('Quantity', '${shipment.quantity}'),
            if (shipment.dimensions != null) _InfoRow('Dimensions', shipment.dimensions!),
            _InfoRow('Source Port', shipment.sourcePort),
            _InfoRow('Destination', shipment.destination),
            _InfoRow('Delivery', shipment.deliveryOption.toUpperCase()),
          ]),
          const SizedBox(height: 16),
          _InfoCard(title: 'Customer Info', items: [
            _InfoRow('Customer', shipment.customerName ?? 'N/A'),
            _InfoRow('Phone', shipment.customerPhone ?? 'N/A'),
          ]),
          if (shipment.holdReason != null) ...[
            const SizedBox(height: 16),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: Colors.red[50],
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: Colors.red[200]!),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Hold Reason', style: TextStyle(color: Colors.red[700], fontWeight: FontWeight.bold)),
                  const SizedBox(height: 4),
                  Text(shipment.holdReason!, style: TextStyle(color: Colors.red[800])),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _TrackingTab extends StatefulWidget {
  final String shipmentId;
  const _TrackingTab({required this.shipmentId});

  @override
  State<_TrackingTab> createState() => _TrackingTabState();
}

class _TrackingTabState extends State<_TrackingTab> {
  List<TrackingEvent> _events = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final prov = context.read<ShipmentProvider>();
      await prov.loadShipmentDetail(widget.shipmentId);
      final detail = prov.selectedShipment;
      if (mounted && detail != null) {
        setState(() { _events = detail.history; _loading = false; });
      }
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_events.isEmpty) return const Center(child: Text('No tracking events'));
    return ListView.builder(
      padding: const EdgeInsets.all(16),
      itemCount: _events.length,
      itemBuilder: (_, i) {
        final e = _events[i];
        final isLast = i == _events.length - 1;
        return Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Column(
              children: [
                Container(
                  width: 14, height: 14,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: i == 0 ? AppTheme.primaryColor : Colors.grey[300],
                  ),
                ),
                if (!isLast) Container(width: 2, height: 60, color: Colors.grey[300]),
              ],
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(bottom: 16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(e.statusLabel, style: const TextStyle(fontWeight: FontWeight.bold)),
                    if (e.location != null) Text(e.location!, style: TextStyle(color: Colors.grey[600], fontSize: 12)),
                    if (e.notes != null) Text(e.notes!, style: const TextStyle(fontSize: 12)),
                    Text(
                      DateFormat('MMM d, yyyy – HH:mm').format(e.createdAt),
                      style: TextStyle(color: Colors.grey[500], fontSize: 11),
                    ),
                  ],
                ),
              ),
            ),
          ],
        );
      },
    );
  }
}

class _CostsTab extends StatelessWidget {
  final Shipment shipment;
  const _CostsTab({required this.shipment});

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: _InfoCard(title: 'Cost Breakdown', items: [
        _InfoRow('Base Cost', 'SDG ${shipment.cost.toStringAsFixed(2)}'),
        _InfoRow('Customs Fee', 'SDG ${shipment.customsFee.toStringAsFixed(2)}'),
        _InfoRow('Customs Tax', 'SDG ${shipment.customsTax.toStringAsFixed(2)}'),
        _InfoRow('Additional Fees', 'SDG ${shipment.additionalFees.toStringAsFixed(2)}'),
        const Divider(),
        _InfoRow('Total', 'SDG ${shipment.totalCost.toStringAsFixed(2)}', bold: true),
      ]),
    );
  }
}

class _ActionBar extends StatelessWidget {
  final Shipment shipment;
  const _ActionBar({required this.shipment});

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Row(
          children: [
            Expanded(
              child: OutlinedButton(
                onPressed: () => Navigator.pushNamed(context, '/customs/costs', arguments: shipment),
                child: const Text('Enter Costs'),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: ElevatedButton(
                onPressed: () => Navigator.pushNamed(context, '/customs/update', arguments: shipment),
                style: ElevatedButton.styleFrom(backgroundColor: AppTheme.primaryColor),
                child: const Text('Update Status', style: TextStyle(color: Colors.white)),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _StatusCard extends StatelessWidget {
  final Shipment shipment;
  const _StatusCard({required this.shipment});

  Color get _statusColor {
    switch (shipment.status) {
      case 'customs_hold': return Colors.red;
      case 'customs_released': return Colors.green;
      case 'in_clearance': return Colors.orange;
      default: return Colors.blue;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: _statusColor.withOpacity(0.1),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: _statusColor.withOpacity(0.3)),
      ),
      child: Column(
        children: [
          Text('Status', style: TextStyle(color: Colors.grey[600], fontSize: 12)),
          const SizedBox(height: 4),
          Text(
            shipment.statusLabel,
            style: TextStyle(color: _statusColor, fontWeight: FontWeight.bold, fontSize: 18),
          ),
        ],
      ),
    );
  }
}

class _InfoCard extends StatelessWidget {
  final String title;
  final List<Widget> items;
  const _InfoCard({required this.title, required this.items});

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.05), blurRadius: 8)],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
            child: Text(title, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
          ),
          const Divider(height: 1),
          Padding(padding: const EdgeInsets.all(16), child: Column(children: items)),
        ],
      ),
    );
  }
}

class _InfoRow extends StatelessWidget {
  final String label;
  final String value;
  final bool bold;
  const _InfoRow(this.label, this.value, {this.bold = false});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 130,
            child: Text(label, style: TextStyle(color: Colors.grey[600], fontSize: 13)),
          ),
          Expanded(
            child: Text(value,
              style: TextStyle(
                fontWeight: bold ? FontWeight.bold : FontWeight.normal,
                fontSize: bold ? 15 : 13,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
