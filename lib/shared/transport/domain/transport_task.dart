import 'package:equatable/equatable.dart';

import 'price.dart';

/// Where a transport task stands. Assignment is not acceptance: a task is
/// only [accepted] when the driver who will drive it said yes.
enum TaskStatus {
  /// Offered to one company or one independent driver; waiting for the answer.
  offered,

  /// The company accepted (final). It must assign a driver before the deadline.
  companyAccepted,

  /// A company driver was assigned; waiting for that driver's answer.
  driverAssigned,

  /// A driver proposed another price; waiting for the office.
  counterPending,

  /// The driver accepted.
  accepted,

  /// Nobody holds it: new, rejected, or the assignment deadline passed.
  /// Office staff offer it again.
  reassignmentQueue,
}

enum PartyKind { company, independentDriver, companyDriver }

/// A company, an independent driver, or a driver who belongs to a company.
class TransportParty extends Equatable {
  const TransportParty({
    required this.id,
    required this.name,
    required this.kind,
    this.companyId,
  });

  final String id;
  final String name;
  final PartyKind kind;

  /// Set for [PartyKind.companyDriver].
  final String? companyId;

  /// The office offers tasks to companies and independent drivers only.
  bool get canReceiveOffer => kind != PartyKind.companyDriver;

  @override
  List<Object?> get props => [id, name, kind, companyId];
}

class TransportTask extends Equatable {
  const TransportTask({
    required this.id,
    required this.reference,
    required this.origin,
    required this.destination,
    required this.price,
    required this.status,
    this.assigneeId,
    this.driverId,
    this.counterPrice,
    this.assignDeadline,
  });

  final String id;
  final String reference;
  final String origin;
  final String destination;

  /// The price currently offered.
  final Price price;
  final TaskStatus status;

  /// The company or independent driver the office offered it to.
  final String? assigneeId;

  /// The driver who will drive it: the independent driver themself, or the
  /// company driver the company assigned.
  final String? driverId;
  final Price? counterPrice;

  /// Set while [status] is [TaskStatus.companyAccepted].
  final DateTime? assignDeadline;

  TransportTask copyWith({
    Price? price,
    TaskStatus? status,
    String? assigneeId,
    String? driverId,
    Price? counterPrice,
    DateTime? assignDeadline,
    bool clearAssignee = false,
    bool clearDriver = false,
    bool clearCounter = false,
    bool clearDeadline = false,
  }) {
    return TransportTask(
      id: id,
      reference: reference,
      origin: origin,
      destination: destination,
      price: price ?? this.price,
      status: status ?? this.status,
      assigneeId: clearAssignee ? null : (assigneeId ?? this.assigneeId),
      driverId: clearDriver ? null : (driverId ?? this.driverId),
      counterPrice: clearCounter ? null : (counterPrice ?? this.counterPrice),
      assignDeadline:
          clearDeadline ? null : (assignDeadline ?? this.assignDeadline),
    );
  }

  /// The driver [id] has to answer this task now.
  bool awaitsDriver(String id) =>
      (status == TaskStatus.offered && driverId == id) ||
      (status == TaskStatus.driverAssigned && driverId == id);

  /// Tasks the driver [id] is part of.
  bool involvesDriver(String id) =>
      driverId == id &&
      (status == TaskStatus.offered ||
          status == TaskStatus.driverAssigned ||
          status == TaskStatus.counterPending ||
          status == TaskStatus.accepted);

  @override
  List<Object?> get props => [
        id,
        reference,
        origin,
        destination,
        price,
        status,
        assigneeId,
        driverId,
        counterPrice,
        assignDeadline,
      ];
}
