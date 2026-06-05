import 'package:flutter/material.dart';
import '../../services/operations_service.dart';
import '../../config/theme.dart';

class OpsDriversScreen extends StatefulWidget {
  const OpsDriversScreen({super.key});

  @override
  State<OpsDriversScreen> createState() => _OpsDriversScreenState();
}

class _OpsDriversScreenState extends State<OpsDriversScreen> {
  final OperationsService _opsService = OperationsService();
  List<dynamic> _drivers = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadDrivers();
  }

  Future<void> _loadDrivers() async {
    setState(() => _loading = true);
    try {
      final result = await _opsService.getDrivers();
      setState(() {
        _drivers = result['data'] ?? [];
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
          : _drivers.isEmpty
              ? const Center(child: Text('No drivers found'))
              : ListView.builder(
                  padding: const EdgeInsets.all(16),
                  itemCount: _drivers.length,
                  itemBuilder: (context, index) {
                    final driver = _drivers[index];
                    return Card(
                      child: ListTile(
                        leading: const CircleAvatar(child: Icon(Icons.person)),
                        title: Text(driver['name'] ?? 'Unknown Driver'),
                        subtitle: Text('${driver['phone'] ?? ''} • ${driver['vehicle_type'] ?? 'No vehicle'}'),
                        trailing: Switch(
                          value: driver['is_available'] ?? false,
                          onChanged: (val) async {
                            try {
                              await _opsService.updateDriverAvailability(driver['id'], val);
                              _loadDrivers();
                            } catch (e) {
                              if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Error: $e')));
                            }
                          },
                        ),
                      ),
                    );
                  },
                ),
      floatingActionButton: FloatingActionButton(
        onPressed: () {},
        child: const Icon(Icons.person_add),
      ),
    );
  }
}
