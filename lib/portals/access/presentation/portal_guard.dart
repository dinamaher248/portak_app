import 'package:flutter/material.dart';

import '../../../core/l10n/l10n.dart';
import '../../../core/layout/layout.dart';
import '../../../core/widgets/widgets.dart';
import '../domain/portal_access_repository.dart';
import '../domain/portal_id.dart';

/// Opens a portal's module only when [granteeId] has an active grant for it.
/// A portal reached by typing its address without a grant shows a refusal.
/// This is not security either; the backend must enforce every grant.
class PortalGuard extends StatefulWidget {
  const PortalGuard({
    super.key,
    required this.repository,
    required this.granteeId,
    required this.portal,
    required this.builder,
  });

  final PortalAccessRepository repository;
  final String granteeId;
  final PortalId? portal;
  final Widget Function(PortalId portal) builder;

  @override
  State<PortalGuard> createState() => _PortalGuardState();
}

class _PortalGuardState extends State<PortalGuard> {
  late final Future<bool> _allowed = _check();

  Future<bool> _check() async {
    final portal = widget.portal;
    if (portal == null) return false;
    final grants = await widget.repository.grantsFor(widget.granteeId);
    return grants.any((g) => g.portal == portal && g.isActive);
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<bool>(
      future: _allowed,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) {
          return const Scaffold(
            body: Center(child: CircularProgressIndicator()),
          );
        }
        if (snapshot.data == true) return widget.builder(widget.portal!);
        final l10n = context.l10n;
        return Scaffold(
          key: const Key('portal_not_allowed'),
          appBar: AppBar(),
          body: SafeArea(
            child: ContentFrame(
              child: Center(
                child: MessageStateView(
                  icon: Icons.lock_outline,
                  title: l10n.portalNotAllowed,
                  message: l10n.portalEmptyMessage,
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}
