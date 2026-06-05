import 'package:flutter/material.dart';
import '../../services/operations_service.dart';
import '../../config/theme.dart';

class OpsWalletScreen extends StatefulWidget {
  const OpsWalletScreen({super.key});

  @override
  State<OpsWalletScreen> createState() => _OpsWalletScreenState();
}

class _OpsWalletScreenState extends State<OpsWalletScreen> {
  final OperationsService _opsService = OperationsService();
  List<dynamic> _wallets = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadWallets();
  }

  Future<void> _loadWallets() async {
    setState(() => _loading = true);
    try {
      final result = await _opsService.getAllWallets();
      setState(() {
        _wallets = result['data'] ?? [];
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
          : _wallets.isEmpty
              ? const Center(child: Text('No wallets found'))
              : ListView.builder(
                  padding: const EdgeInsets.all(16),
                  itemCount: _wallets.length,
                  itemBuilder: (context, index) {
                    final wallet = _wallets[index];
                    return Card(
                      child: ListTile(
                        leading: const CircleAvatar(child: Icon(Icons.account_balance_wallet)),
                        title: Text(wallet['user_name'] ?? 'Unknown User'),
                        subtitle: Text(wallet['user_phone'] ?? ''),
                        trailing: Text(
                          'SDG ${(wallet['balance'] ?? 0).toStringAsFixed(2)}',
                          style: AppTextStyles.labelLarge.copyWith(color: AppColors.success),
                        ),
                        onTap: () {},
                      ),
                    );
                  },
                ),
    );
  }
}
