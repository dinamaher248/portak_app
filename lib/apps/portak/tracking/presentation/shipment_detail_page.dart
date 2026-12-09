import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/widgets.dart';
import '../../wallet/domain/wallet.dart';
import '../domain/tracking.dart';
import 'shipment_detail_cubit.dart';
import 'tracking_labels.dart';

/// One shipment: stages, quote and paying from the wallet. Money moves only
/// after the customer presses the approve button of the confirmation dialog.
class ShipmentDetailPage extends StatelessWidget {
  const ShipmentDetailPage({
    super.key,
    required this.shipmentId,
    required this.tracking,
    required this.wallet,
  });

  final String shipmentId;
  final TrackingRepository tracking;
  final WalletRepository wallet;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return BlocProvider(
      create: (_) => ShipmentDetailCubit(
        tracking,
        wallet,
        shipmentId,
        describe: (s) => l10n.payDescription(s.reference),
      )..load(),
      child: const _DetailView(),
    );
  }
}

class _DetailView extends StatelessWidget {
  const _DetailView();

  Future<void> _askApproval(
    BuildContext context,
    ShipmentDetailState state,
  ) async {
    final cubit = context.read<ShipmentDetailCubit>();
    final approved = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (_) => _ApprovalDialog(
        amount: state.shipment!.quote!.total,
        balance: state.balance!,
        description: context.l10n.payDescription(state.shipment!.reference),
      ),
    );
    if (approved == true) {
      await cubit.approvePayment();
    } else {
      cubit.cancelPayment();
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return BlocConsumer<ShipmentDetailCubit, ShipmentDetailState>(
      listenWhen: (a, b) =>
          a.payment != b.payment && b.payment == PaymentStep.awaitingApproval,
      listener: _askApproval,
      builder: (context, state) {
        final shipment = state.shipment;
        Widget body;
        if (state.failed && shipment == null) {
          body = Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(l10n.trackLoadFailed),
              TextButton(
                key: const Key('detail_retry'),
                onPressed: context.read<ShipmentDetailCubit>().load,
                child: Text(l10n.trackRetry),
              ),
            ],
          );
        } else if (shipment == null) {
          body = const CircularProgressIndicator();
        } else {
          body = ListView(
            padding: const EdgeInsets.all(AppSpacing.screen),
            children: [
              Text(
                l10n.trackRoute(shipment.origin, shipment.destination),
                style: AppTextStyles.heading3,
              ),
              const SizedBox(height: AppSpacing.sm),
              Text(
                l10n.statusLabel(shipment.status),
                key: const Key('detail_status'),
                style: AppTextStyles.bodySecondary,
              ),
              const SizedBox(height: AppSpacing.section),
              Text(l10n.trackTimeline, style: AppTextStyles.sectionTitle),
              const SizedBox(height: AppSpacing.sm),
              for (final e in shipment.events)
                ListTile(
                  key: Key('event_${e.status.name}'),
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.check_circle_outline),
                  title: Text(l10n.statusLabel(e.status)),
                  subtitle: Directionality(
                    textDirection: TextDirection.ltr,
                    child: Text(
                      '${e.at.year}-${e.at.month.toString().padLeft(2, '0')}-'
                      '${e.at.day.toString().padLeft(2, '0')}',
                      textAlign: TextAlign.start,
                    ),
                  ),
                ),
              if (shipment.quote != null) ...[
                const SizedBox(height: AppSpacing.section),
                _QuoteCard(shipment: shipment),
              ],
              const SizedBox(height: AppSpacing.betweenCards),
              _PaymentArea(shipment: shipment, state: state),
            ],
          );
        }
        return Scaffold(
          key: const Key('shipment_detail'),
          appBar: AppBar(title: Text(l10n.trackTitle)),
          body: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 640),
              child: body,
            ),
          ),
        );
      },
    );
  }
}

class _MoneyText extends StatelessWidget {
  const _MoneyText(this.money, {super.key, this.style});

  final Money money;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => Directionality(
        textDirection: TextDirection.ltr,
        child: Text(money.display, style: style),
      );
}

class _QuoteCard extends StatelessWidget {
  const _QuoteCard({required this.shipment});

  final TrackedShipment shipment;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final quote = shipment.quote!;
    final cubit = context.read<ShipmentDetailCubit>();
    Widget section(String title, QuoteLineKind kind) {
      final lines = quote.lines.where((l) => l.kind == kind).toList();
      if (lines.isEmpty) return const SizedBox.shrink();
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const SizedBox(height: AppSpacing.sm),
          Text(title, style: AppTextStyles.bodySecondary),
          for (final line in lines)
            Row(
              children: [
                Expanded(child: Text(l10n.quoteLineLabel(line.labelId))),
                _MoneyText(line.amount),
              ],
            ),
        ],
      );
    }

    String? decisionText;
    switch (quote.decision) {
      case QuoteDecision.accepted:
        decisionText = l10n.quoteAccepted;
      case QuoteDecision.declined:
        decisionText = l10n.quoteDeclined;
      case QuoteDecision.pending:
        break;
    }
    return Card(
      key: const Key('quote_card'),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.screen),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(l10n.quoteTitle, style: AppTextStyles.sectionTitle),
            section(l10n.quoteServices, QuoteLineKind.service),
            section(l10n.quoteFees, QuoteLineKind.fee),
            const Divider(),
            Row(
              children: [
                Expanded(
                  child: Text(l10n.quoteTotal, style: AppTextStyles.bodyMedium),
                ),
                _MoneyText(
                  quote.total,
                  key: const Key('quote_total'),
                  style: AppTextStyles.bodyMedium,
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.betweenCards),
            if (decisionText != null)
              Text(decisionText, key: const Key('quote_decision'))
            else ...[
              Text(l10n.quoteNote, style: AppTextStyles.bodySmall),
              const SizedBox(height: AppSpacing.sm),
              PrimaryButton(
                key: const Key('quote_accept'),
                label: l10n.quoteAccept,
                onPressed: () => cubit.decideQuote(accept: true),
              ),
              ConstrainedBox(
                constraints:
                    const BoxConstraints(minHeight: AppSizes.minTouch),
                child: TextButton(
                  key: const Key('quote_decline'),
                  onPressed: () => cubit.decideQuote(accept: false),
                  child: Text(l10n.quoteDecline),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _PaymentArea extends StatelessWidget {
  const _PaymentArea({required this.shipment, required this.state});

  final TrackedShipment shipment;
  final ShipmentDetailState state;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<ShipmentDetailCubit>();
    String? message;
    switch (state.payment) {
      case PaymentStep.insufficientBalance:
        message = l10n.payErrInsufficient;
      case PaymentStep.failed:
        message = l10n.payErrFailed;
      default:
        break;
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (message != null)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.betweenCards),
            child: Semantics(
              liveRegion: true,
              child: Text(
                message,
                key: const Key('pay_error'),
                style: AppTextStyles.bodyMedium
                    .copyWith(color: AppColors.error),
              ),
            ),
          ),
        if (shipment.paid)
          Text(
            l10n.payPaid,
            key: const Key('pay_paid'),
            textAlign: TextAlign.center,
          )
        else if (shipment.canPay)
          PrimaryButton(
            key: const Key('pay_from_wallet'),
            label: l10n.payFromWallet,
            loading: state.payment == PaymentStep.paying,
            onPressed: cubit.requestPayment,
          ),
      ],
    );
  }
}

class _ApprovalDialog extends StatelessWidget {
  const _ApprovalDialog({
    required this.amount,
    required this.balance,
    required this.description,
  });

  final Money amount;
  final Money balance;
  final String description;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return AlertDialog(
      key: const Key('pay_dialog'),
      title: Text(l10n.payApprovalTitle),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            l10n.payApprovalBody(amount.display, description),
            key: const Key('pay_dialog_body'),
          ),
          const SizedBox(height: AppSpacing.sm),
          Text(l10n.payBalanceBefore(balance.display)),
          Text(
            l10n.payBalanceAfter((balance - amount).display),
            key: const Key('pay_balance_after'),
          ),
        ],
      ),
      actions: [
        ConstrainedBox(
          constraints: const BoxConstraints(minHeight: AppSizes.minTouch),
          child: TextButton(
            key: const Key('pay_cancel'),
            onPressed: () => Navigator.of(context).pop(false),
            child: Text(l10n.payCancel),
          ),
        ),
        ConstrainedBox(
          constraints: const BoxConstraints(minHeight: AppSizes.minTouch),
          child: ElevatedButton(
            key: const Key('pay_approve'),
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(l10n.payApprove),
          ),
        ),
      ],
    );
  }
}
