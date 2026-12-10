import 'partner_jobs.dart';

/// SAMPLE rules for the China partner. Unconfirmed by the client: the stages
/// and the seed requests are placeholders. The portal covers Import Path 1
/// only.
enum ChinaStage { received, packed, readyToShip }

class ChinaRules {
  const ChinaRules._();

  static const bool canDecline = false;

  static const List<PartnerJob> sampleJobs = [
    PartnerJob(id: 'china-1', reference: 'CN-SAMPLE-1', stage: 0),
    PartnerJob(id: 'china-2', reference: 'CN-SAMPLE-2', stage: 1),
  ];
}
