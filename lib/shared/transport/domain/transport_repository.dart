import 'transport_task.dart';
import 'price.dart';

enum TransportError { deadlinePassed, notAllowed, failed }

class TransportException implements Exception {
  const TransportException(this.error);

  final TransportError error;
}

/// What a driver answers to a task addressed to them.
sealed class DriverResponse {
  const DriverResponse();
}

class AcceptTask extends DriverResponse {
  const AcceptTask();
}

class RejectTask extends DriverResponse {
  const RejectTask();
}

class CounterPrice extends DriverResponse {
  const CounterPrice(this.price);

  final Price price;
}

/// Office offers, company and driver answers. Every method throws
/// [TransportException] when the action is not allowed in the task's state.
///
/// Offers are one at a time and targeted: there is no list of open tasks for
/// drivers to browse and no bidding.
abstract interface class TransportRepository {
  Future<List<TransportTask>> tasks();

  /// Companies, independent drivers and company drivers.
  Future<List<TransportParty>> parties();

  /// How long a company has to assign a driver after accepting. OPEN: the
  /// default is the user's proposal, not a client decision.
  Future<Duration> assignmentDeadline();

  /// Admin only.
  Future<void> setAssignmentDeadline(Duration deadline);

  // Office.

  /// Offers a queued task to a company or an independent driver.
  Future<void> offer(String taskId, {required String partyId});

  Future<void> acceptCounter(String taskId);

  /// Changes the price and offers it again to the same driver.
  Future<void> modifyPrice(String taskId, {required Price price});

  /// Declines the counter price and puts the task back in the queue.
  Future<void> declineCounter(String taskId);

  // Company.

  /// The company's answer; accepting is final, and there is no counter price.
  Future<void> companyRespond(
    String taskId, {
    required String companyId,
    required bool accept,
  });

  Future<void> assignDriver(
    String taskId, {
    required String companyId,
    required String driverId,
  });

  // Driver.

  Future<void> driverRespond(
    String taskId, {
    required String driverId,
    required DriverResponse response,
  });
}
