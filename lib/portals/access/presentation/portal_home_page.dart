import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/demo/demo_mode.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/l10n/locale_cubit.dart';
import '../../../core/layout/layout.dart';
import '../../../core/theme/theme.dart';
import '../../../core/widgets/widgets.dart';
import '../domain/portal_access_grant.dart';
import '../domain/portal_id.dart';
import '../domain/portal_access_repository.dart';
import 'portal_access_cubit.dart';
import 'portal_module_router.dart';
import 'portal_names.dart';

/// First screen of the portals build: only the portals granted to the person
/// signed in. With nobody signed in, or nothing granted, it shows an empty
/// state. Hiding a portal here is not security; the backend must enforce
/// every grant.
class PortalHomePage extends StatelessWidget {
  const PortalHomePage({
    super.key,
    required this.repository,
    this.granteeId,
    this.actions = const [],
    this.showDemoNote = DemoMode.enabled,
    this.moduleBuilder,
    this.onOpen,
  });

  final PortalAccessRepository repository;

  /// Who is signed in; null before sign-in exists.
  final String? granteeId;

  /// Extra header buttons (for example sign out), added by the caller.
  final List<Widget> actions;

  final bool showDemoNote;

  /// Builds the module screen of a portal; the default is [moduleFor]. The
  /// portal shell passes one that shares its mock repositories.
  final PortalModuleBuilder? moduleBuilder;

  /// Opens a portal by its address (the routed build). Without it a portal
  /// opens with a plain push of [moduleBuilder]'s screen.
  final ValueChanged<PortalId>? onOpen;

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) =>
          PortalAccessCubit(repository, granteeId: granteeId)..load(),
      child: AdaptiveShell(
        body: _PortalHomeBody(
          actions: actions,
          showDemoNote: showDemoNote,
          moduleBuilder: moduleBuilder ?? ((portal, _) => moduleFor(portal)),
          onOpen: onOpen,
        ),
      ),
    );
  }
}

class _PortalHomeBody extends StatelessWidget {
  const _PortalHomeBody({
    required this.actions,
    required this.showDemoNote,
    required this.moduleBuilder,
    required this.onOpen,
  });

  final List<Widget> actions;
  final bool showDemoNote;
  final PortalModuleBuilder moduleBuilder;
  final ValueChanged<PortalId>? onOpen;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return ListView(
      padding: const EdgeInsets.all(AppSpacing.screen),
      children: [
        Row(
          children: [
            Expanded(
              child: Text(l10n.portalHomeTitle, style: AppTextStyles.heading2),
            ),
            ConstrainedBox(
              constraints:
                  const BoxConstraints(minHeight: AppSizes.minTouch),
              child: TextButton(
                key: const Key('portal_language_toggle'),
                onPressed: () => context.read<LocaleCubit>().toggle(),
                child: Text(l10n.languageToggle),
              ),
            ),
            ...actions,
          ],
        ),
        if (showDemoNote)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.sm),
            child: Text(
              '${l10n.demoBadge}: ${l10n.portalDemoNote}',
              key: const Key('portal_demo_note'),
              style: AppTextStyles.bodySmall,
            ),
          ),
        const SizedBox(height: AppSpacing.screen),
        BlocBuilder<PortalAccessCubit, PortalAccessState>(
          builder: (context, state) {
            switch (state.status) {
              case PortalAccessStatus.loading:
                return const LoadingStateView();
              case PortalAccessStatus.failed:
                return ErrorStateView(
                  onRetry: () => context.read<PortalAccessCubit>().load(),
                );
              case PortalAccessStatus.loaded:
                if (state.grants.isEmpty) {
                  return EmptyStateView(
                    title: l10n.portalEmptyTitle,
                    message: l10n.portalEmptyMessage,
                  );
                }
                return Column(
                  children: [
                    for (final grant in state.grants)
                      Padding(
                        padding: const EdgeInsets.only(
                          bottom: AppSpacing.betweenCards,
                        ),
                        child: _PortalTile(
                          grant: grant,
                          moduleBuilder: moduleBuilder,
                          onOpen: onOpen,
                        ),
                      ),
                  ],
                );
            }
          },
        ),
      ],
    );
  }
}

class _PortalTile extends StatelessWidget {
  const _PortalTile({
    required this.grant,
    required this.moduleBuilder,
    required this.onOpen,
  });

  final PortalAccessGrant grant;
  final PortalModuleBuilder moduleBuilder;
  final ValueChanged<PortalId>? onOpen;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final date = MaterialLocalizations.of(context).formatMediumDate(
      grant.grantedAt,
    );
    return AppCard(
      key: Key('portal_tile_${grant.portal.name}'),
      onTap: () {
        final open = onOpen;
        if (open != null) {
          open(grant.portal);
          return;
        }
        Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => moduleBuilder(grant.portal, grant.granteeId),
          ),
        );
      },
      child: Row(
        children: [
          const Icon(Icons.dashboard_customize_outlined),
          const SizedBox(width: AppSpacing.screen),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  grant.portal.displayName(l10n),
                  style: AppTextStyles.sectionTitle,
                ),
                const SizedBox(height: AppSpacing.xs),
                Text(
                  l10n.portalGrantedBy(grant.grantedBy, date),
                  style: AppTextStyles.bodySmall,
                ),
              ],
            ),
          ),
          const Icon(Icons.chevron_right),
        ],
      ),
    );
  }
}
