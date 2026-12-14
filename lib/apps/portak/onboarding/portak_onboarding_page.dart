import 'package:flutter/material.dart';

import '../../../core/icons/lucide_icons.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../../../core/widgets/app_onboarding.dart';
import '../portak_config.dart';

/// The customer onboarding, drawn to the reference: three slides on the
/// slides' own gradient, then the sign-in the shell opens behind it.
class PortakOnboardingPage extends StatelessWidget {
  const PortakOnboardingPage({super.key, required this.onDone});

  final VoidCallback onDone;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return AppOnboardingPage(
      gradient: AppColors.onboardingGradient,
      eyebrow: l10n.onbEyebrow,
      logoAsset: portakConfig.branding.logoAsset,
      skipLabel: l10n.onbSkip,
      nextLabel: l10n.onbNext,
      startLabel: l10n.onbStart,
      onDone: onDone,
      slides: [
        AppOnboardingSlide(
          icon: LucideIcons.anchor,
          title: l10n.portakOnbTitle1,
          body: l10n.portakOnbBody1,
        ),
        AppOnboardingSlide(
          icon: LucideIcons.navigation,
          title: l10n.portakOnbTitle2,
          body: l10n.portakOnbBody2,
        ),
        AppOnboardingSlide(
          icon: LucideIcons.shieldCheck,
          title: l10n.portakOnbTitle3,
          body: l10n.portakOnbBody3,
        ),
      ],
    );
  }
}
