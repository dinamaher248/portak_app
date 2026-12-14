import 'package:flutter/material.dart';

import '../../../core/icons/lucide_icons.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../../../core/widgets/app_onboarding.dart';
import '../broker_config.dart';
import '../broker_theme.dart';

/// The broker onboarding, drawn to the reference: three slides on the shared
/// navy gradient, then the caller's screen.
class BrokerOnboardingPage extends StatelessWidget {
  const BrokerOnboardingPage({super.key, required this.onDone});

  final VoidCallback onDone;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return AppOnboardingPage(
      gradient: AppColors.headerGradient,
      eyebrow: l10n.onbEyebrow,
      logoAsset: brokerConfig.branding.logoAsset,
      skipLabel: l10n.onbSkip,
      nextLabel: l10n.onbNext,
      startLabel: l10n.onbStart,
      onDone: onDone,
      slides: [
        AppOnboardingSlide(
          icon: LucideIcons.anchor,
          title: l10n.brkOnbTitle1,
          body: l10n.brkOnbBody1,
        ),
        AppOnboardingSlide(
          icon: LucideIcons.fileCheck,
          title: l10n.brkOnbTitle2,
          body: l10n.brkOnbBody2,
        ),
        AppOnboardingSlide(
          icon: LucideIcons.shieldCheck,
          title: l10n.brkOnbTitle3,
          body: l10n.brkOnbBody3,
        ),
      ],
    );
  }
}
