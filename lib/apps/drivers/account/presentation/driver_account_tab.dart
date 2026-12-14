import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../../../shared/auth/auth.dart';

/// Account tab, drawn as the reference account screen: navy header with the
/// avatar and role chips, a counter row, then the menu rows. Every row that
/// has no screen yet says so on tap.
class DriverAccountTab extends StatelessWidget {
  const DriverAccountTab({
    super.key,
    required this.session,
    required this.taskCount,
    required this.deliveredTrips,
    required this.onSignOut,
  });

  final AuthSession session;
  final int taskCount;
  final int deliveredTrips;
  final VoidCallback onSignOut;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final initial = session.displayName.trim().isEmpty
        ? '?'
        : session.displayName.trim().substring(0, 1);
    return ListView(
      key: const Key('drv_account'),
      padding: EdgeInsets.zero,
      children: [
        Container(
          decoration: const BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [AppColors.navy, Color(0xFF0E2C4D)],
            ),
          ),
          padding: const EdgeInsets.fromLTRB(16, 20, 16, 20),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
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
                    Directionality(
                      textDirection: TextDirection.ltr,
                      child: Text(
                        session.identifier.value,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontFamily: AppFonts.mono,
                          fontSize: 10,
                          height: 1.5,
                          color: Color(0x8CFFFFFF),
                        ),
                      ),
                    ),
                    const SizedBox(height: 6),
                    Row(
                      children: [
                        AppPill(
                          label: l10n.drvAccRoleDriver,
                          fg: const Color(0xFF8FE3B0),
                          bg: const Color(0x3334D399),
                        ),
                        const SizedBox(width: 6),
                        AppPill(
                          label: l10n.drvAccVerified,
                          fg: AppColors.teal,
                          bg: const Color(0x2619B8DB),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Container(
                width: 52,
                height: 52,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: AppColors.teal,
                  borderRadius: BorderRadius.circular(AppRadius.card),
                ),
                child: Text(
                  initial,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 20,
                    fontWeight: FontWeight.w800,
                    color: AppColors.navy,
                  ),
                ),
              ),
            ],
          ),
        ),
        Container(
          color: AppColors.surface,
          padding: const EdgeInsets.symmetric(vertical: 12),
          child: Row(
            children: [
              Expanded(child: _Counter(value: '$taskCount', label: l10n.drvAccTasks)),
              Expanded(
                child: _Counter(
                  value: '$deliveredTrips',
                  label: l10n.drvAccCompleted,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 12),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Column(
            children: [
              for (final row in <(LucideIconData, String, Color)>[
                (LucideIcons.user, l10n.drvAccProfile, AppColors.teal),
                (LucideIcons.bell, l10n.drvAccNotifications, AppColors.warning),
                (
                  LucideIcons.shieldCheck,
                  l10n.drvAccSecurity,
                  AppColors.success,
                ),
                (LucideIcons.creditCard, l10n.drvAccPayments, AppColors.tealText),
                (LucideIcons.lifeBuoy, l10n.drvAccSupport, AppColors.teal),
              ]) ...[
                AppCard(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 10,
                  ),
                  onTap: () => showNotBuilt(context),
                  child: Row(
                    children: [
                      AppIconDisc(
                        icon: row.$1,
                        color: row.$3,
                        background: row.$3.withValues(alpha: 0.12),
                        size: 32,
                        iconSize: 16,
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(
                          row.$2,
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
                ),
                const SizedBox(height: 8),
              ],
              AppCard(
                padding: const EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 10,
                ),
                onTap: onSignOut,
                child: Row(
                  children: [
                    AppIconDisc(
                      icon: LucideIcons.logOut,
                      color: AppColors.error,
                      background: AppColors.errorTint,
                      size: 32,
                      iconSize: 16,
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        l10n.signOut,
                        key: const Key('sign_out'),
                        style: AppTextStyles.bodyMedium.copyWith(
                          fontWeight: FontWeight.w700,
                          color: AppColors.error,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 24),
            ],
          ),
        ),
      ],
    );
  }
}

class _Counter extends StatelessWidget {
  const _Counter({required this.value, required this.label});

  final String value;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Text(
          value,
          style: const TextStyle(
            fontFamily: AppFonts.mono,
            fontSize: 16,
            fontWeight: FontWeight.w800,
            height: 1.3,
            color: AppColors.navy,
          ),
        ),
        Text(label, style: AppTextStyles.bodySmall),
      ],
    );
  }
}
