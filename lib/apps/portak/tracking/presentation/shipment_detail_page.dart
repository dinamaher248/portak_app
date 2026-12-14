import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import 'package:intl/intl.dart' as intl;

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/formatters.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/widgets.dart';
import '../../wallet/domain/wallet.dart';
import '../../home/presentation/portak_home_view.dart' show shipmentProgress;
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
    this.embedded = false,
  });

  /// True when the page is shown inside the shell's tab area.
  final bool embedded;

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
      child: _DetailView(showBack: !embedded),
    );
  }
}

class _DetailView extends StatelessWidget {
  const _DetailView({required this.showBack});

  final bool showBack;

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
            padding: const EdgeInsets.fromLTRB(0, 0, 0, 16),
            children: [
              _ShipmentHeader(
                shipment: shipment,
                showBack: showBack,
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 0),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _MapPreview(shipment: shipment),
                    const SizedBox(height: 12),
                    Text(
                      l10n.trackTimeline,
                      style: AppTextStyles.sectionTitle,
                    ),
                    const SizedBox(height: 8),
                    _Timeline(shipment: shipment),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (shipment.quote != null) ...[
                      const SizedBox(height: AppSpacing.section),
                      _QuoteCard(shipment: shipment),
                    ],
                    const SizedBox(height: AppSpacing.betweenCards),
                    _PaymentArea(shipment: shipment, state: state),
                  ],
                ),
              ),
            ],
          );
        }
        return Scaffold(
          key: const Key('shipment_detail'),
          body: SafeArea(
            bottom: false,
            child: Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 640),
                child: body,
              ),
            ),
          ),
        );
      },
    );
  }
}


/// The one navy block at the top of the tracking screen: the screen title and
/// the shipment reference at the start edge, GPS state at the far end. The
/// design keeps all of it inside the bar, with no route line under it.
class _ShipmentHeader extends StatelessWidget {
  const _ShipmentHeader({required this.shipment, required this.showBack});

  final TrackedShipment shipment;
  final bool showBack;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Container(
      width: double.infinity,
      color: AppColors.navy,
      padding: const EdgeInsetsDirectional.fromSTEB(16, 10, 8, 12),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  l10n.trackDetailTitle,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 10.5,
                    fontWeight: FontWeight.w600,
                    height: 1.4,
                    color: Color(0xB3FFFFFF),
                  ),
                ),
                const SizedBox(height: 2),
                Directionality(
                  textDirection: TextDirection.ltr,
                  child: Text(
                    shipment.reference,
                    key: const Key('detail_reference'),
                    style: const TextStyle(
                      fontFamily: AppFonts.mono,
                      fontSize: 15,
                      fontWeight: FontWeight.w700,
                      height: 1.4,
                      color: AppColors.surface,
                    ),
                  ),
                ),
              ],
            ),
          ),
          if (shipment.gpsActive) const _GpsChip(),
          // The design reaches this screen from a tab and shows no back
          // control; the app pushes it, so keep one at the far end.
          if (showBack) const BackButton(color: AppColors.surface),
        ],
      ),
    );
  }
}

class _GpsChip extends StatelessWidget {
  const _GpsChip();

  @override
  Widget build(BuildContext context) {
    // The design draws this as a dot and a label directly on the navy bar, not
    // as a tinted pill.
    return Padding(
      padding: const EdgeInsetsDirectional.only(end: 8),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 6,
            height: 6,
            decoration: const BoxDecoration(
              color: Color(0xFF22C55E),
              shape: BoxShape.circle,
            ),
          ),
          const SizedBox(width: 5),
          Text(
            context.l10n.trackGpsActive,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 11,
              fontWeight: FontWeight.w600,
              height: 1.4,
              color: Color(0xFFE2E8F0),
            ),
          ),
        ],
      ),
    );
  }
}

String _compactDateTime(DateTime value, String languageCode) {
  final date = intl.DateFormat('d MMMM', languageCode)
    ..useNativeDigits = false;
  final time = intl.DateFormat('HH:mm', 'en');
  return '${date.format(value)} · ${time.format(value)}';
}

class _MapLabel extends StatelessWidget {
  const _MapLabel({super.key, required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadius.pill),
        border: Border.all(color: AppColors.border),
      ),
      child: Text(
        text,
        style: const TextStyle(
          fontFamily: AppFonts.primary,
          fontSize: 9,
          fontWeight: FontWeight.w700,
          height: 1.4,
          color: AppColors.navy,
        ),
      ),
    );
  }
}

/// PLACEHOLDER: this is a drawing, not a map. The project has no map widget
/// and no coordinates on the tracking model, so the panel shows a stylised
/// grid, a dashed route and markers derived from the shipment's status. It
/// must not be read as live tracking; replace it when a map is added.
class _MapPreview extends StatelessWidget {
  const _MapPreview({required this.shipment});

  final TrackedShipment shipment;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final language = Localizations.localeOf(context).languageCode;
    final fraction = shipmentProgress(shipment.status) / 100;
    final eta = shipment.eta;
    return ClipRRect(
      borderRadius: BorderRadius.circular(AppRadius.card),
      child: Container(
        height: 210,
        color: const Color(0xFFE8F1F6),
        child: Stack(
          children: [
            // The drawing is not mirrored per locale: a map keeps its shape
            // whatever the language, and the reference does the same.
            Positioned.fill(
              child: CustomPaint(painter: _GridPainter()),
            ),
            Positioned.fill(
              child: CustomPaint(
                painter: _RouteCurvePainter(fraction: fraction),
              ),
            ),
            Positioned(
              left: 8,
              bottom: 44,
              child: _MapLabel(
                text: shipment.originLabel(language),
                key: const Key('map_origin'),
              ),
            ),
            Positioned(
              right: 8,
              top: 34,
              child: _MapLabel(
                text: shipment.destinationLabel(language),
                key: const Key('map_destination'),
              ),
            ),
            Positioned(
              left: 12,
              top: 10,
              child: Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                decoration: BoxDecoration(
                  color: const Color(0xCCFFFFFF),
                  borderRadius: BorderRadius.circular(4),
                ),
                child: Text(
                  l10n.trackMapPreview,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 8,
                    fontWeight: FontWeight.w600,
                    height: 1.4,
                    color: AppColors.textSecondary,
                  ),
                ),
              ),
            ),
            Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              child: Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                color: AppColors.surface,
                child: Row(
                  children: [
                    Flexible(
                      child: Text(
                        l10n.trackExpectedDelivery,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          height: 1.4,
                          color: AppColors.navy,
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    if (eta != null)
                      Text(
                        _compactDateTime(eta, Localizations.localeOf(context).languageCode),
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          height: 1.4,
                          color: AppColors.tealText,
                        ),
                      )
                    else
                      Text(
                        l10n.statusLabel(shipment.status),
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          height: 1.4,
                          color: AppColors.textSecondary,
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _GridPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = const Color(0xFFD8E6EE)
      ..strokeWidth = 1;
    const step = 26.0;
    for (var x = 0.0; x < size.width; x += step) {
      canvas.drawLine(Offset(x, 0), Offset(x, size.height), paint);
    }
    for (var y = 0.0; y < size.height; y += step) {
      canvas.drawLine(Offset(0, y), Offset(size.width, y), paint);
    }
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class _RouteCurvePainter extends CustomPainter {
  const _RouteCurvePainter({required this.fraction});

  final double fraction;

  @override
  void paint(Canvas canvas, Size size) {
    final start = Offset(size.width * 0.12, size.height * 0.62);
    final end = Offset(size.width * 0.88, size.height * 0.3);
    final path = Path()
      ..moveTo(start.dx, start.dy)
      ..quadraticBezierTo(
        size.width * 0.5,
        size.height * 0.08,
        end.dx,
        end.dy,
      );
    final paint = Paint()
      ..color = AppColors.teal
      ..strokeWidth = 2
      ..style = PaintingStyle.stroke;
    final metric = path.computeMetrics().first;
    var distance = 0.0;
    while (distance < metric.length) {
      final end2 = (distance + 6).clamp(0.0, metric.length);
      canvas.drawPath(metric.extractPath(distance, end2), paint);
      distance += 11;
    }
    final at = metric.getTangentForOffset(metric.length * fraction);
    if (at != null) {
      canvas.drawCircle(at.position, 7, Paint()..color = AppColors.teal);
      canvas.drawCircle(at.position, 3, Paint()..color = AppColors.surface);
    }
  }

  @override
  bool shouldRepaint(covariant _RouteCurvePainter old) =>
      old.fraction != fraction;
}

/// The shipment's own tracking events, newest last. The reference also shows
/// planned future steps; the model carries no expected dates for them, so
/// they are left out rather than filled in.
class _Timeline extends StatelessWidget {
  const _Timeline({required this.shipment});

  final TrackedShipment shipment;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final events = shipment.events;
    // Planned steps carry an expected date and no event of their own. Each is
    // skipped when the shipment does not carry it.
    final planned = <({String label, DateTime at})>[
      if (shipment.expectedWarehouseAt != null)
        (label: l10n.trackPlannedWarehouse, at: shipment.expectedWarehouseAt!),
      if (shipment.expectedDeliveryAt != null)
        (label: l10n.trackPlannedDelivery, at: shipment.expectedDeliveryAt!),
    ];
    final total = events.length + planned.length;
    return Column(
      children: [
        for (var i = 0; i < events.length; i++)
          _TimelineRow(
            key: Key('event_${events[i].status.name}'),
            label: l10n.statusLabel(events[i].status),
            at: events[i].at,
            number: i + 1,
            current: i == events.length - 1,
            first: i == 0,
            last: i == total - 1,
          ),
        for (var i = 0; i < planned.length; i++)
          _TimelineRow(
            key: Key('planned_$i'),
            label: planned[i].label,
            at: planned[i].at,
            number: events.length + i + 1,
            planned: true,
            first: false,
            last: events.length + i == total - 1,
          ),
      ],
    );
  }
}

class _TimelineRow extends StatelessWidget {
  const _TimelineRow({
    super.key,
    required this.label,
    required this.at,
    required this.number,
    required this.first,
    required this.last,
    this.current = false,
    this.planned = false,
  });

  final String label;
  final DateTime at;

  /// Position in the timeline, shown inside a planned step's dot.
  final int number;
  final bool first;
  final bool last;
  final bool current;

  /// A future step: grey, numbered, and dated as expected rather than done.
  final bool planned;

  @override
  Widget build(BuildContext context) {
    final language = Localizations.localeOf(context).languageCode;
    final dot = planned
        ? const Color(0xFFE2E8F0)
        : (current ? AppColors.teal : AppColors.success);
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            width: 24,
            child: Column(
              children: [
                Container(
                  width: 16,
                  height: 16,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: dot,
                    shape: BoxShape.circle,
                  ),
                  child: planned
                      ? Text(
                          '$number',
                          style: const TextStyle(
                            fontFamily: AppFonts.primary,
                            fontSize: 9,
                            fontWeight: FontWeight.w700,
                            height: 1.2,
                            color: Color(0xFF64748B),
                          ),
                        )
                      : LucideIcon(
                          current ? LucideIcons.truck : LucideIcons.check,
                          size: 9,
                          color: AppColors.surface,
                        ),
                ),
                if (!last)
                  Expanded(
                    child: Container(width: 2, color: const Color(0xFFD8E6EE)),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Padding(
              padding: EdgeInsets.only(bottom: last ? 0 : 18),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    label,
                    style: TextStyle(
                      fontFamily: AppFonts.primary,
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      height: 1.5,
                      color: current ? AppColors.navy : AppColors.textSecondary,
                    ),
                  ),
                  Directionality(
                    textDirection: TextDirection.ltr,
                    child: Text(
                      planned
                          ? context.l10n.trackExpectedOn(
                              AppFormatters.dayMonth(at, language),
                            )
                          : AppFormatters.dateTime(at, language),
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 9,
                        fontWeight: FontWeight.w500,
                        height: 1.5,
                        color: AppColors.textSecondary,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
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
