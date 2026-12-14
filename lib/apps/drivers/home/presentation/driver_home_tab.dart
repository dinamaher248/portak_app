import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../../../shared/auth/auth.dart';
import '../../drivers_theme.dart';
import '../../trip/domain/trip.dart';
import '../../trip/presentation/trip_labels.dart';

/// Home tab of the drivers app, laid out to the reference: green header with
/// the driver and two counters, the active trip, and the nearby shipments
/// card. Every figure comes from the shell's repositories.
class DriverHomeTab extends StatelessWidget {
  const DriverHomeTab({
    super.key,
    required this.session,
    required this.trips,
    required this.awaitingCount,
    required this.availableCount,
    required this.onOpenTrips,
    required this.onShowShipments,
    required this.onNotifications,
  });

  final AuthSession session;
  final List<Trip> trips;
  final int awaitingCount;
  final int availableCount;
  final VoidCallback onOpenTrips;
  final VoidCallback onShowShipments;
  final VoidCallback onNotifications;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final active =
        trips.where((t) => t.step != TripStep.delivered).toList(growable: false);
    final activeTrip = active.isEmpty ? null : active.first;
    final delivered =
        trips.where((t) => t.step == TripStep.delivered).length;

    return Column(
      children: [
        AppGradientHeader(
          gradient: DriversColors.headerGradient,
          child: Column(
            children: [
              Row(
                children: [
                  AppPill(
                    key: const Key('drv_available'),
                    label: l10n.drvAvailable,
                    fg: DriversColors.availableText,
                    bg: DriversColors.availableChip,
                    dot: true,
                  ),
                  const Spacer(),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(
                        l10n.drvHomeRole,
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 10,
                          fontWeight: FontWeight.w500,
                          height: 1.4,
                          color: Color(0x8CFFFFFF),
                        ),
                      ),
                      Text(
                        session.displayName,
                        key: const Key('signed_in_as'),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 16,
                          fontWeight: FontWeight.w800,
                          height: 1.6,
                          color: AppColors.surface,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(width: 8),
                  IconButton(
                    key: const Key('drv_notifications'),
                    onPressed: onNotifications,
                    icon: const LucideIcon(
                      LucideIcons.bell,
                      size: 18,
                      color: AppColors.surface,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: AppStatTile(
                      value: '$awaitingCount',
                      label: l10n.drvHomeStatAwaiting,
                      caption: l10n.drvHomeStatTasks,
                      fill: DriversColors.statFill,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: AppStatTile(
                      value: '$delivered',
                      label: l10n.drvHomeStatTrips,
                      caption: l10n.drvHomeStatDelivered,
                      fill: DriversColors.statFill,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
        Expanded(
          child: ListView(
            key: const Key('drivers_home'),
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
            children: [
              AppSectionHeading(
                title: l10n.drvHomeActiveTrip,
                actionLabel: activeTrip == null ? null : l10n.drvHomeActiveChip,
                onAction: activeTrip == null ? null : onOpenTrips,
              ),
              const SizedBox(height: 8),
              if (activeTrip == null)
                Text(
                  l10n.drvHomeNoActive,
                  key: const Key('drv_home_no_active'),
                  style: AppTextStyles.bodySecondary,
                )
              else
                _ActiveTripCard(
                  key: const Key('home_active_trip'),
                  trip: activeTrip,
                  onConfirm: onOpenTrips,
                ),
              const SizedBox(height: 14),
              AppCard(
                key: const Key('drv_nearby'),
                onTap: onShowShipments,
                child: Row(
                  children: [
                    const AppIconDisc(
                      icon: LucideIcons.package,
                      color: AppColors.tealText,
                      background: AppColors.tealSurface,
                      size: 40,
                      iconSize: 20,
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            l10n.drvHomeNearby,
                            style: const TextStyle(
                              fontFamily: AppFonts.primary,
                              fontSize: 13,
                              fontWeight: FontWeight.w800,
                              height: 1.5,
                              color: AppColors.navy,
                            ),
                          ),
                          Text(
                            l10n.drvHomeNearbyCount(availableCount),
                            style: AppTextStyles.bodySmall,
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 16,
                        vertical: 8,
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.navy,
                        borderRadius: BorderRadius.circular(AppRadius.pill),
                      ),
                      child: Text(
                        l10n.drvHomeShow,
                        style: const TextStyle(
                          fontFamily: AppFonts.primary,
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          color: AppColors.surface,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _ActiveTripCard extends StatelessWidget {
  const _ActiveTripCard({super.key, required this.trip, required this.onConfirm});

  final Trip trip;
  final VoidCallback onConfirm;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final steps = TripStep.values.length - 1;
    final done = trip.step.index;
    final pct = ((done / steps) * 100).round();
    return AppCard(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(
                trip.reference,
                style: const TextStyle(
                  fontFamily: AppFonts.mono,
                  fontSize: 11,
                  fontWeight: FontWeight.w800,
                  height: 1.4,
                  color: AppColors.tealText,
                ),
              ),
              const Spacer(),
              AppPill(
                label: l10n.tripStepLabel(trip.step),
                fg: DriversColors.activeChipText,
                bg: DriversColors.activeChip,
                dot: true,
              ),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(l10n.drvFrom, style: AppTextStyles.labelSmall),
                    Text(
                      trip.origin,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTextStyles.bodyMedium.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                ),
              ),
              const Padding(
                padding: EdgeInsets.symmetric(horizontal: 8),
                child: LucideIcon(
                  LucideIcons.truck,
                  size: 18,
                  color: AppColors.textSecondary,
                ),
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(l10n.drvTo, style: AppTextStyles.labelSmall),
                    Text(
                      trip.destination,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTextStyles.bodyMedium.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Text(l10n.drvPctComplete(pct), style: AppTextStyles.labelSmall),
              const Spacer(),
              Text(
                l10n.drvTripSteps(done, steps),
                style: AppTextStyles.labelSmall,
              ),
            ],
          ),
          const SizedBox(height: 6),
          ClipRRect(
            borderRadius: BorderRadius.circular(AppRadius.pill),
            child: Stack(
              children: [
                Container(height: 6, color: const Color(0xFFE2E8F0)),
                FractionallySizedBox(
                  widthFactor: done / steps,
                  child: Container(height: 6, color: DriversColors.progress),
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: ElevatedButton(
              key: const Key('drv_confirm_delivery'),
              onPressed: onConfirm,
              style: ElevatedButton.styleFrom(
                backgroundColor: DriversColors.progress,
                foregroundColor: AppColors.surface,
                minimumSize: const Size.fromHeight(46),
              ),
              child: Text(l10n.drvHomeConfirmDelivery),
            ),
          ),
        ],
      ),
    );
  }
}
