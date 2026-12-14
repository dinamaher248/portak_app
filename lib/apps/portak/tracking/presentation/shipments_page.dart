import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/formatters.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../home/presentation/portak_home_view.dart' show shipmentProgress;
import '../../wallet/domain/wallet.dart';
import '../domain/tracking.dart';
import 'shipment_detail_page.dart';
import 'tracking_labels.dart';

/// The customer's shipments, laid out to match the Portak Figma reference:
/// a header with the create and filter buttons, a status chip row, and one
/// card per shipment.
class ShipmentsPage extends StatefulWidget {
  const ShipmentsPage({
    super.key,
    required this.tracking,
    required this.wallet,
    required this.onCreate,
    this.embedded = false,
  });

  /// True when the page is shown inside the shell's tab area rather than
  /// pushed on its own route.
  final bool embedded;

  final TrackingRepository tracking;
  final WalletRepository wallet;

  /// The header's create button opens the request form, as the reference does.
  final VoidCallback onCreate;

  @override
  State<ShipmentsPage> createState() => _ShipmentsPageState();
}

class _ShipmentsPageState extends State<ShipmentsPage> {
  List<TrackedShipment>? _items;
  bool _failed = false;

  /// Presentation-only selection: the chips narrow the list already loaded
  /// from the repository. No filtering request is sent anywhere.
  TrackingStatus? _filter;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final items = await widget.tracking.shipments();
      if (mounted) setState(() => _items = items);
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  Future<void> _open(TrackedShipment s) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => ShipmentDetailPage(
          shipmentId: s.id,
          tracking: widget.tracking,
          wallet: widget.wallet,
        ),
      ),
    );
    if (mounted) await _load();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final items = _items;
    final shown = items == null
        ? const <TrackedShipment>[]
        : _filter == null
            ? items
            : items.where((s) => s.status == _filter).toList();

    Widget body;
    if (_failed) {
      body = Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(l10n.trackLoadFailed),
            TextButton(
              key: const Key('track_retry'),
              onPressed: _load,
              child: Text(l10n.trackRetry),
            ),
          ],
        ),
      );
    } else if (items == null) {
      body = const Center(child: CircularProgressIndicator());
    } else if (shown.isEmpty) {
      body = Center(child: Text(l10n.trackEmpty, key: const Key('track_empty')));
    } else {
      body = ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          for (final s in shown) ...[
            _ShipmentCard(
              key: Key('track_item_${s.id}'),
              shipment: s,
              onTap: () => _open(s),
            ),
            const SizedBox(height: 12),
          ],
        ],
      );
    }

    return Scaffold(
      key: const Key('shipments_page'),
      backgroundColor: AppColors.pageBackground,
      body: SafeArea(
        bottom: false,
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 640),
            child: Column(
              children: [
                _Header(
                  showBack: !widget.embedded,
                  title: l10n.shipHomeTitle,
                  onCreate: widget.onCreate,
                  onFilter: () => ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(content: Text(l10n.featureComingSoon)),
                  ),
                ),
                _FilterRow(
                  selected: _filter,
                  onSelect: (value) => setState(() => _filter = value),
                ),
                const SizedBox(height: 8),
                Expanded(child: body),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({
    required this.showBack,
    required this.title,
    required this.onCreate,
    required this.onFilter,
  });

  final bool showBack;
  final String title;
  final VoidCallback onCreate;
  final VoidCallback onFilter;

  @override
  Widget build(BuildContext context) {
    return Container(
      color: AppColors.surface,
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      child: Row(
        children: [
          if (showBack) ...[
            const BackButton(color: AppColors.navy),
            const SizedBox(width: 4),
          ],
          Expanded(
            child: Text(
              title,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontFamily: AppFonts.primary,
                fontSize: 18,
                fontWeight: FontWeight.w800,
                height: 1.4,
                color: AppColors.navy,
              ),
            ),
          ),
          const SizedBox(width: 8),
          // The reference puts these two round buttons next to each other.
          // Creation opens the request form. The filter sheet is not designed
          // yet, so the button says so instead of looking alive and doing
          // nothing; the status chips below are the filter that works today.
          _RoundIcon(
            key: const Key('track_create'),
            icon: LucideIcons.plus,
            filled: true,
            onTap: onCreate,
          ),
          const SizedBox(width: 8),
          _RoundIcon(
            key: const Key('track_filter'),
            icon: LucideIcons.funnel,
            filled: false,
            onTap: onFilter,
          ),
        ],
      ),
    );
  }
}

class _RoundIcon extends StatelessWidget {
  const _RoundIcon({
    super.key,
    required this.icon,
    required this.filled,
    this.onTap,
  });

  final LucideIconData icon;
  final bool filled;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: filled ? AppColors.navy : const Color(0xFFF1F5F9),
      shape: const CircleBorder(),
      child: InkWell(
        customBorder: const CircleBorder(),
        onTap: onTap,
        child: SizedBox(
          width: 36,
          height: 36,
          child: LucideIcon(
            icon,
            size: 18,
            color: filled ? AppColors.surface : AppColors.navy,
          ),
        ),
      ),
    );
  }
}

class _FilterRow extends StatelessWidget {
  const _FilterRow({required this.selected, required this.onSelect});

  final TrackingStatus? selected;
  final ValueChanged<TrackingStatus?> onSelect;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final options = <(TrackingStatus?, String)>[
      (null, l10n.trackFilterAll),
      (TrackingStatus.inTransit, l10n.trackFilterInTransit),
      (TrackingStatus.inClearance, l10n.trackFilterClearance),
      (TrackingStatus.delivered, l10n.trackFilterDelivered),
      (TrackingStatus.submitted, l10n.trackFilterWaiting),
    ];
    return Container(
      color: AppColors.surface,
      padding: const EdgeInsets.only(bottom: 12),
      child: SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 16),
        child: Row(
          children: [
            for (final (status, label) in options) ...[
              _Chip(
                label: label,
                active: selected == status,
                onTap: () => onSelect(status),
              ),
              const SizedBox(width: 8),
            ],
          ],
        ),
      ),
    );
  }
}

class _Chip extends StatelessWidget {
  const _Chip({required this.label, required this.active, required this.onTap});

  final String label;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: active ? AppColors.navy : const Color(0xFFF1F5F9),
      borderRadius: BorderRadius.circular(AppRadius.pill),
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.pill),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
          child: Text(
            label,
            style: TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 11,
              fontWeight: active ? FontWeight.w700 : FontWeight.w500,
              height: 1.4,
              color: active ? AppColors.surface : AppColors.textSecondary,
            ),
          ),
        ),
      ),
    );
  }
}

class _ShipmentCard extends StatelessWidget {
  const _ShipmentCard({super.key, required this.shipment, required this.onTap});

  final TrackedShipment shipment;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final weight = shipment.weightTons;
    final cargo = shipment.cargoTypeId;
    final price = shipment.quote?.total;
    final progress = shipmentProgress(shipment.status) / 100;
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.card),
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.card),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Flexible(
                    child: Directionality(
                      textDirection: TextDirection.ltr,
                      child: Text(
                        shipment.reference,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontFamily: AppFonts.mono,
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          height: 1.4,
                          color: AppColors.tealText,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  _StatusChip(status: shipment.status),
                ],
              ),
              const SizedBox(height: 6),
              Text(
                shipment.customerName ??
                    l10n.trackRoute(
                      shipment.originLabel(
                        Localizations.localeOf(context).languageCode,
                      ),
                      shipment.destinationLabel(
                        Localizations.localeOf(context).languageCode,
                      ),
                    ),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontFamily: AppFonts.primary,
                  fontSize: 15,
                  fontWeight: FontWeight.w800,
                  height: 1.5,
                  color: AppColors.navy,
                ),
              ),
              const SizedBox(height: 2),
              Row(
                children: [
                  const LucideIcon(
                    LucideIcons.mapPin,
                    size: 12,
                    color: AppColors.textSecondary,
                  ),
                  const SizedBox(width: 4),
                  Expanded(
                    child: Row(
                      children: [
                        Flexible(
                          child: _RouteName(
                            shipment.originLabel(
                              Localizations.localeOf(context).languageCode,
                            ),
                            key: const Key('card_route_origin'),
                          ),
                        ),
                        // The arrow points from the origin to the destination
                        // in reading order, so it mirrors in Arabic. The design
                        // reference leaves it pointing the other way there.
                        const Padding(
                          padding: EdgeInsets.symmetric(horizontal: 3),
                          child: LucideIcon(
                            LucideIcons.arrowRight,
                            size: 10,
                            color: AppColors.textSecondary,
                            flipForRtl: true,
                          ),
                        ),
                        Flexible(
                          child: _RouteName(
                            shipment.destinationLabel(
                              Localizations.localeOf(context).languageCode,
                            ),
                            key: const Key('card_route_destination'),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              _SegmentBar(fraction: progress),
              const SizedBox(height: 10),
              // The cargo chip and weight wrap onto a second line when the card
              // is narrow; the price keeps its own space at the end.
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Expanded(
                    child: Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        if (cargo != null)
                          _CargoChip(label: _cargoLabel(l10n, cargo)),
                        if (weight != null)
                          Text(
                            l10n.trackWeightTons(
                                AppFormatters.number(weight)),
                            style: const TextStyle(
                              fontFamily: AppFonts.primary,
                              fontSize: 11,
                              fontWeight: FontWeight.w600,
                              height: 1.5,
                              color: AppColors.textSecondary,
                            ),
                          ),
                      ],
                    ),
                  ),
                  if (price != null) ...[
                    const SizedBox(width: 8),
                    _MoneyText(
                      price,
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 12,
                        fontWeight: FontWeight.w800,
                        height: 1.5,
                        color: AppColors.navy,
                      ),
                    ),
                  ],
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

String _cargoLabel(AppLocalizations l10n, String id) {
  switch (id) {
    case 'general':
      return l10n.trackCargoGeneral;
    case 'food':
      return l10n.trackCargoFood;
    case 'building':
      return l10n.trackCargoBuilding;
  }
  return l10n.trackCargoOther;
}

class _StatusChip extends StatelessWidget {
  const _StatusChip({required this.status});

  final TrackingStatus status;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final (bg, fg) = switch (status) {
      TrackingStatus.submitted => (
          AppColors.warningTint,
          AppColors.warningText,
        ),
      TrackingStatus.inClearance => (
          AppColors.tealTint,
          AppColors.tealText,
        ),
      TrackingStatus.inTransit => (
          const Color(0x146366F1),
          AppColors.inTransit,
        ),
      TrackingStatus.delivered => (
          AppColors.successTint,
          AppColors.successText,
        ),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(AppRadius.pill),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 5,
            height: 5,
            decoration: BoxDecoration(color: fg, shape: BoxShape.circle),
          ),
          const SizedBox(width: 5),
          Text(
            l10n.statusLabel(status),
            style: TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 10,
              fontWeight: FontWeight.w700,
              height: 1.4,
              color: fg,
            ),
          ),
        ],
      ),
    );
  }
}

class _CargoChip extends StatelessWidget {
  const _CargoChip({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: AppColors.tealTint,
        borderRadius: BorderRadius.circular(6),
      ),
      child: Text(
        label,
        style: const TextStyle(
          fontFamily: AppFonts.primary,
          fontSize: 10,
          fontWeight: FontWeight.w700,
          height: 1.4,
          color: AppColors.tealText,
        ),
      ),
    );
  }
}

/// The reference shows progress as a row of seven short segments rather than
/// one bar. The filled part follows the same status mapping as the home card.
class _SegmentBar extends StatelessWidget {
  const _SegmentBar({required this.fraction});

  final double fraction;

  @override
  Widget build(BuildContext context) {
    const segments = 7;
    final filled = (fraction * segments).round().clamp(0, segments);
    return Row(
      children: [
        for (var i = 0; i < segments; i++) ...[
          if (i > 0) const SizedBox(width: 2),
          Expanded(
            child: Container(
              height: 6,
              decoration: BoxDecoration(
                color: i < filled ? AppColors.teal : const Color(0xFFE2E8F0),
                borderRadius: BorderRadius.circular(3),
              ),
            ),
          ),
        ],
      ],
    );
  }
}

/// One end of a route. Each name is isolated to its own direction so a Latin
/// city inside an Arabic row keeps its letters in order.
class _RouteName extends StatelessWidget {
  const _RouteName(this.text, {super.key});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: _directionOf(text),
      child: Text(
        text,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: const TextStyle(
          fontFamily: AppFonts.primary,
          fontSize: 11,
          fontWeight: FontWeight.w500,
          height: 1.5,
          color: AppColors.textSecondary,
        ),
      ),
    );
  }
}

TextDirection _directionOf(String text) =>
    RegExp(r'[\u0600-\u06FF]').hasMatch(text)
        ? TextDirection.rtl
        : TextDirection.ltr;

class _MoneyText extends StatelessWidget {
  const _MoneyText(this.money, {this.style});

  final Money money;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => Directionality(
        textDirection: TextDirection.ltr,
        child: Text(money.display, style: style),
      );
}
