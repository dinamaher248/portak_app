import 'package:flutter/material.dart';

import '../../core/l10n/l10n.dart';
import '../../core/theme/theme.dart';
import '../../shared/transport/domain/transport_repository.dart';
import '../access/domain/portal_id.dart';
import '../access/presentation/portal_names.dart';
import 'access/access_admin.dart';
import 'access/access_admin_page.dart';
import 'office_transport_page.dart';

/// Admin Dashboard module: transport assignment (Stage 3.4) and access
/// management (Stage 3.7). Without a [transport] repository its entry is not
/// shown.
class AdminModulePage extends StatefulWidget {
  const AdminModulePage({
    super.key,
    this.transport,
    this.access,
    this.actor = 'admin',
  });

  final TransportRepository? transport;
  final AccessAdminRepository? access;
  final String actor;

  @override
  State<AdminModulePage> createState() => _AdminModulePageState();
}

class _AdminModulePageState extends State<AdminModulePage> {
  late final AccessAdminRepository _access =
      widget.access ?? MockAccessAdminRepository();

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final transport = widget.transport;
    return Scaffold(
      appBar: AppBar(title: Text(PortalId.admin.displayName(l10n))),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.screen),
            children: [
              if (transport != null)
                Card(
                  child: ListTile(
                    key: const Key('admin_transport_entry'),
                    minTileHeight: AppSizes.input,
                    leading: const Icon(Icons.local_shipping_outlined),
                    title: Text(l10n.adminTransportEntry),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => Navigator.of(context).push<void>(
                      MaterialPageRoute(
                        builder: (_) =>
                            OfficeTransportPage(repository: transport),
                      ),
                    ),
                  ),
                ),
              Card(
                child: ListTile(
                  key: const Key('admin_access_entry'),
                  minTileHeight: AppSizes.input,
                  leading: const Icon(Icons.admin_panel_settings_outlined),
                  title: Text(l10n.adminAccessEntry),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.of(context).push<void>(
                    MaterialPageRoute(
                      builder: (_) => AccessAdminPage(
                        repository: _access,
                        actor: widget.actor,
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
