import 'package:equatable/equatable.dart';

/// A request a partner works through, stage by stage. Stages are numbered
/// from 0; what each stage means is defined per portal in its rules file.
class PartnerJob extends Equatable {
  const PartnerJob({
    required this.id,
    required this.reference,
    required this.stage,
    this.declined = false,
  });

  final String id;
  final String reference;
  final int stage;
  final bool declined;

  PartnerJob copyWith({int? stage, bool? declined}) => PartnerJob(
        id: id,
        reference: reference,
        stage: stage ?? this.stage,
        declined: declined ?? this.declined,
      );

  @override
  List<Object?> get props => [id, reference, stage, declined];
}

enum PartnerError { notAllowed, failed }

class PartnerException implements Exception {
  const PartnerException(this.error);

  final PartnerError error;
}

abstract interface class PartnerJobsRepository {
  Future<List<PartnerJob>> jobs();

  /// One stage forward. Refused after the last stage or once declined.
  Future<void> advance(String id);

  /// Only allowed on the first stage, and only where the portal allows it.
  Future<void> decline(String id);
}
