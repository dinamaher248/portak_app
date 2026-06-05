import 'package:flutter/material.dart';
import '../../services/customs_service.dart';
import '../../config/theme.dart';

class OpsCustomsAgentsScreen extends StatefulWidget {
  const OpsCustomsAgentsScreen({super.key});

  @override
  State<OpsCustomsAgentsScreen> createState() => _OpsCustomsAgentsScreenState();
}

class _OpsCustomsAgentsScreenState extends State<OpsCustomsAgentsScreen> {
  final CustomsService _customsService = CustomsService();
  List<dynamic> _agents = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadAgents();
  }

  Future<void> _loadAgents() async {
    setState(() => _loading = true);
    try {
      final agents = await _customsService.getAgentsList();
      setState(() {
        _agents = agents;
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
          : _agents.isEmpty
              ? const Center(child: Text('No customs agents found'))
              : ListView.builder(
                  padding: const EdgeInsets.all(16),
                  itemCount: _agents.length,
                  itemBuilder: (context, index) {
                    final agent = _agents[index];
                    return Card(
                      child: ListTile(
                        leading: const CircleAvatar(child: Icon(Icons.gavel)),
                        title: Text(agent['name'] ?? ''),
                        subtitle: Text('License: ${agent['license_number'] ?? 'N/A'} • Shipments: ${agent['active_shipments'] ?? 0}'),
                        trailing: IconButton(
                          icon: const Icon(Icons.info_outline),
                          onPressed: () {},
                        ),
                      ),
                    );
                  },
                ),
    );
  }
}
