import 'package:flutter/material.dart';

import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../domain/wallet.dart';

/// Balance and transactions. Read only: money leaves the wallet only through
/// an approved payment (see the shipment detail screen).
class WalletPage extends StatefulWidget {
  const WalletPage({super.key, required this.wallet});

  final WalletRepository wallet;

  @override
  State<WalletPage> createState() => _WalletPageState();
}

class _WalletPageState extends State<WalletPage> {
  Money? _balance;
  List<WalletTransaction>? _transactions;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final balance = await widget.wallet.balance();
      final transactions = await widget.wallet.transactions();
      if (!mounted) return;
      setState(() {
        _balance = balance;
        _transactions = transactions;
      });
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final balance = _balance;
    final transactions = _transactions;
    Widget body;
    if (_failed) {
      body = Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(l10n.trackLoadFailed),
          TextButton(
            key: const Key('wallet_retry'),
            onPressed: _load,
            child: Text(l10n.trackRetry),
          ),
        ],
      );
    } else if (balance == null || transactions == null) {
      body = const CircularProgressIndicator();
    } else {
      body = ListView(
        padding: const EdgeInsets.all(AppSpacing.section),
        children: [
          Text(l10n.walletBalance, style: AppTextStyles.bodySecondary),
          Directionality(
            textDirection: TextDirection.ltr,
            child: Text(
              balance.display,
              key: const Key('wallet_balance'),
              textAlign: TextAlign.start,
              style: AppTextStyles.heading2,
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          Text(l10n.walletSampleNote, style: AppTextStyles.bodySmall),
          const SizedBox(height: AppSpacing.section),
          Text(l10n.walletTransactions, style: AppTextStyles.sectionTitle),
          const SizedBox(height: AppSpacing.sm),
          if (transactions.isEmpty)
            Text(l10n.walletNoTransactions, key: const Key('wallet_empty')),
          for (final t in transactions)
            ListTile(
              key: Key('wallet_txn_${t.id}'),
              contentPadding: EdgeInsets.zero,
              title: Text(t.description),
              trailing: Directionality(
                textDirection: TextDirection.ltr,
                child: Text(t.amount.display),
              ),
            ),
        ],
      );
    }
    return Scaffold(
      key: const Key('wallet_page'),
      appBar: AppBar(title: Text(l10n.walletTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: body,
        ),
      ),
    );
  }
}
