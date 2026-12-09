import '../../../core/l10n/l10n.dart';
import '../domain/transport_repository.dart';
import '../domain/transport_task.dart';

extension TransportLabels on AppLocalizations {
  String taskStatusLabel(TaskStatus s) {
    switch (s) {
      case TaskStatus.offered:
        return trStatusOffered;
      case TaskStatus.companyAccepted:
        return trStatusCompanyAccepted;
      case TaskStatus.driverAssigned:
        return trStatusDriverAssigned;
      case TaskStatus.counterPending:
        return trStatusCounterPending;
      case TaskStatus.accepted:
        return trStatusAccepted;
      case TaskStatus.reassignmentQueue:
        return trStatusQueue;
    }
  }

  String transportErrorLabel(TransportError e) {
    switch (e) {
      case TransportError.deadlinePassed:
        return trErrDeadlinePassed;
      case TransportError.notAllowed:
        return trErrNotAllowed;
      case TransportError.failed:
        return trErrFailed;
    }
  }

  String partyKindLabel(PartyKind k) =>
      k == PartyKind.company ? offKindCompany : offKindIndependent;
}
