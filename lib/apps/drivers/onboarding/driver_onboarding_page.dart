import 'package:flutter/material.dart';

import '../../../core/icons/lucide_icons.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../../../core/widgets/app_onboarding.dart';
import '../drivers_config.dart';
import '../drivers_theme.dart';

/// The driver onboarding, drawn to the reference: three slides on the app's
/// gradient, then the caller's screen.
class DriverOnboardingPage extends StatelessWidget {
  const DriverOnboardingPage({super.key, required this.onDone});

  final VoidCallback onDone;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return AppOnboardingPage(
      gradient: AppColors.headerGradient,
      eyebrow: l10n.onbEyebrow,
      logoAsset: driversConfig.branding.logoAsset,
      skipLabel: l10n.onbSkip,
      nextLabel: l10n.onbNext,
      startLabel: l10n.onbStart,
      onDone: onDone,
      slides: [
        AppOnboardingSlide(
          icon: LucideIcons.anchor,
          title: l10n.drvOnbTitle1,
          body: l10n.drvOnbBody1,
        ),
        AppOnboardingSlide(
          icon: LucideIcons.map,
          title: l10n.drvOnbTitle2,
          body: l10n.drvOnbBody2,
        ),
        AppOnboardingSlide(
          icon: LucideIcons.shieldCheck,
          title: l10n.drvOnbTitle3,
          body: l10n.drvOnbBody3,
        ),
      ],
    );
  }
}
