import 'package:flutter/material.dart';
import '../../services/operations_service.dart';
import '../../config/theme.dart';

class OpsUsersScreen extends StatefulWidget {
  const OpsUsersScreen({super.key});

  @override
  State<OpsUsersScreen> createState() => _OpsUsersScreenState();
}

class _OpsUsersScreenState extends State<OpsUsersScreen> {
  final OperationsService _opsService = OperationsService();
  List<dynamic> _users = [];
  bool _loading = true;
  String? _roleFilter;

  @override
  void initState() {
    super.initState();
    _loadUsers();
  }

  Future<void> _loadUsers() async {
    setState(() => _loading = true);
    try {
      final result = await _opsService.getUsers(role: _roleFilter);
      setState(() {
        _users = result['data'] ?? [];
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
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            children: [
              const Text('Filter by Role:'),
              const SizedBox(width: 16),
              DropdownButton<String>(
                value: _roleFilter,
                hint: const Text('All Roles'),
                items: [
                  const DropdownMenuItem(value: null, child: Text('All')),
                  ...['customer', 'driver', 'customs_agent', 'employee', 'admin', 'warehouse_manager']
                      .map((r) => DropdownMenuItem(value: r, child: Text(r.replaceAll('_', ' ').toUpperCase()))),
                ],
                onChanged: (val) {
                  setState(() => _roleFilter = val);
                  _loadUsers();
                },
              ),
            ],
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _users.isEmpty
                  ? const Center(child: Text('No users found'))
                  : ListView.builder(
                      padding: const EdgeInsets.symmetric(horizontal: 16),
                      itemCount: _users.length,
                      itemBuilder: (context, index) {
                        final user = _users[index];
                        return Card(
                          child: ListTile(
                            leading: const CircleAvatar(child: Icon(Icons.person)),
                            title: Text(user['name'] ?? ''),
                            subtitle: Text('${user['phone']} • ${user['role_name']}'),
                            trailing: PopupMenuButton(
                              itemBuilder: (context) => [
                                const PopupMenuItem(value: 'active', child: Text('Activate')),
                                const PopupMenuItem(value: 'suspended', child: Text('Suspend')),
                                const PopupMenuItem(value: 'delete', child: Text('Delete')),
                              ],
                              onSelected: (val) async {
                                if (val == 'delete') return;
                                try {
                                  await _opsService.updateUserStatus(user['id'], val as String);
                                  _loadUsers();
                                } catch (e) {
                                  if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Error: $e')));
                                }
                              },
                            ),
                          ),
                        );
                      },
                    ),
        ),
      ],
    );
  }
}
