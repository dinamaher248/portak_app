import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../providers/auth_provider.dart';
import '../../services/customs_service.dart';
import '../../models/customs_model.dart';
import '../../config/theme.dart';

class CustomsProfileScreen extends StatefulWidget {
  const CustomsProfileScreen({super.key});

  @override
  State<CustomsProfileScreen> createState() => _CustomsProfileScreenState();
}

class _CustomsProfileScreenState extends State<CustomsProfileScreen> {
  CustomsOfficer? _officer;
  Map<String, dynamic>? _stats;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final svc = CustomsService();
      final results = await Future.wait([svc.getAgentProfile(), svc.getStats()]);
      setState(() {
        _officer = results[0] as CustomsOfficer;
        _stats = results[1] as Map<String, dynamic>;
        _loading = false;
      });
    } catch (_) {
      setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = context.watch<AuthProvider>().user;
    return Scaffold(
      backgroundColor: Colors.grey[50],
      appBar: AppBar(
        title: const Text('My Profile'),
        backgroundColor: AppTheme.primaryColor,
        foregroundColor: Colors.white,
        actions: [
          IconButton(
            icon: const Icon(Icons.logout_outlined),
            onPressed: () async {
              await context.read<AuthProvider>().logout();
              if (context.mounted) Navigator.pushNamedAndRemoveUntil(context, '/splash', (_) => false);
            },
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: Column(
                children: [
                  _ProfileHeader(user: user, officer: _officer),
                  const SizedBox(height: 20),
                  if (_stats != null) _StatsRow(stats: _stats!),
                  const SizedBox(height: 20),
                  if (_officer != null) _DetailsCard(officer: _officer!),
                ],
              ),
            ),
    );
  }
}

class _ProfileHeader extends StatelessWidget {
  final dynamic user;
  final CustomsOfficer? officer;
  const _ProfileHeader({this.user, this.officer});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(24),
      decoration: BoxDecoration(
        color: AppTheme.primaryColor,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        children: [
          CircleAvatar(
            radius: 40,
            backgroundColor: Colors.white,
            child: Text(
              user?.initials ?? 'CA',
              style: const TextStyle(color: AppTheme.primaryColor, fontWeight: FontWeight.bold, fontSize: 22),
            ),
          ),
          const SizedBox(height: 12),
          Text(user?.name ?? '', style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.bold)),
          Text(user?.phone ?? '', style: const TextStyle(color: Colors.white70)),
          if (officer != null) ...[
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
              decoration: BoxDecoration(
                color: Colors.white.withOpacity(0.2),
                borderRadius: BorderRadius.circular(20),
              ),
              child: Text(officer!.officerId, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600)),
            ),
          ],
        ],
      ),
    );
  }
}

class _StatsRow extends StatelessWidget {
  final Map<String, dynamic> stats;
  const _StatsRow({required this.stats});

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        _StatCard(label: 'Pending', value: '${stats['pending'] ?? 0}', color: Colors.orange),
        const SizedBox(width: 12),
        _StatCard(label: 'Cleared', value: '${stats['cleared'] ?? 0}', color: Colors.green),
        const SizedBox(width: 12),
        _StatCard(label: 'On Hold', value: '${stats['onHold'] ?? 0}', color: Colors.red),
      ],
    );
  }
}

class _StatCard extends StatelessWidget {
  final String label, value;
  final Color color;
  const _StatCard({required this.label, required this.value, required this.color});

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 16),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(12),
          boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.05), blurRadius: 8)],
        ),
        child: Column(
          children: [
            Text(value, style: TextStyle(color: color, fontWeight: FontWeight.bold, fontSize: 22)),
            Text(label, style: TextStyle(color: Colors.grey[600], fontSize: 12)),
          ],
        ),
      ),
    );
  }
}

class _DetailsCard extends StatelessWidget {
  final CustomsOfficer officer;
  const _DetailsCard({required this.officer});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.05), blurRadius: 8)],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Agent Details', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
          const SizedBox(height: 12),
          _Row('Officer ID', officer.officerId),
          _Row('Department', officer.department),
        ],
      ),
    );
  }

  Widget _Row(String label, String value) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 6),
        child: Row(
          children: [
            SizedBox(width: 120, child: Text(label, style: TextStyle(color: Colors.grey[600]))),
            Text(value, style: const TextStyle(fontWeight: FontWeight.w500)),
          ],
        ),
      );
}
