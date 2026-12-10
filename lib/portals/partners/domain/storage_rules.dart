import 'partner_jobs.dart';

/// SAMPLE rules for storage partners. Unconfirmed by the client: storage
/// providers are independent partners, not Portak warehouses. Stages, the
/// right to decline and the seed requests are placeholders.
enum StorageStage { requested, accepted, stored, released }

class StorageRules {
  const StorageRules._();

  static const bool canDecline = true;

  static const List<PartnerJob> sampleJobs = [
    PartnerJob(id: 'store-1', reference: 'ST-SAMPLE-1', stage: 0),
    PartnerJob(id: 'store-2', reference: 'ST-SAMPLE-2', stage: 2),
  ];
}
