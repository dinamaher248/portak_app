import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/formatters.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../shipment_request/domain/shipment_repository.dart';
import '../domain/wallet.dart';

/// The bank transfer screen of the customer wallet, drawn to the reference:
/// the amount and the account to transfer to on one card, the receipt upload
/// under it, and the duplicate-payment notice last.
///
/// Presentation only: nothing is sent anywhere and the receipt is the mock
/// picker's file name. The amount and its quote reference come from the
/// quote once the payment API exists; until then the page shows the design's
/// own sample figure.
class BankTransferPage extends StatefulWidget {
  const BankTransferPage({
    super.key,
    required this.picker,
    this.amount = sampleAmount,
    this.reference = sampleReference,
  });

  /// The currencies the transfer accepts, the dollar first: it is the default
  /// until the pricing decides otherwise.
  static const List<String> currencies = <String>['USD', 'SDG'];
  static const String defaultCurrency = 'USD';

  /// The design's own figure, kept as the sample until a quote supplies it.
  static const Money sampleAmount = Money(284500);
  static const String sampleReference = 'QT-2027-0184';

  /// The account the customer transfers to, as the design draws it.
  static const String bankName = 'بنك الخرطوم';
  static const String accountName = 'Portak Logistics';
  static const String accountNumber = '20184570012';

  final DocumentPicker picker;
  final Money amount;
  final String reference;

  @override
  State<BankTransferPage> createState() => _BankTransferPageState();
}

class _BankTransferPageState extends State<BankTransferPage> {
  String? _receipt;
  String _currency = BankTransferPage.defaultCurrency;

  Future<void> _pickReceipt() async {
    final name = await widget.picker.pick();
    if (name == null || !mounted) return;
    setState(() => _receipt = name);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Scaffold(
      key: const Key('bank_transfer_page'),
      backgroundColor: AppColors.pageBackground,
      body: Column(
        children: [
          _Header(
            eyebrow: l10n.bankTransferEyebrow,
            title: l10n.bankTransferTitle,
          ),
          Expanded(
            child: Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 640),
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
                  children: [
                    _AmountCard(
                      amount: widget.amount,
                      reference: widget.reference,
                      currency: _currency,
                      onCurrencyChanged: (code) =>
                          setState(() => _currency = code),
                    ),
                    const SizedBox(height: 12),
                    _UploadCard(receipt: _receipt, onTap: _pickReceipt),
                    const SizedBox(height: 12),
                    const _NoticeCard(),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// The design's header: the step eyebrow over the title, on the page's white
/// surface, closed by a hairline.
class _Header extends StatelessWidget {
  const _Header({required this.eyebrow, required this.title});

  final String eyebrow;
  final String title;

  @override
  Widget build(BuildContext context) {
    final canPop = Navigator.of(context).canPop();
    return Container(
      decoration: const BoxDecoration(
        color: AppColors.surface,
        border: Border(bottom: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: EdgeInsets.fromLTRB(
            canPop ? 0 : 16,
            10,
            16,
            12,
          ),
          child: Row(
            children: [
              if (canPop) const BackButton(color: AppColors.navy),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      eyebrow,
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 10,
                        fontWeight: FontWeight.w500,
                        height: 1.4,
                        color: AppColors.textSecondary,
                      ),
                    ),
                    Text(
                      title,
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 18,
                        fontWeight: FontWeight.w800,
                        height: 1.4,
                        color: AppColors.navy,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _AmountCard extends StatelessWidget {
  const _AmountCard({
    required this.amount,
    required this.reference,
    required this.currency,
    required this.onCurrencyChanged,
  });

  final Money amount;
  final String reference;
  final String currency;
  final ValueChanged<String> onCurrencyChanged;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final isPound = currency == 'SDG';
    final currencyLabel = isPound ? l10n.currencySdg : l10n.currencyUsd;
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: AppColors.headerGradient,
        borderRadius: BorderRadius.circular(24),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(
                l10n.bankTransferAmount,
                style: const TextStyle(
                  fontFamily: AppFonts.primary,
                  fontSize: 10,
                  fontWeight: FontWeight.w500,
                  height: 1.4,
                  color: Color(0x73FFFFFF),
                ),
              ),
              const Spacer(),
              _CurrencyToggle(
                currency: currency,
                onChanged: onCurrencyChanged,
              ),
            ],
          ),
          Text(
            AppFormatters.money(
              amount.minor / 100,
              decimals: isPound ? 0 : 2,
            ),
            key: const Key('bank_transfer_amount'),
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
            '$currencyLabel · $reference',
            key: const Key('bank_transfer_reference'),
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 10,
              fontWeight: FontWeight.w400,
              height: 1.4,
              color: Color(0x73FFFFFF),
            ),
          ),
          const SizedBox(height: 16),
          Container(height: 1, color: const Color(0x1AFFFFFF)),
          const SizedBox(height: 12),
          _AccountRow(label: l10n.bankTransferBank, value: BankTransferPage.bankName),
          _AccountRow(
            label: l10n.bankTransferAccountName,
            value: BankTransferPage.accountName,
          ),
          _AccountRow(
            label: l10n.bankTransferAccountNumber,
            value: BankTransferPage.accountNumber,
            monospace: true,
          ),
        ],
      ),
    );
  }
}

/// The currency the customer transfers in: the dollar or the pound. The
/// amount is one figure; each currency writes it its own way, with no rate
/// applied, because the pricing model is not part of this pass.
class _CurrencyToggle extends StatelessWidget {
  const _CurrencyToggle({required this.currency, required this.onChanged});

  final String currency;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    Widget option(String code, String label, Key key) {
      final selected = code == currency;
      return GestureDetector(
        key: key,
        behavior: HitTestBehavior.opaque,
        onTap: () => onChanged(code),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
          decoration: BoxDecoration(
            color: selected ? AppColors.surface : Colors.transparent,
            borderRadius: BorderRadius.circular(999),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 11,
              fontWeight: FontWeight.w700,
              height: 1.2,
              color: selected ? AppColors.navy : const Color(0xB3FFFFFF),
            ),
          ),
        ),
      );
    }

    return Container(
      padding: const EdgeInsets.all(3),
      decoration: BoxDecoration(
        color: const Color(0x1AFFFFFF),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          option(
            'USD',
            l10n.currencyUsd,
            const Key('bank_transfer_currency_usd'),
          ),
          option(
            'SDG',
            l10n.currencySdg,
            const Key('bank_transfer_currency_sdg'),
          ),
        ],
      ),
    );
  }
}

class _AccountRow extends StatelessWidget {
  const _AccountRow({
    required this.label,
    required this.value,
    this.monospace = false,
  });

  final String label;
  final String value;
  final bool monospace;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          Text(
            label,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 10,
              fontWeight: FontWeight.w400,
              height: 1.4,
              color: Color(0x73FFFFFF),
            ),
          ),
          const Spacer(),
          Text(
            value,
            textDirection: monospace ? TextDirection.ltr : null,
            style: TextStyle(
              fontFamily: monospace ? AppFonts.mono : AppFonts.primary,
              fontSize: 10,
              fontWeight: FontWeight.w700,
              height: 1.4,
              color: AppColors.surface,
            ),
          ),
        ],
      ),
    );
  }
}

class _UploadCard extends StatelessWidget {
  const _UploadCard({required this.receipt, required this.onTap});

  final String? receipt;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final attached = receipt;
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.card),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        key: const Key('bank_transfer_upload'),
        onTap: onTap,
        child: CustomPaint(
          painter: const _DashedBorderPainter(),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 24),
            child: Column(
              children: [
                LucideIcon(
                  attached == null ? LucideIcons.upload : LucideIcons.fileCheck,
                  size: 24,
                  color: AppColors.teal,
                ),
                const SizedBox(height: 8),
                Text(
                  l10n.bankTransferUpload,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                    height: 1.4,
                    color: AppColors.navy,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  attached ?? l10n.bankTransferUploadHint,
                  key: const Key('bank_transfer_receipt'),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 10,
                    fontWeight: FontWeight.w400,
                    height: 1.4,
                    color: AppColors.textSecondary,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// The design's 2px dashed edge around the upload card.
class _DashedBorderPainter extends CustomPainter {
  const _DashedBorderPainter();

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = AppColors.border
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2;
    final rrect = RRect.fromRectAndRadius(
      Offset.zero & size,
      const Radius.circular(AppRadius.card),
    );
    final path = Path()..addRRect(rrect);
    const dash = 6.0;
    const gap = 5.0;
    for (final metric in path.computeMetrics()) {
      var distance = 0.0;
      while (distance < metric.length) {
        canvas.drawPath(
          metric.extractPath(distance, distance + dash),
          paint,
        );
        distance += dash + gap;
      }
    }
  }

  @override
  bool shouldRepaint(_DashedBorderPainter oldDelegate) => false;
}

class _NoticeCard extends StatelessWidget {
  const _NoticeCard();

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Container(
      key: const Key('bank_transfer_notice'),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Padding(
            padding: EdgeInsets.only(top: 2),
            child: LucideIcon(
              LucideIcons.circleCheckBig,
              size: 16,
              color: AppColors.success,
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  l10n.bankTransferNoticeTitle,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                    height: 1.4,
                    color: AppColors.navy,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  l10n.bankTransferNoticeBody,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 9,
                    fontWeight: FontWeight.w400,
                    height: 1.6,
                    color: AppColors.textSecondary,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
