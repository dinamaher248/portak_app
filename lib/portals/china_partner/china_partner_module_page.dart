import 'package:flutter/material.dart';

import '../../core/l10n/l10n.dart';
import '../partners/data/mock_partner_jobs_repository.dart';
import '../partners/domain/china_rules.dart';
import '../partners/domain/partner_jobs.dart';
import '../partners/presentation/partner_jobs_page.dart';

/// China Partner module (Import Path 1 only). Mock data; stages are SAMPLE
/// (see [ChinaRules]).
class ChinaPartnerModulePage extends StatefulWidget {
  const ChinaPartnerModulePage({super.key, this.repository});

  final PartnerJobsRepository? repository;

  @override
  State<ChinaPartnerModulePage> createState() => _ChinaPartnerModulePageState();
}

class _ChinaPartnerModulePageState extends State<ChinaPartnerModulePage> {
  late final PartnerJobsRepository _repository = widget.repository ??
      MockPartnerJobsRepository(
        seeds: ChinaRules.sampleJobs,
        lastStage: ChinaStage.values.length - 1,
        canDecline: ChinaRules.canDecline,
      );

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return PartnerJobsPage(
      title: l10n.partnerChinaTitle,
      note: l10n.partnerChinaNote,
      repository: _repository,
      canDecline: ChinaRules.canDecline,
      stageLabels: [
        l10n.chinaStage_received,
        l10n.chinaStage_packed,
        l10n.chinaStage_readyToShip,
      ],
    );
  }
}
