import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/app/app_config.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/l10n/locale_cubit.dart';
import '../../../core/layout/layout.dart';
import '../../../core/theme/theme.dart';
import '../domain/auth_failure.dart';
import '../domain/auth_repository.dart';
import '../domain/login_identifier.dart';
import 'failure_messages.dart';

/// Shared frame of the sign-in screens: build logo and name, a language
/// switch, a title and the content, centred and no wider than 420 px.
class AuthScaffold extends StatelessWidget {
  const AuthScaffold({
    super.key,
    required this.config,
    required this.title,
    required this.children,
    this.subtitle,
    this.roleLabel,
  });

  final AppConfig config;
  final String title;
  final String? subtitle;

  /// The role this app signs in as, drawn as a chip under the app name the way
  /// the reference does.
  final String? roleLabel;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final subtitle = this.subtitle;
    return AdaptiveShell(
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 420),
          child: ListView(
            shrinkWrap: true,
            padding: const EdgeInsets.all(AppSpacing.section),
            children: [
              Align(
                alignment: AlignmentDirectional.centerEnd,
                child: ConstrainedBox(
                  constraints:
                      const BoxConstraints(minHeight: AppSizes.minTouch),
                  child: TextButton(
                    key: const Key('auth_language_toggle'),
                    onPressed: () => context.read<LocaleCubit>().toggle(),
                    child: Text(l10n.languageToggle),
                  ),
                ),
              ),
              Center(
                child: Image.asset(
                  config.branding.logoAsset,
                  key: const Key('auth_logo'),
                  width: 72,
                  height: 72,
                  errorBuilder: (_, __, ___) =>
                      const Icon(Icons.dashboard_outlined, size: 72),
                ),
              ),
              const SizedBox(height: AppSpacing.sm),
              Text(
                config.displayName(l10n),
                key: const Key('auth_app_name'),
                textAlign: TextAlign.center,
                style: AppTextStyles.bodySecondary,
              ),
              if (roleLabel != null) ...[
                const SizedBox(height: 6),
                Center(
                  child: Container(
                    key: const Key('auth_role_chip'),
                    padding:
                        const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                    decoration: BoxDecoration(
                      color: AppColors.successTint,
                      borderRadius: BorderRadius.circular(AppRadius.pill),
                    ),
                    child: Text(
                      roleLabel!,
                      style: AppTextStyles.labelSmall
                          .copyWith(color: AppColors.successText),
                    ),
                  ),
                ),
              ],
              const SizedBox(height: AppSpacing.section),
              Text(
                title,
                key: const Key('auth_title'),
                textAlign: TextAlign.center,
                style: AppTextStyles.heading2,
              ),
              if (subtitle != null) ...[
                const SizedBox(height: AppSpacing.sm),
                Text(
                  subtitle,
                  textAlign: TextAlign.center,
                  style: AppTextStyles.bodySecondary,
                ),
              ],
              const SizedBox(height: AppSpacing.section),
              ...children,
            ],
          ),
        ),
      ),
    );
  }
}

/// The message for the last failed step, or nothing.
class AuthErrorText extends StatelessWidget {
  const AuthErrorText(this.failure, {super.key});

  final AuthFailure? failure;

  @override
  Widget build(BuildContext context) {
    final failure = this.failure;
    if (failure == null) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.betweenCards),
      child: Semantics(
        liveRegion: true,
        child: Text(
          failure.message(context.l10n),
          key: const Key('auth_error'),
          style: AppTextStyles.bodyMedium.copyWith(color: AppColors.error),
        ),
      ),
    );
  }
}

/// Demo-only help: sample numbers, the sample code and a switch that forces
/// the offline and server-error states. Shown only when the repository
/// offers [AuthDemoControls] and demo mode is on.
class DemoPanel extends StatefulWidget {
  const DemoPanel({super.key, required this.controls, required this.app});

  final AuthDemoControls controls;
  final AppKind app;

  @override
  State<DemoPanel> createState() => _DemoPanelState();
}

class _DemoPanelState extends State<DemoPanel> {
  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final controls = widget.controls;
    final scenarios = {
      DemoScenario.normal: l10n.demoScenarioNormal,
      DemoScenario.offline: l10n.demoScenarioOffline,
      DemoScenario.serverError: l10n.demoScenarioServer,
    };
    return Container(
      key: const Key('demo_panel'),
      margin: const EdgeInsets.only(top: AppSpacing.section),
      padding: const EdgeInsets.all(AppSpacing.screen),
      decoration: BoxDecoration(
        border: Border.all(color: AppColors.border),
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(l10n.demoPanelTitle, style: AppTextStyles.sectionTitle),
          const SizedBox(height: AppSpacing.sm),
          Directionality(
            textDirection: TextDirection.ltr,
            child: Text(
              l10n.demoNumbers(
                [
                  ...controls.demoIdentifiersFor(
                    widget.app,
                    IdentifierKind.phone,
                  ),
                  ...controls.demoIdentifiersFor(
                    widget.app,
                    IdentifierKind.email,
                  ),
                ].join(', '),
              ),
              style: AppTextStyles.bodySmall,
            ),
          ),
          Directionality(
            textDirection: TextDirection.ltr,
            child: Text(
              l10n.demoCode(controls.demoCode),
              style: AppTextStyles.bodySmall,
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          Wrap(
            spacing: AppSpacing.sm,
            children: [
              for (final entry in scenarios.entries)
                ChoiceChip(
                  key: Key('demo_scenario_${entry.key.name}'),
                  label: Text(entry.value),
                  selected: controls.scenario == entry.key,
                  onSelected: (_) =>
                      setState(() => controls.scenario = entry.key),
                ),
            ],
          ),
        ],
      ),
    );
  }
}
