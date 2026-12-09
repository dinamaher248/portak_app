import 'package:flutter/material.dart';

import '../../core/l10n/l10n.dart';
import '../../core/theme/theme.dart';
import '../../shared/transport/domain/transport_repository.dart';
import '../access/domain/portal_id.dart';
import '../access/presentation/portal_names.dart';
import 'office_transport_page.dart';

/// Admin Dashboard module. Transport assignment is built (Stage 3.4); the
/// other admin screens arrive in Stage 3.7. Without a [transport] repository
/// the entry is not shown.
class AdminModulePage extends StatelessWidget {
  const AdminModulePage({super.key, this.transport});

  final TransportRepository? transport;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final transport = this.transport;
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
              const SizedBox(height: AppSpacing.betweenCards),
              Text(l10n.adminOtherModules, style: AppTextStyles.bodySecondary),
            ],
          ),
        ),
      ),
    );
  }
}
