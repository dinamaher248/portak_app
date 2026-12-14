import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../shipment_request/data/mock_shipment_repository.dart';
import '../../shipment_request/domain/shipment_repository.dart';
import '../domain/wallet.dart';
import 'bank_transfer_page.dart';

/// Balance and transactions, laid out to the Portak Figma reference: balance
/// card with its three actions, the approval notice, two counters and the
/// transaction list. Read only: money leaves the wallet only through an
/// approved payment (see the shipment detail screen).
class WalletPage extends StatefulWidget {
  const WalletPage({
    super.key,
    required this.wallet,
    this.embedded = false,
    this.picker,
  });

  final WalletRepository wallet;

  /// True when the page is shown inside the shell's tab area.
  final bool embedded;

  /// Supplies the receipt file on the bank transfer screen; the mock picker
  /// stands in until the real one is connected.
  final DocumentPicker? picker;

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

  void _notBuiltYet() {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(context.l10n.walletComingSoon)),
    );
  }

  /// The design's bank transfer screen: the amount, the account, the receipt
  /// upload and the duplicate-payment notice.
  Future<void> _openTransfer() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => BankTransferPage(
          picker: widget.picker ?? MockDocumentPicker(),
        ),
      ),
    );
  }

  /// Money that left the wallet in the current month.
  String _spentThisMonth(AppLocalizations l10n) {
    final now = DateTime.now();
    final spent = (_transactions ?? const <WalletTransaction>[])
        .where((t) => t.amount.isNegative)
        .where((t) => t.at.year == now.year && t.at.month == now.month)
        .fold<Money>(Money(0), (sum, t) => sum + Money(-t.amount.minor));
    return spent.display;
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final balance = _balance;
    final transactions = _transactions;

    return Scaffold(
      key: const Key('wallet_page'),
      backgroundColor: AppColors.pageBackground,
      appBar: AppBar(
        title: Text(l10n.walletTitle),
        backgroundColor: AppColors.surface,
        surfaceTintColor: AppColors.surface,
      ),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: _body(l10n, balance, transactions),
        ),
      ),
    );
  }

  Widget _body(
    AppLocalizations l10n,
    Money? balance,
    List<WalletTransaction>? transactions,
  ) {
    if (_failed) {
      return Column(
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
    }
    if (balance == null || transactions == null) {
      return const Center(child: CircularProgressIndicator());
    }
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
      children: [
        _BalanceCard(
          balance: balance,
          onTransfer: _openTransfer,
          onInvoices: _notBuiltYet,
          onReceipts: _notBuiltYet,
        ),
        const SizedBox(height: 12),
        _Notice(text: l10n.walletApprovalNotice),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: _StatTile(
                label: l10n.walletSpentThisMonth,
                value: _spentThisMonth(l10n),
                valueColor: const Color(0xFFD4183D),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _StatTile(
                label: l10n.walletPendingInvoices,
                value: l10n.walletInvoiceCount('0'),
                valueColor: AppColors.warning,
              ),
            ),
          ],
        ),
        const SizedBox(height: 20),
        Row(
          children: [
            Flexible(
              child: Text(
                l10n.walletRecent,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppTextStyles.heading4,
              ),
            ),
            const SizedBox(width: 8),
            const Spacer(),
            TextButton(
              onPressed: _notBuiltYet,
              style: TextButton.styleFrom(
                minimumSize: const Size(0, AppSizes.minTouch),
                padding: const EdgeInsets.symmetric(horizontal: 4),
                tapTargetSize: MaterialTapTargetSize.shrinkWrap,
              ),
              child: Text(
                l10n.walletSeeAll,
                style: const TextStyle(
                  fontFamily: AppFonts.primary,
                  fontSize: 10,
                  fontWeight: FontWeight.w700,
                  color: AppColors.teal,
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 8),
        if (transactions.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 16),
            child: Text(l10n.walletNoTransactions, key: const Key('wallet_empty')),
          )
        else
          Container(
            decoration: BoxDecoration(
              color: AppColors.surface,
              borderRadius: BorderRadius.circular(AppRadius.card),
              border: Border.all(color: AppColors.border),
            ),
            child: Column(
              children: [
                for (var i = 0; i < transactions.length; i++) ...[
                  if (i > 0)
                    const Divider(height: 1, thickness: 1, color: AppColors.border),
                  _TransactionRow(transaction: transactions[i]),
                ],
              ],
            ),
          ),
        const SizedBox(height: 12),
        Text(l10n.walletSampleNote, style: AppTextStyles.bodySmall),
      ],
    );
  }
}

class _BalanceCard extends StatelessWidget {
  const _BalanceCard({
    required this.balance,
    required this.onTransfer,
    required this.onInvoices,
    required this.onReceipts,
  });

  final Money balance;
  final VoidCallback onTransfer;
  final VoidCallback onInvoices;
  final VoidCallback onReceipts;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: AppColors.headerGradient,
        borderRadius: BorderRadius.circular(24),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            l10n.walletBalance,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 10,
              fontWeight: FontWeight.w500,
              height: 1.4,
              color: Color(0x80FFFFFF),
            ),
          ),
          Text(
            balance.display.split(' ').first,
            key: const Key('wallet_balance'),
            textDirection: TextDirection.ltr,
            style: const TextStyle(
              fontFamily: AppFonts.mono,
              fontSize: 30,
              fontWeight: FontWeight.w800,
              height: 1.2,
              color: AppColors.surface,
            ),
          ),
          Text(
            balance.currency,
            key: const Key('wallet_currency'),
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 12,
              fontWeight: FontWeight.w400,
              height: 1.3,
              color: Color(0x66FFFFFF),
            ),
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(
                child: _BalanceAction(
                  key: const Key('wallet_transfer'),
                  icon: LucideIcons.banknote,
                  label: l10n.walletTransfer,
                  onTap: onTransfer,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: _BalanceAction(
                  key: const Key('wallet_invoices'),
                  icon: LucideIcons.receipt,
                  label: l10n.walletInvoices,
                  onTap: onInvoices,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: _BalanceAction(
                  key: const Key('wallet_receipts'),
                  icon: LucideIcons.fileCheck,
                  label: l10n.walletReceipts,
                  onTap: onReceipts,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _BalanceAction extends StatelessWidget {
  const _BalanceAction({
    super.key,
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final LucideIconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0x1AFFFFFF),
      borderRadius: BorderRadius.circular(AppRadius.card),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 10),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              LucideIcon(icon, size: 18, color: AppColors.surface),
              const SizedBox(height: 4),
              Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontFamily: AppFonts.primary,
                  fontSize: 9,
                  fontWeight: FontWeight.w600,
                  height: 1.4,
                  color: Color(0xB3FFFFFF),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.tealSurface,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: const Color(0x3319B8DB)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Padding(
            padding: EdgeInsets.only(top: 2),
            child: LucideIcon(
              LucideIcons.shieldCheck,
              size: 14,
              color: AppColors.tealText,
            ),
          ),
          const SizedBox(width: 6),
          Expanded(
            child: Text(
              text,
              style: const TextStyle(
                fontFamily: AppFonts.primary,
                fontSize: 9,
                fontWeight: FontWeight.w400,
                height: 1.6,
                color: AppColors.textSecondary,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _StatTile extends StatelessWidget {
  const _StatTile({
    required this.label,
    required this.value,
    required this.valueColor,
  });

  final String label;
  final String value;
  final Color valueColor;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 9,
              fontWeight: FontWeight.w500,
              height: 1.4,
              color: AppColors.textSecondary,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            value,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              // DM Mono has no Arabic glyphs, so a value with Arabic text in
              // it falls back to the primary font instead of showing boxes.
              fontFamily: RegExp(r'[\u0600-\u06FF]').hasMatch(value)
                  ? AppFonts.primary
                  : AppFonts.mono,
              fontSize: 14,
              fontWeight: FontWeight.w800,
              height: 1.3,
              color: valueColor,
            ),
          ),
        ],
      ),
    );
  }
}

class _TransactionRow extends StatelessWidget {
  const _TransactionRow({required this.transaction});

  final WalletTransaction transaction;

  @override
  Widget build(BuildContext context) {
    final isOut = transaction.amount.isNegative;
    final tint = isOut ? const Color(0xFFFEE2E2) : const Color(0xFFDCFCE7);
    final tone = isOut ? const Color(0xFFD4183D) : AppColors.successText;
    return Padding(
      key: Key('wallet_txn_${transaction.id}'),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      child: Row(
        children: [
          Container(
            width: 36,
            height: 36,
            decoration: BoxDecoration(
              color: tint,
              borderRadius: BorderRadius.circular(AppRadius.card),
            ),
            child: Icon(
              isOut ? Icons.receipt_long_outlined : Icons.south_west_rounded,
              size: 16,
              color: tone,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  transaction.description,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    height: 1.4,
                    color: AppColors.navy,
                  ),
                ),
                Text(
                  '${transaction.id.toUpperCase()} · ${transaction.at.day}/${transaction.at.month}',
                  textDirection: TextDirection.ltr,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 9,
                    fontWeight: FontWeight.w400,
                    height: 1.4,
                    color: AppColors.textSecondary,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          Text(
            transaction.amount.display,
            textDirection: TextDirection.ltr,
            style: TextStyle(
              fontFamily: AppFonts.mono,
              fontSize: 12,
              fontWeight: FontWeight.w800,
              height: 1.3,
              color: tone,
            ),
          ),
        ],
      ),
    );
  }
}
