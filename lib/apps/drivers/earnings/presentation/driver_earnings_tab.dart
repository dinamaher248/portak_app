import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../../../shared/transport/domain/price.dart';
import '../../drivers_theme.dart';
import '../../trip/domain/trip.dart';
import '../../trip/presentation/trip_labels.dart';

/// Earnings tab. The design draws a wallet balance and a weekly chart; the
/// app has no wallet or payment data yet, so this shows the value of the
/// accepted tasks (real figures from the repository) and says plainly that
/// the balance and payouts arrive with the wallet connection.
class DriverEarningsTab extends StatelessWidget {
  const DriverEarningsTab({
    super.key,
    required this.acceptedTotalMinor,
    required this.acceptedCount,
    required this.trips,
  });

  final int acceptedTotalMinor;
  final int acceptedCount;
  final List<Trip> trips;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final delivered = trips.where((t) => t.step == TripStep.delivered).toList();
    return ListView(
      key: const Key('drv_earnings'),
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
      children: [
        Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            gradient: DriversColors.headerGradient,
            borderRadius: BorderRadius.circular(AppRadius.card),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                l10n.drvEarnAcceptedValue,
                style: const TextStyle(
                  fontFamily: AppFonts.primary,
                  fontSize: 11,
                  fontWeight: FontWeight.w600,
                  height: 1.5,
                  color: Color(0x8CFFFFFF),
                ),
              ),
              const SizedBox(height: 4),
              Text(
                Price(acceptedTotalMinor).display,
                key: const Key('drv_earnings_total'),
                style: const TextStyle(
                  fontFamily: AppFonts.mono,
                  fontSize: 22,
                  fontWeight: FontWeight.w800,
                  height: 1.3,
                  color: AppColors.surface,
                ),
              ),
              const SizedBox(height: 6),
              Row(
                children: [
                  const LucideIcon(
                    LucideIcons.wallet,
                    size: 13,
                    color: Color(0x8CFFFFFF),
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      l10n.drvEarnWalletPending,
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 10,
                        fontWeight: FontWeight.w500,
                        height: 1.5,
                        color: Color(0x8CFFFFFF),
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        Row(
          children: [
            Expanded(
              child: AppStatTile(
                value: '$acceptedCount',
                label: l10n.drvStAccepted,
                fill: AppColors.tealSurface,
                valueColor: AppColors.navy,
                labelColor: AppColors.textSecondary,
              ),
            ),
            const SizedBox(width: 8),
            Expanded(
              child: AppStatTile(
                value: '${delivered.length}',
                label: l10n.drvHomeStatTrips,
                fill: AppColors.tealSurface,
                valueColor: AppColors.navy,
                labelColor: AppColors.textSecondary,
              ),
            ),
          ],
        ),
        const SizedBox(height: 16),
        AppSectionHeading(title: l10n.drvEarnRecent),
        const SizedBox(height: 8),
        if (trips.isEmpty)
          Text(l10n.trEmpty)
        else
          for (final t in trips.take(6))
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: AppCard(
                child: Row(
                  children: [
                    const AppIconDisc(
                      icon: LucideIcons.receipt,
                      color: AppColors.tealText,
                      background: AppColors.tealSurface,
                      size: 34,
                      iconSize: 17,
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            t.reference,
                            style: AppTextStyles.bodyMedium.copyWith(
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          Text(
                            '${t.origin} ← ${t.destination}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: AppTextStyles.bodySmall,
                          ),
                        ],
                      ),
                    ),
                    AppPill(
                      label: l10n.tripStepLabel(t.step),
                      fg: AppColors.textSecondary,
                      bg: const Color(0xFFF1F5F9),
                    ),
                  ],
                ),
              ),
            ),
      ],
    );
  }
}
