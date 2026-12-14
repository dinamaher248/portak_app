import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../domain/trip.dart';
import 'trip_labels.dart';

/// Trips tab: every trip of this driver as a reference card. A tap opens the
/// trip screen, which owns the step advance and the proof of delivery.
class DriverTripsTab extends StatelessWidget {
  const DriverTripsTab({
    super.key,
    required this.trips,
    required this.loading,
    required this.onOpen,
  });

  final List<Trip> trips;
  final bool loading;
  final ValueChanged<Trip> onOpen;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return ListView(
      key: const Key('drv_trips'),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
      children: [
        AppSectionHeading(
          title: l10n.drvTripsTitle,
          actionLabel: l10n.drvTasksCount(trips.length),
        ),
        const SizedBox(height: 8),
        if (loading)
          const Center(child: CircularProgressIndicator())
        else if (trips.isEmpty)
          Text(l10n.trEmpty, key: const Key('drv_trips_empty'))
        else
          for (final t in trips) ...[
            AppCard(
              key: Key('drv_trip_${t.id}'),
              onTap: () => onOpen(t),
              accentColor: t.step == TripStep.delivered
                  ? AppColors.success
                  : AppColors.teal,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Text(
                        t.reference,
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
                        label: l10n.tripStepLabel(t.step),
                        fg: t.step == TripStep.delivered
                            ? AppColors.successText
                            : AppColors.tealText,
                        bg: t.step == TripStep.delivered
                            ? AppColors.successTint
                            : AppColors.tealSurface,
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Row(
                    children: [
                      const LucideIcon(
                        LucideIcons.mapPin,
                        size: 14,
                        color: AppColors.textSecondary,
                      ),
                      const SizedBox(width: 6),
                      Expanded(
                        child: Text(
                          '${t.origin}  ←  ${t.destination}',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: AppTextStyles.bodyMedium.copyWith(
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                      const LucideIcon(
                        LucideIcons.chevronLeft,
                        size: 16,
                        color: AppColors.textSecondary,
                        flipForRtl: true,
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 10),
          ],
      ],
    );
  }
}
