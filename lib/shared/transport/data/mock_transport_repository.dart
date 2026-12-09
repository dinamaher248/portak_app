import '../domain/price.dart';
import '../domain/transport_repository.dart';
import '../domain/transport_task.dart';

/// In-memory transport tasks with made-up parties. A separate build has its
/// own copy, so changes in one build do not show in another until the API
/// exists.
class MockTransportRepository implements TransportRepository {
  MockTransportRepository({
    this.latency = const Duration(milliseconds: 200),
    DateTime Function()? clock,
  }) : _clock = clock ?? DateTime.now {
    final now = _clock();
    for (final t in [
      const TransportTask(
        id: 'task-1',
        reference: 'TASK-1001',
        origin: 'Port Sudan',
        destination: 'Khartoum',
        price: Price(120000),
        status: TaskStatus.reassignmentQueue,
      ),
      const TransportTask(
        id: 'task-2',
        reference: 'TASK-1002',
        origin: 'Port Sudan',
        destination: 'Kassala',
        price: Price(90000),
        status: TaskStatus.offered,
        assigneeId: companyId,
      ),
      const TransportTask(
        id: 'task-3',
        reference: 'TASK-1003',
        origin: 'Port Sudan',
        destination: 'Atbara',
        price: Price(60000),
        status: TaskStatus.offered,
        assigneeId: independentDriverId,
        driverId: independentDriverId,
      ),
      TransportTask(
        id: 'task-4',
        reference: 'TASK-1004',
        origin: 'Port Sudan',
        destination: 'Wad Madani',
        price: const Price(150000),
        status: TaskStatus.companyAccepted,
        assigneeId: companyId,
        assignDeadline: now.add(const Duration(minutes: 20)),
      ),
      const TransportTask(
        id: 'task-5',
        reference: 'TASK-1005',
        origin: 'Port Sudan',
        destination: 'Gedaref',
        price: Price(80000),
        status: TaskStatus.driverAssigned,
        assigneeId: companyId,
        driverId: companyDriverId,
      ),
      const TransportTask(
        id: 'task-6',
        reference: 'TASK-1006',
        origin: 'Port Sudan',
        destination: 'Sennar',
        price: Price(100000),
        status: TaskStatus.counterPending,
        assigneeId: otherIndependentDriverId,
        driverId: otherIndependentDriverId,
        counterPrice: Price(125000),
      ),
    ]) {
      _tasks[t.id] = t;
    }
  }

  /// Ids shared with the sample sign-in accounts.
  static const String companyId = 'demo-transport';
  static const String independentDriverId = 'demo-driver';
  static const String companyDriverId = 'demo-company-driver';
  static const String otherIndependentDriverId = 'sample-driver-2';

  final Duration latency;
  final DateTime Function() _clock;
  final Map<String, TransportTask> _tasks = {};

  // OPEN (SAMPLE): the client has not confirmed a deadline; 30 minutes is a
  // proposal. Admin changes it in the office screen.
  Duration _deadline = const Duration(minutes: 30);

  static const List<TransportParty> _parties = [
    TransportParty(
      id: companyId,
      name: 'Demo transport company',
      kind: PartyKind.company,
    ),
    TransportParty(
      id: independentDriverId,
      name: 'Demo driver',
      kind: PartyKind.independentDriver,
    ),
    TransportParty(
      id: otherIndependentDriverId,
      name: 'Sample driver 2',
      kind: PartyKind.independentDriver,
    ),
    TransportParty(
      id: companyDriverId,
      name: 'Demo company driver',
      kind: PartyKind.companyDriver,
      companyId: companyId,
    ),
    TransportParty(
      id: 'sample-company-driver-2',
      name: 'Sample company driver 2',
      kind: PartyKind.companyDriver,
      companyId: companyId,
    ),
  ];

  Future<void> _wait() => Future<void>.delayed(latency);

  /// A task whose assignment deadline passed goes back to the queue.
  void _expire() {
    final now = _clock();
    for (final t in _tasks.values.toList()) {
      final deadline = t.assignDeadline;
      if (t.status == TaskStatus.companyAccepted &&
          deadline != null &&
          now.isAfter(deadline)) {
        _tasks[t.id] = t.copyWith(
          status: TaskStatus.reassignmentQueue,
          clearAssignee: true,
          clearDriver: true,
          clearDeadline: true,
        );
      }
    }
  }

  TransportTask _get(String id) {
    final t = _tasks[id];
    if (t == null) throw const TransportException(TransportError.failed);
    return t;
  }

  Never _notAllowed() =>
      throw const TransportException(TransportError.notAllowed);

  @override
  Future<List<TransportTask>> tasks() async {
    await _wait();
    _expire();
    return _tasks.values.toList();
  }

  @override
  Future<List<TransportParty>> parties() async {
    await _wait();
    return _parties;
  }

  @override
  Future<Duration> assignmentDeadline() async {
    await _wait();
    return _deadline;
  }

  @override
  Future<void> setAssignmentDeadline(Duration deadline) async {
    await _wait();
    if (deadline.inMinutes < 1) _notAllowed();
    _deadline = deadline;
  }

  @override
  Future<void> offer(String taskId, {required String partyId}) async {
    await _wait();
    _expire();
    final t = _get(taskId);
    final party = _parties.where((p) => p.id == partyId).firstOrNull;
    if (t.status != TaskStatus.reassignmentQueue ||
        party == null ||
        !party.canReceiveOffer) {
      _notAllowed();
    }
    _tasks[taskId] = t.copyWith(
      status: TaskStatus.offered,
      assigneeId: partyId,
      driverId: party.kind == PartyKind.independentDriver ? partyId : null,
      clearDriver: party.kind != PartyKind.independentDriver,
      clearCounter: true,
    );
  }

  @override
  Future<void> acceptCounter(String taskId) async {
    await _wait();
    final t = _get(taskId);
    if (t.status != TaskStatus.counterPending || t.counterPrice == null) {
      _notAllowed();
    }
    _tasks[taskId] = t.copyWith(
      status: TaskStatus.accepted,
      price: t.counterPrice,
      clearCounter: true,
    );
  }

  @override
  Future<void> modifyPrice(String taskId, {required Price price}) async {
    await _wait();
    final t = _get(taskId);
    if (t.status != TaskStatus.counterPending) _notAllowed();
    // Back to the same driver, who answers again.
    final toCompanyDriver = t.assigneeId != t.driverId;
    _tasks[taskId] = t.copyWith(
      price: price,
      status:
          toCompanyDriver ? TaskStatus.driverAssigned : TaskStatus.offered,
      clearCounter: true,
    );
  }

  @override
  Future<void> declineCounter(String taskId) async {
    await _wait();
    final t = _get(taskId);
    if (t.status != TaskStatus.counterPending) _notAllowed();
    _tasks[taskId] = t.copyWith(
      status: TaskStatus.reassignmentQueue,
      clearAssignee: true,
      clearDriver: true,
      clearCounter: true,
    );
  }

  @override
  Future<void> companyRespond(
    String taskId, {
    required String companyId,
    required bool accept,
  }) async {
    await _wait();
    _expire();
    final t = _get(taskId);
    final party = _parties.where((p) => p.id == companyId).firstOrNull;
    if (t.status != TaskStatus.offered ||
        t.assigneeId != companyId ||
        party?.kind != PartyKind.company) {
      _notAllowed();
    }
    _tasks[taskId] = accept
        ? t.copyWith(
            status: TaskStatus.companyAccepted,
            assignDeadline: _clock().add(_deadline),
          )
        : t.copyWith(
            status: TaskStatus.reassignmentQueue,
            clearAssignee: true,
            clearDriver: true,
          );
  }

  @override
  Future<void> assignDriver(
    String taskId, {
    required String companyId,
    required String driverId,
  }) async {
    await _wait();
    _expire();
    final t = _get(taskId);
    if (t.status == TaskStatus.reassignmentQueue && t.assigneeId == null) {
      // The deadline passed and the task went back to the office.
      throw const TransportException(TransportError.deadlinePassed);
    }
    final driver = _parties.where((p) => p.id == driverId).firstOrNull;
    if (t.status != TaskStatus.companyAccepted ||
        t.assigneeId != companyId ||
        driver?.companyId != companyId) {
      _notAllowed();
    }
    _tasks[taskId] = t.copyWith(
      status: TaskStatus.driverAssigned,
      driverId: driverId,
    );
  }

  @override
  Future<void> driverRespond(
    String taskId, {
    required String driverId,
    required DriverResponse response,
  }) async {
    await _wait();
    final t = _get(taskId);
    if (!t.awaitsDriver(driverId)) _notAllowed();
    final independent = t.assigneeId == driverId;
    switch (response) {
      case AcceptTask():
        _tasks[taskId] = t.copyWith(status: TaskStatus.accepted);
      case RejectTask():
        _tasks[taskId] = independent
            ? t.copyWith(
                status: TaskStatus.reassignmentQueue,
                clearAssignee: true,
                clearDriver: true,
              )
            // A company driver said no: the company picks another driver.
            // OPEN: how many times, and by when.
            : t.copyWith(
                status: TaskStatus.companyAccepted,
                clearDriver: true,
                assignDeadline: t.assignDeadline ?? _clock().add(_deadline),
              );
      case CounterPrice(:final price):
        _tasks[taskId] = t.copyWith(
          status: TaskStatus.counterPending,
          counterPrice: price,
        );
    }
  }
}
