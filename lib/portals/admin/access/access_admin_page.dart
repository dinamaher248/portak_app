import 'package:flutter/material.dart';

import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../../access/domain/portal_access_grant.dart';
import '../../access/presentation/portal_names.dart';
import 'access_admin.dart';

/// Every grant, with withdraw / grant again. Mock data only.
class AccessAdminPage extends StatefulWidget {
  const AccessAdminPage({
    super.key,
    required this.repository,
    required this.actor,
  });

  final AccessAdminRepository repository;

  /// Who is acting (recorded as the one who granted).
  final String actor;

  @override
  State<AccessAdminPage> createState() => _AccessAdminPageState();
}

class _AccessAdminPageState extends State<AccessAdminPage> {
  List<PortalAccessGrant>? _grants;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final g = await widget.repository.grants();
      if (mounted) setState(() => _grants = g);
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  Future<void> _toggle(PortalAccessGrant g) async {
    if (g.isActive) {
      await widget.repository.withdraw(g.granteeId, g.portal);
    } else {
      await widget.repository.grantAgain(g.granteeId, g.portal, widget.actor);
    }
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final grants = _grants;
    return Scaffold(
      key: const Key('access_admin_page'),
      appBar: AppBar(title: Text(l10n.adminAccessTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: _failed
              ? Text(l10n.partnerLoadFailed)
              : grants == null
                  ? const CircularProgressIndicator()
                  : ListView(
                      padding: const EdgeInsets.all(AppSpacing.screen),
                      children: [
                        if (grants.isEmpty)
                          Text(l10n.accessEmpty, key: const Key('access_empty')),
                        for (final g in grants)
                          Card(
                            key: Key('grant_${g.granteeId}_${g.portal.name}'),
                            child: Padding(
                              padding: const EdgeInsets.all(AppSpacing.screen),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    l10n.accessRow(
                                      g.granteeName,
                                      g.portal.displayName(l10n),
                                    ),
                                    style: AppTextStyles.sectionTitle,
                                  ),
                                  Text(
                                    g.isActive
                                        ? l10n.accessActive
                                        : l10n.accessWithdrawn,
                                    key: Key(
                                      'grant_status_${g.granteeId}_${g.portal.name}',
                                    ),
                                  ),
                                  Text(
                                    l10n.accessBy(g.grantedBy),
                                    style: AppTextStyles.bodySmall,
                                  ),
                                  const SizedBox(height: AppSpacing.sm),
                                  OutlinedButton(
                                    key: Key(
                                      'grant_toggle_${g.granteeId}_${g.portal.name}',
                                    ),
                                    style: OutlinedButton.styleFrom(
                                      minimumSize: const Size.fromHeight(
                                        AppSizes.button,
                                      ),
                                    ),
                                    onPressed: () => _toggle(g),
                                    child: Text(
                                      g.isActive
                                          ? l10n.accessWithdraw
                                          : l10n.accessGrantAgain,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        const SizedBox(height: AppSpacing.sm),
                        Text(l10n.accessNote, style: AppTextStyles.bodySmall),
                      ],
                    ),
        ),
      ),
    );
  }
}
