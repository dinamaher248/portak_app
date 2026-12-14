import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../tracking/domain/tracking.dart';
import '../../tracking/presentation/tracking_labels.dart';

/// The signed-in home of the Portak build, laid out to match the Portak
/// Figma reference (client app home). Presentation only: every number and
/// row comes from the repositories that are already wired to the shell.
class PortakHomeHeader extends StatelessWidget {
  const PortakHomeHeader({
    super.key,
    required this.displayName,
    required this.onMenu,
    required this.onNotifications,
  });

  final String displayName;
  final VoidCallback onMenu;
  final VoidCallback onNotifications;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final initial = displayName.trim().isEmpty
        ? '?'
        : displayName.trim().substring(0, 1);
    return Container(
      padding: const EdgeInsetsDirectional.fromSTEB(16, 16, 16, 12),
      child: Row(
        children: [
          _RoundButton(
            key: const Key('home_menu'),
            size: 40,
            radius: 16,
            icon: LucideIcons.menu,
            onTap: onMenu,
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  l10n.homeGreeting,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 11,
                    fontWeight: FontWeight.w500,
                    height: 1.2,
                    color: Color(0x80FFFFFF),
                  ),
                ),
                SizedBox(
                  height: 26,
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Directionality(
                      textDirection: _directionOf(displayName),
                      child: Text(
                    displayName,
                    key: const Key('signed_in_as'),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    // Arabic needs a taller line box than Latin at this size;
                    // anything less clips the top of the glyphs.
                    style: const TextStyle(
                      fontFamily: AppFonts.primary,
                      fontSize: 16,
                      fontWeight: FontWeight.w800,
                      height: 1.75,
                      color: AppColors.surface,
                    ),
                    ),
                  ),
                  ),
                ),
              ],
            ),
          ),
          _RoundButton(
            key: const Key('home_notifications'),
            size: 36,
            radius: 999,
            icon: LucideIcons.bell,
            onTap: onNotifications,
            badge: true,
          ),
          const SizedBox(width: 8),
          Container(
            width: 36,
            height: 36,
            alignment: Alignment.center,
            decoration: const BoxDecoration(
              color: AppColors.teal,
              shape: BoxShape.circle,
            ),
            child: Text(
              initial,
              style: const TextStyle(
                fontFamily: AppFonts.primary,
                fontSize: 14,
                fontWeight: FontWeight.w800,
                height: 1.2,
                color: AppColors.navy,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _RoundButton extends StatelessWidget {
  const _RoundButton({
    super.key,
    required this.size,
    required this.radius,
    required this.icon,
    required this.onTap,
    this.badge = false,
  });

  final double size;
  final double radius;
  final LucideIconData icon;
  final VoidCallback onTap;
  final bool badge;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: size,
      height: size,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          Material(
            color: const Color(0x1AFFFFFF),
            borderRadius: BorderRadius.circular(radius),
            child: InkWell(
              borderRadius: BorderRadius.circular(radius),
              onTap: onTap,
              child: Center(
                child: LucideIcon(icon, size: 18, color: AppColors.surface),
              ),
            ),
          ),
          if (badge)
            PositionedDirectional(
              top: 2,
              end: 2,
              child: Container(
                width: 8,
                height: 8,
                decoration: BoxDecoration(
                  color: const Color(0xFFEF4444),
                  shape: BoxShape.circle,
                  border: Border.all(color: AppColors.navy, width: 1),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class PortakKpiRow extends StatelessWidget {
  const PortakKpiRow({
    super.key,
    required this.total,
    required this.active,
    required this.delivered,
  });

  final int total;
  final int active;
  final int delivered;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Row(
      children: [
        Expanded(
          child: _KpiTile(value: total, label: l10n.homeKpiTotal),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: _KpiTile(value: active, label: l10n.homeKpiActive),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: _KpiTile(value: delivered, label: l10n.homeKpiDelivered),
        ),
      ],
    );
  }
}

class _KpiTile extends StatelessWidget {
  const _KpiTile({required this.value, required this.label});

  final int value;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 68,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: const Color(0x14FFFFFF),
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.center,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(
            '$value',
            style: const TextStyle(
              fontFamily: AppFonts.mono,
              fontSize: 20,
              fontWeight: FontWeight.w800,
              height: 1.2,
              color: AppColors.surface,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 9,
              fontWeight: FontWeight.w500,
              height: 1.4,
              color: Color(0x73FFFFFF),
            ),
          ),
        ],
      ),
    );
  }
}

/// The wide "new shipment" card of the reference home.
class NewShipmentCard extends StatelessWidget {
  const NewShipmentCard({super.key, required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Material(
      borderRadius: BorderRadius.circular(AppRadius.card),
      clipBehavior: Clip.antiAlias,
      color: Colors.transparent,
      child: Ink(
        decoration: const BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [AppColors.navy, AppColors.navyGradientEnd],
          ),
        ),
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
              children: [
                Container(
                  width: 48,
                  height: 48,
                  decoration: BoxDecoration(
                    color: AppColors.teal,
                    borderRadius: BorderRadius.circular(AppRadius.card),
                  ),
                  child: const LucideIcon(
                    LucideIcons.truck,
                    size: 22,
                    color: AppColors.navy,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        l10n.homeNewShipment,
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 14,
                          fontWeight: FontWeight.w800,
                          height: 1.4,
                          color: AppColors.surface,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        l10n.homeNewShipmentHint,
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 9,
                          fontWeight: FontWeight.w500,
                          height: 1.4,
                          color: Color(0x80FFFFFF),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 8),
                const LucideIcon(
                  LucideIcons.chevronRight,
                  size: 18,
                  color: Color(0x80FFFFFF),
                  flipForRtl: true,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class QuickActionCard extends StatelessWidget {
  const QuickActionCard({
    super.key,
    required this.icon,
    required this.label,
    required this.tint,
    required this.onTap,
  });

  final LucideIconData icon;
  final String label;
  final Color tint;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.card),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 12),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: tint.withValues(alpha: 0.094),
                  borderRadius: BorderRadius.circular(AppRadius.card),
                ),
                child: LucideIcon(icon, size: 18, color: tint),
              ),
              const SizedBox(height: 6),
              Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontFamily: AppFonts.primary,
                  fontSize: 9,
                  fontWeight: FontWeight.w600,
                  height: 1.4,
                  color: AppColors.navy,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class SectionHeading extends StatelessWidget {
  const SectionHeading({
    super.key,
    required this.title,
    this.actionLabel,
    this.onAction,
  });

  final String title;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    final label = actionLabel;
    return Row(
      children: [
        // Both sides give way at the narrowest width instead of overflowing:
        // the title ellipsises, the action keeps its glyph and drops text.
        Flexible(
          child: Text(
            title,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 14,
              fontWeight: FontWeight.w700,
              height: 1.4,
              color: AppColors.navy,
            ),
          ),
        ),
        const SizedBox(width: 8),
        const Spacer(),
        if (label != null)
          Flexible(
            child: TextButton(
              onPressed: onAction,
              style: TextButton.styleFrom(
                minimumSize: const Size(0, AppSizes.minTouch),
                padding: const EdgeInsets.symmetric(horizontal: 4),
                tapTargetSize: MaterialTapTargetSize.shrinkWrap,
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Flexible(
                    child: Text(
                      label,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 10,
                        fontWeight: FontWeight.w600,
                        height: 1.4,
                        color: AppColors.tealText,
                      ),
                    ),
                  ),
                  const LucideIcon(
                    LucideIcons.chevronRight,
                    size: 16,
                    color: AppColors.tealText,
                    flipForRtl: true,
                  ),
                ],
              ),
            ),
          ),
      ],
    );
  }
}

/// Progress of a shipment on the reference's four stages.
int shipmentProgress(TrackingStatus status) => switch (status) {
      TrackingStatus.submitted => 25,
      TrackingStatus.inClearance => 50,
      TrackingStatus.inTransit => 75,
      TrackingStatus.delivered => 100,
    };

class ActiveShipmentCard extends StatelessWidget {
  const ActiveShipmentCard({
    super.key,
    required this.shipment,
    required this.onTap,
  });

  final TrackedShipment shipment;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final progress = shipmentProgress(shipment.status);
    final last = shipment.events.last.at;
    return Container(
      padding: const EdgeInsets.all(1),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.card),
        gradient: const LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0x6619B8DB), Color(0x14071A33)],
        ),
      ),
      child: Material(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(15),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            shipment.reference,
                            textDirection: TextDirection.ltr,
                            style: const TextStyle(
                              fontFamily: AppFonts.mono,
                              fontSize: 12,
                              fontWeight: FontWeight.w800,
                              height: 1.3,
                              color: AppColors.teal,
                            ),
                          ),
                          const SizedBox(height: 2),
                          if (shipment.customerName != null)
                            Text(
                              shipment.customerName!,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontFamily: AppFonts.primary,
                                fontSize: 14,
                                fontWeight: FontWeight.w700,
                                height: 1.4,
                                color: AppColors.navy,
                              ),
                            )
                          else
                            _RouteLine(
                              origin: shipment.originLabel(
                                Localizations.localeOf(context).languageCode,
                              ),
                              destination: shipment.destinationLabel(
                                Localizations.localeOf(context).languageCode,
                              ),
                            ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    _ShipmentStatusChip(status: shipment.status),
                  ],
                ),
                const SizedBox(height: 12),
                _RouteBar(
                  origin: shipment.originLabel(
                    Localizations.localeOf(context).languageCode,
                  ),
                  destination: shipment.destinationLabel(
                    Localizations.localeOf(context).languageCode,
                  ),
                  progress: progress,
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Text(
                      l10n.homeProgress,
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 10,
                        fontWeight: FontWeight.w400,
                        height: 1.4,
                        color: AppColors.textSecondary,
                      ),
                    ),
                    const Spacer(),
                    Text(
                      '$progress%',
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 10,
                        fontWeight: FontWeight.w800,
                        height: 1.4,
                        color: AppColors.teal,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                ClipRRect(
                  borderRadius: BorderRadius.circular(999),
                  child: SizedBox(
                    height: 6,
                    child: Stack(
                      children: [
                        Container(color: const Color(0xFFEAF0F4)),
                        FractionallySizedBox(
                          widthFactor: progress / 100,
                          child: Container(
                            decoration: const BoxDecoration(
                              gradient: LinearGradient(
                                colors: [AppColors.teal, Color(0xFF0E8FB4)],
                              ),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Container(
                      width: 6,
                      height: 6,
                      decoration: const BoxDecoration(
                        color: AppColors.success,
                        shape: BoxShape.circle,
                      ),
                    ),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        _liveLine(l10n, shipment, last),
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
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Origin and destination with each name kept in its own direction, so a
/// Latin name inside an Arabic layout does not reorder the line.
class _RouteLine extends StatelessWidget {
  const _RouteLine({
    required this.origin,
    required this.destination,
    this.fontSize = 14,
  });

  final String origin;
  final String destination;
  final double fontSize;

  @override
  Widget build(BuildContext context) {
    final style = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: fontSize,
      fontWeight: FontWeight.w700,
      height: 1.4,
      color: AppColors.navy,
    );
    return Row(
      children: [
        Flexible(
          child: Text(
            origin,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            textDirection: _directionOf(origin),
            style: style,
          ),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 4),
          // Drawn, not a font glyph: icon glyphs and text arrows mirror
          // unpredictably, and this arrow must always run origin -> destination.
          child: _RouteArrow(
            pointsLeft: Directionality.of(context) == TextDirection.rtl,
          ),
        ),
        Flexible(
          child: Text(
            destination,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            textDirection: _directionOf(destination),
            style: style,
          ),
        ),
      ],
    );
  }
}

class _RouteArrow extends StatelessWidget {
  const _RouteArrow({required this.pointsLeft});

  final bool pointsLeft;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 14,
      height: 10,
      child: CustomPaint(painter: _ArrowPainter(pointsLeft: pointsLeft)),
    );
  }
}

class _ArrowPainter extends CustomPainter {
  const _ArrowPainter({required this.pointsLeft});

  final bool pointsLeft;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = AppColors.textSecondary
      ..strokeWidth = 1.4
      ..strokeCap = StrokeCap.round
      ..style = PaintingStyle.stroke;
    final y = size.height / 2;
    final tipX = pointsLeft ? 0.0 : size.width;
    final tailX = pointsLeft ? size.width : 0.0;
    canvas.drawLine(Offset(tailX, y), Offset(tipX, y), paint);
    final headX = pointsLeft ? tipX + 4 : tipX - 4;
    canvas.drawLine(Offset(tipX, y), Offset(headX, y - 4), paint);
    canvas.drawLine(Offset(tipX, y), Offset(headX, y + 4), paint);
  }

  @override
  bool shouldRepaint(covariant _ArrowPainter old) =>
      old.pointsLeft != pointsLeft;
}

/// Chevrons follow the reading direction, so the glyph mirrors in Arabic.
TextDirection _directionOf(String text) {
  final arabic = RegExp(r'[\u0600-\u06FF]').hasMatch(text);
  return arabic ? TextDirection.rtl : TextDirection.ltr;
}

/// "GPS active · ETA ... · ... km" when the shipment carries those fields,
/// otherwise the date of the last tracking event. Never a made-up value.
String _liveLine(AppLocalizations l10n, TrackedShipment s, DateTime last) {
  final eta = s.eta;
  final km = s.distanceKm;
  if (s.gpsActive && eta != null && km != null) {
    final hh = eta.hour.toString().padLeft(2, '0');
    final mm = eta.minute.toString().padLeft(2, '0');
    return l10n.homeGpsLine('${eta.day}/${eta.month} $hh:$mm', km.round());
  }
  return l10n.homeLastUpdate('${last.day}/${last.month}');
}

class _ShipmentStatusChip extends StatelessWidget {
  const _ShipmentStatusChip({required this.status});

  final TrackingStatus status;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final (background, foreground, dot) = switch (status) {
      TrackingStatus.submitted => (
          const Color(0xFFF1F5F9),
          const Color(0xFF475569),
          const Color(0xFF94A3B8)
        ),
      TrackingStatus.inClearance => (
          const Color(0xFFFFF7ED),
          const Color(0xFF92400E),
          const Color(0xFFF59E0B)
        ),
      TrackingStatus.inTransit => (
          const Color(0xFFEEF2FF),
          const Color(0xFF3730A3),
          const Color(0xFF6366F1)
        ),
      TrackingStatus.delivered => (
          const Color(0xFFECFDF5),
          const Color(0xFF065F46),
          const Color(0xFF4CAF50)
        ),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 6,
            height: 6,
            decoration: BoxDecoration(color: dot, shape: BoxShape.circle),
          ),
          const SizedBox(width: 4),
          Text(
            l10n.statusLabel(status),
            style: TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 10,
              fontWeight: FontWeight.w600,
              height: 1.4,
              color: foreground,
            ),
          ),
        ],
      ),
    );
  }
}

/// The travelled part of the route as a dashed line, with the vehicle marker
/// sitting at the distance covered. Mirrored for right-to-left layouts.
class _RouteTrack extends StatelessWidget {
  const _RouteTrack({required this.fraction});

  final double fraction;

  @override
  Widget build(BuildContext context) {
    final rtl = Directionality.of(context) == TextDirection.rtl;
    return SizedBox(
      height: 16,
      child: LayoutBuilder(
        builder: (context, constraints) {
          final width = constraints.maxWidth;
          const markerWidth = 17.0;
          final f = fraction.clamp(0.0, 1.0);
          final centre = rtl ? width * (1 - f) : width * f;
          final maxLeft = width - markerWidth;
          final left = (centre - markerWidth / 2).clamp(
            0.0,
            maxLeft < 0 ? 0.0 : maxLeft,
          );
          return Stack(
            children: [
              Positioned.fill(
                child: CustomPaint(
                  painter: _TrackPainter(fraction: f, pointsLeft: rtl),
                ),
              ),
              Positioned(
                left: left,
                top: 0,
                bottom: 0,
                child: Container(
                  width: markerWidth,
                  color: AppColors.surface,
                  child: const Center(
                    child: LucideIcon(
                      LucideIcons.truck,
                      size: 13,
                      color: AppColors.navy,
                    ),
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _TrackPainter extends CustomPainter {
  const _TrackPainter({required this.fraction, required this.pointsLeft});

  final double fraction;
  final bool pointsLeft;

  @override
  void paint(Canvas canvas, Size size) {
    final y = size.height / 2;
    final paint = Paint()
      ..strokeWidth = 2
      ..strokeCap = StrokeCap.round;
    final travelled = size.width * (pointsLeft ? 1 - fraction : fraction);
    const dash = 4.0;
    const gap = 3.0;
    var x = 0.0;
    while (x < size.width) {
      final end = (x + dash).clamp(0.0, size.width);
      final isTravelled = pointsLeft ? x >= travelled : x < travelled;
      paint.color = isTravelled ? AppColors.teal : const Color(0xFFE2E8F0);
      canvas.drawLine(Offset(x, y), Offset(end, y), paint);
      x += dash + gap;
    }
  }

  @override
  bool shouldRepaint(covariant _TrackPainter old) =>
      old.fraction != fraction || old.pointsLeft != pointsLeft;
}

class _RouteBar extends StatelessWidget {
  const _RouteBar({
    required this.origin,
    required this.destination,
    required this.progress,
  });

  final String origin;
  final String destination;
  final int progress;

  @override
  Widget build(BuildContext context) {
    const style = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 12,
      fontWeight: FontWeight.w600,
      height: 1.4,
      color: AppColors.navy,
    );
    return Row(
      children: [
        Container(
          width: 8,
          height: 8,
          decoration: const BoxDecoration(
            color: AppColors.success,
            shape: BoxShape.circle,
          ),
        ),
        const SizedBox(width: 6),
        Flexible(
          child: Text(
            origin,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            textDirection: _directionOf(origin),
            style: style,
          ),
        ),
        const SizedBox(width: 6),
        Expanded(
          child: _RouteTrack(fraction: progress / 100),
        ),
        const SizedBox(width: 6),
        Container(
          width: 8,
          height: 8,
          decoration: const BoxDecoration(
            color: Color(0xFFE2E8F0),
            shape: BoxShape.circle,
          ),
        ),
        const SizedBox(width: 6),
        Flexible(
          child: Text(
            destination,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            textDirection: _directionOf(destination),
            style: style,
          ),
        ),
      ],
    );
  }
}

class RecentShipmentRow extends StatelessWidget {
  const RecentShipmentRow({
    super.key,
    required this.shipment,
    required this.onTap,
  });

  final TrackedShipment shipment;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.card),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      shipment.reference,
                      style: const TextStyle(
                        fontFamily: AppFonts.mono,
                        fontSize: 10,
                        fontWeight: FontWeight.w800,
                        height: 1.3,
                        color: AppColors.teal,
                      ),
                    ),
                    const SizedBox(height: 2),
                    _RouteLine(
                      origin: shipment.originLabel(
                        Localizations.localeOf(context).languageCode,
                      ),
                      destination: shipment.destinationLabel(
                        Localizations.localeOf(context).languageCode,
                      ),
                      fontSize: 12,
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              _ShipmentStatusChip(status: shipment.status),
            ],
          ),
        ),
      ),
    );
  }
}

class PortakBottomNav extends StatelessWidget {
  const PortakBottomNav({
    super.key,
    required this.currentIndex,
    required this.onTap,
    this.badgeCount,
    this.itemKeys,
  });

  final int currentIndex;
  final ValueChanged<int> onTap;
  final int? badgeCount;
  final List<Key>? itemKeys;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final items = <({LucideIconData icon, String label})>[
      (icon: LucideIcons.house, label: l10n.homeTabHome),
      (icon: LucideIcons.package, label: l10n.homeTabShipments),
      (icon: LucideIcons.map, label: l10n.homeTabTrack),
      (icon: LucideIcons.wallet, label: l10n.homeTabWallet),
      (icon: LucideIcons.user, label: l10n.homeTabAccount),
    ];
    return Container(
      decoration: const BoxDecoration(
        color: Color(0xF2FFFFFF),
        border: Border(top: BorderSide(color: Color(0x14071A33))),
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 60,
          child: Row(
            children: [
              for (var i = 0; i < items.length; i++)
                Expanded(
                  child: InkWell(
                    key: itemKeys?[i] ?? Key('home_tab_$i'),
                    onTap: () => onTap(i),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Container(
                          width: 24,
                          height: 2,
                          margin: const EdgeInsets.only(bottom: 4),
                          color: i == currentIndex
                              ? AppColors.teal
                              : Colors.transparent,
                        ),
                        Stack(
                          clipBehavior: Clip.none,
                          children: [
                            LucideIcon(
                              items[i].icon,
                              size: 20,
                              color: i == currentIndex
                                  ? AppColors.teal
                                  : const Color(0xFF94A3B8),
                            ),
                            if (i == 3 && (badgeCount ?? 0) > 0)
                              PositionedDirectional(
                                top: -6,
                                end: -8,
                                child: Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 4,
                                  ),
                                  constraints: const BoxConstraints(
                                    minWidth: 16,
                                    minHeight: 16,
                                  ),
                                  alignment: Alignment.center,
                                  decoration: const BoxDecoration(
                                    color: Color(0xFFEF4444),
                                    shape: BoxShape.circle,
                                  ),
                                  child: Text(
                                    '${badgeCount!}',
                                    style: const TextStyle(
                                      fontFamily: AppFonts.primary,
                                      fontSize: 8,
                                      fontWeight: FontWeight.w800,
                                      height: 1.2,
                                      color: AppColors.surface,
                                    ),
                                  ),
                                ),
                              ),
                          ],
                        ),
                        const SizedBox(height: 2),
                        Text(
                          items[i].label,
                          style: TextStyle(
                            fontFamily: AppFonts.primary,
                            fontSize: 9,
                            fontWeight: FontWeight.w600,
                            height: 1.4,
                            color: i == currentIndex
                                ? AppColors.teal
                                : const Color(0xFF94A3B8),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
