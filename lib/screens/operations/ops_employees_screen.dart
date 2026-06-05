import 'package:flutter/material.dart';
import '../../services/operations_service.dart';
import '../../config/theme.dart';

class OpsEmployeesScreen extends StatefulWidget {
  const OpsEmployeesScreen({super.key});

  @override
  State<OpsEmployeesScreen> createState() => _OpsEmployeesScreenState();
}

class _OpsEmployeesScreenState extends State<OpsEmployeesScreen> {
  final OperationsService _opsService = OperationsService();
  List<dynamic> _employees = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadEmployees();
  }

  Future<void> _loadEmployees() async {
    setState(() => _loading = true);
    try {
      final result = await _opsService.getEmployees();
      setState(() {
        _employees = result['data'] ?? [];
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
          : _employees.isEmpty
              ? const Center(child: Text('No employees found'))
              : ListView.builder(
                  padding: const EdgeInsets.all(16),
                  itemCount: _employees.length,
                  itemBuilder: (context, index) {
                    final emp = _employees[index];
                    return Card(
                      child: ListTile(
                        leading: const CircleAvatar(child: Icon(Icons.badge)),
                        title: Text(emp['name'] ?? ''),
                        subtitle: Text('${emp['role_name']} • ${emp['phone']}'),
                        trailing: IconButton(
                          icon: const Icon(Icons.edit),
                          onPressed: () {},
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
