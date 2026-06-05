import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../services/customs_service.dart';
import '../../models/shipment_model.dart';
import '../../config/theme.dart';

class CustomsClearedScreen extends StatefulWidget {
  const CustomsClearedScreen({super.key});

  @override
  State<CustomsClearedScreen> createState() => _CustomsClearedScreenState();
}

class _CustomsClearedScreenState extends State<CustomsClearedScreen> {
  List<Shipment> _shipments = [];
  bool _loading = true;
  int _total = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final result = await CustomsService().getQueue(status: 'customs_released');
      final data = result['data'] as List? ?? [];
      setState(() {
        _shipments = data.map((e) => Shipment.fromJson(e)).toList();
        _total = result['pagination']?['total'] ?? _shipments.length;
      });
    } catch (_) {}
    setState(() => _loading = false);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.grey[50],
      appBar: AppBar(
        title: Text('Cleared Shipments ($_total)'),
        backgroundColor: AppTheme.primaryColor,
        foregroundColor: Colors.white,
        actions: [IconButton(icon: const Icon(Icons.refresh), onPressed: _load)],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _shipments.isEmpty
              ? Center(
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(Icons.check_circle_outline, size: 64, color: Colors.grey[300]),
                      const SizedBox(height: 12),
                      Text('No cleared shipments', style: TextStyle(color: Colors.grey[500])),
                    ],
                  ),
                )
              : ListView.builder(
                  padding: const EdgeInsets.all(16),
                  itemCount: _shipments.length,
                  itemBuilder: (_, i) {
                    final s = _shipments[i];
                    return Container(
                      margin: const EdgeInsets.only(bottom: 12),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(12),
                        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.05), blurRadius: 8)],
                      ),
                      child: ListTile(
                        contentPadding: const EdgeInsets.all(16),
                        leading: Container(
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(color: Colors.green[50], shape: BoxShape.circle),
                          child: const Icon(Icons.check_circle, color: Colors.green),
                        ),
                        title: Text(s.name, style: const TextStyle(fontWeight: FontWeight.bold)),
                        subtitle: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(s.trackingNumber, style: TextStyle(color: Colors.grey[600], fontSize: 12)),
                            Text(
                              DateFormat('MMM d, yyyy').format(s.updatedAt ?? s.createdAt),
                              style: TextStyle(color: Colors.grey[500], fontSize: 11),
                            ),
                          ],
                        ),
                        trailing: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: [
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                              decoration: BoxDecoration(
                                color: Colors.green[50],
                                borderRadius: BorderRadius.circular(8),
                              ),
                              child: const Text('Cleared', style: TextStyle(color: Colors.green, fontSize: 11)),
                            ),
                            if (s.customsFee > 0)
                              Text('SDG ${(s.customsFee + s.customsTax).toStringAsFixed(0)}',
                                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                          ],
                        ),
                        onTap: () => Navigator.pushNamed(context, '/customs/details', arguments: s),
                      ),
                    );
                  },
                ),
    );
  }
}
