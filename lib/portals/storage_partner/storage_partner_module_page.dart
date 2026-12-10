import 'package:flutter/material.dart';

import '../../core/l10n/l10n.dart';
import '../partners/data/mock_partner_jobs_repository.dart';
import '../partners/domain/partner_jobs.dart';
import '../partners/domain/storage_rules.dart';
import '../partners/presentation/partner_jobs_page.dart';

/// Storage Partner module. Providers are independent partners, not Portak
/// warehouses. Mock data; stages are SAMPLE (see [StorageRules]).
class StoragePartnerModulePage extends StatefulWidget {
  const StoragePartnerModulePage({super.key, this.repository});

  final PartnerJobsRepository? repository;

  @override
  State<StoragePartnerModulePage> createState() =>
      _StoragePartnerModulePageState();
}

class _StoragePartnerModulePageState extends State<StoragePartnerModulePage> {
  late final PartnerJobsRepository _repository = widget.repository ??
      MockPartnerJobsRepository(
        seeds: StorageRules.sampleJobs,
        lastStage: StorageStage.values.length - 1,
        canDecline: StorageRules.canDecline,
      );

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return PartnerJobsPage(
      title: l10n.partnerStorageTitle,
      note: l10n.partnerStorageNote,
      repository: _repository,
      canDecline: StorageRules.canDecline,
      stageLabels: [
        l10n.storageStage_requested,
        l10n.storageStage_accepted,
        l10n.storageStage_stored,
        l10n.storageStage_released,
      ],
    );
  }
}
