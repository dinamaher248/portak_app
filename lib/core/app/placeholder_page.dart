import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../demo/demo_mode.dart';
import '../l10n/l10n.dart';
import '../l10n/locale_cubit.dart';
import '../layout/layout.dart';
import 'app_config.dart';

/// Starting screen for a build whose features are not migrated yet. It shows
/// who the build is and nothing else: no data, no actions, no server.
class PlaceholderPage extends StatelessWidget {
  const PlaceholderPage({super.key, required this.config, this.footer});

  final AppConfig config;

  /// Extra content under the language switch, added by the caller.
  final Widget? footer;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final textTheme = Theme.of(context).textTheme;
    final branding = config.branding;

    return AdaptiveShell(
      body: LayoutBuilder(
        builder: (context, constraints) => SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: BoxConstraints(
              minHeight:
                  constraints.maxHeight > 48 ? constraints.maxHeight - 48 : 0,
            ),
            child: Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 480),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  Image.asset(
                    branding.logoAsset,
                    key: const Key('placeholder_logo'),
                    width: 72,
                    height: 72,
                    errorBuilder: (_, __, ___) =>
                        const Icon(Icons.dashboard_outlined, size: 72),
                  ),
                  const SizedBox(height: 16),
                  Text(
                    config.displayName(l10n),
                    textAlign: TextAlign.center,
                    style: textTheme.headlineSmall,
                  ),
                  const SizedBox(height: 8),
                  Text(
                    l10n.placeholderTitle,
                    textAlign: TextAlign.center,
                    style: textTheme.titleMedium,
                  ),
                  const SizedBox(height: 8),
                  Text(
                    l10n.placeholderBody,
                    textAlign: TextAlign.center,
                    style: textTheme.bodyMedium,
                  ),
                  const SizedBox(height: 16),
                  Directionality(
                    textDirection: TextDirection.ltr,
                    child: Text(
                      config.code,
                      key: const Key('placeholder_code'),
                      style: textTheme.bodySmall,
                    ),
                  ),
                  if (DemoMode.enabled) ...[
                    const SizedBox(height: 8),
                    Text(l10n.demoBadge, style: textTheme.bodySmall),
                  ],
                  const SizedBox(height: 16),
                  ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: 48),
                    child: TextButton(
                      key: const Key('placeholder_language_toggle'),
                      onPressed: () => context.read<LocaleCubit>().toggle(),
                      child: Text(l10n.languageToggle),
                    ),
                  ),
                  if (footer != null) ...[
                    const SizedBox(height: 16),
                    footer!,
                  ],
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
