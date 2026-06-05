import 'package:flutter/material.dart';
import '../../services/operations_service.dart';
import '../../config/theme.dart';

class OpsWarehouseScreen extends StatefulWidget {
  const OpsWarehouseScreen({super.key});

  @override
  State<OpsWarehouseScreen> createState() => _OpsWarehouseScreenState();
}

class _OpsWarehouseScreenState extends State<OpsWarehouseScreen> {
  final OperationsService _opsService = OperationsService();
  List<dynamic> _warehouses = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadWarehouses();
  }

  Future<void> _loadWarehouses() async {
    setState(() => _loading = true);
    try {
      final result = await _opsService.getWarehouses();
      setState(() {
        _warehouses = result['data'] ?? [];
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
    return Scaffold(
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _warehouses.isEmpty
              ? const Center(child: Text('No warehouses found'))
              : ListView.builder(
                  padding: const EdgeInsets.all(16),
                  itemCount: _warehouses.length,
                  itemBuilder: (context, index) {
                    final wh = _warehouses[index];
                    final double capacity = (wh['capacity_used'] ?? 0).toDouble();
                    final double total = (wh['total_capacity'] ?? 100).toDouble();
                    final double percentage = capacity / total;

                    return Card(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text(wh['name'] ?? 'Unnamed', style: AppTextStyles.heading4),
                                Chip(
                                  label: Text(wh['status'] ?? 'active'),
                                  backgroundColor: wh['status'] == 'active' ? Colors.green.withOpacity(0.1) : Colors.red.withOpacity(0.1),
                                ),
                              ],
                            ),
                            Text(wh['location'] ?? 'No location'),
                            const SizedBox(height: 16),
                            Text('Capacity: $capacity / $total'),
                            const SizedBox(height: 8),
                            LinearProgressIndicator(
                              value: percentage,
                              backgroundColor: Colors.grey[200],
                              color: percentage > 0.9 ? Colors.red : (percentage > 0.7 ? Colors.orange : Colors.blue),
                            ),
                          ],
                        ),
                      ),
                    );
                  },
                ),
      floatingActionButton: FloatingActionButton(
        onPressed: () {},
        child: const Icon(Icons.add),
      ),
    );
  }
}
