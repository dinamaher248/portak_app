import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/shared/transport/data/mock_transport_repository.dart';
import 'package:portak_app/shared/transport/domain/price.dart';
import 'package:portak_app/shared/transport/domain/transport_repository.dart';
import 'package:portak_app/shared/transport/domain/transport_task.dart';

const _company = MockTransportRepository.companyId;
const _independent = MockTransportRepository.independentDriverId;
const _companyDriver = MockTransportRepository.companyDriverId;

DateTime _now = DateTime(2026, 12, 9, 10);

MockTransportRepository _repo() =>
    MockTransportRepository(latency: Duration.zero, clock: () => _now);

Future<TransportTask> _task(MockTransportRepository r, String id) async =>
    (await r.tasks()).firstWhere((t) => t.id == id);

Future<TransportError?> _errorOf(Future<void> Function() action) async {
  try {
    await action();
  } on TransportException catch (e) {
    return e.error;
  }
  return null;
}

void main() {
  setUp(() => _now = DateTime(2026, 12, 9, 10));

  group('price', () {
    test('parses amounts', () {
      expect(Price.tryParse('120'), const Price(12000));
      expect(Price.tryParse('120.5'), const Price(12050));
      expect(Price.tryParse('١٢٥.٧٥'), const Price(12575));
      expect(Price.tryParse('1,5'), const Price(150));
    });
    test('rejects bad amounts', () {
      for (final bad in ['', '0', '0.00', '-5', 'abc', '1.234', '1.2.3']) {
        expect(Price.tryParse(bad), isNull, reason: bad);
      }
    });
    test('formats', () => expect(const Price(120005).display, '1200.05 USD'));
  });

  group('office offers', () {
    test('a queued task is offered to a company', () async {
      final r = _repo();
      await r.offer('task-1', partyId: _company);
      final t = await _task(r, 'task-1');
      expect(t.status, TaskStatus.offered);
      expect(t.assigneeId, _company);
      expect(t.driverId, isNull);
    });

    test('an offer to an independent driver names that driver', () async {
      final r = _repo();
      await r.offer('task-1', partyId: _independent);
      final t = await _task(r, 'task-1');
      expect(t.driverId, _independent);
      expect(t.awaitsDriver(_independent), isTrue);
    });

    test('a company driver cannot be offered a task directly', () async {
      final r = _repo();
      expect(
        await _errorOf(() => r.offer('task-1', partyId: _companyDriver)),
        TransportError.notAllowed,
      );
    });

    test('only a queued task can be offered', () async {
      final r = _repo();
      expect(
        await _errorOf(() => r.offer('task-2', partyId: _company)),
        TransportError.notAllowed,
      );
    });
  });

  group('company', () {
    test('accepting is final and starts the assignment deadline', () async {
      final r = _repo();
      await r.companyRespond('task-2', companyId: _company, accept: true);
      final t = await _task(r, 'task-2');
      expect(t.status, TaskStatus.companyAccepted);
      expect(t.assignDeadline, _now.add(const Duration(minutes: 30)));
      // It cannot be answered again.
      expect(
        await _errorOf(
          () => r.companyRespond('task-2', companyId: _company, accept: false),
        ),
        TransportError.notAllowed,
      );
    });

    test('rejecting sends the task to the reassignment queue', () async {
      final r = _repo();
      await r.companyRespond('task-2', companyId: _company, accept: false);
      final t = await _task(r, 'task-2');
      expect(t.status, TaskStatus.reassignmentQueue);
      expect(t.assigneeId, isNull);
    });

    test('another company cannot answer this offer', () async {
      final r = _repo();
      expect(
        await _errorOf(
          () => r.companyRespond('task-2', companyId: 'other', accept: true),
        ),
        TransportError.notAllowed,
      );
    });

    test('assigning a driver is not acceptance', () async {
      final r = _repo();
      await r.assignDriver('task-4', companyId: _company, driverId: _companyDriver);
      final t = await _task(r, 'task-4');
      expect(t.status, TaskStatus.driverAssigned);
      expect(t.status, isNot(TaskStatus.accepted));
      expect(t.awaitsDriver(_companyDriver), isTrue);
    });

    test('only the company\'s own drivers can be assigned', () async {
      final r = _repo();
      expect(
        await _errorOf(
          () => r.assignDriver('task-4', companyId: _company, driverId: _independent),
        ),
        TransportError.notAllowed,
      );
    });

    test('after the deadline the task is back with the office', () async {
      final r = _repo();
      _now = _now.add(const Duration(minutes: 21));
      expect(
        await _errorOf(
          () => r.assignDriver('task-4', companyId: _company, driverId: _companyDriver),
        ),
        TransportError.deadlinePassed,
      );
      final t = await _task(r, 'task-4');
      expect(t.status, TaskStatus.reassignmentQueue);
      expect(t.assignDeadline, isNull);
    });

    test('the admin deadline applies to new acceptances', () async {
      final r = _repo();
      await r.setAssignmentDeadline(const Duration(minutes: 10));
      await r.companyRespond('task-2', companyId: _company, accept: true);
      expect((await _task(r, 'task-2')).assignDeadline, _now.add(const Duration(minutes: 10)));
      expect(
        await _errorOf(() => r.setAssignmentDeadline(Duration.zero)),
        TransportError.notAllowed,
      );
    });
  });

  group('drivers', () {
    test('an independent driver accepts', () async {
      final r = _repo();
      await r.driverRespond('task-3', driverId: _independent, response: const AcceptTask());
      expect((await _task(r, 'task-3')).status, TaskStatus.accepted);
    });

    test('an independent driver rejects: the task returns to the office', () async {
      final r = _repo();
      await r.driverRespond('task-3', driverId: _independent, response: const RejectTask());
      final t = await _task(r, 'task-3');
      expect(t.status, TaskStatus.reassignmentQueue);
      expect(t.driverId, isNull);
    });

    test('a company driver rejects: the company picks another driver', () async {
      final r = _repo();
      await r.driverRespond('task-5', driverId: _companyDriver, response: const RejectTask());
      final t = await _task(r, 'task-5');
      expect(t.status, TaskStatus.companyAccepted);
      expect(t.assigneeId, _company);
      expect(t.driverId, isNull);
    });

    test('a counter price waits for the office', () async {
      final r = _repo();
      await r.driverRespond(
        'task-3',
        driverId: _independent,
        response: const CounterPrice(Price(70000)),
      );
      final t = await _task(r, 'task-3');
      expect(t.status, TaskStatus.counterPending);
      expect(t.counterPrice, const Price(70000));
      expect(t.price, const Price(60000));
    });

    test('a driver cannot answer a task that is not theirs', () async {
      final r = _repo();
      expect(
        await _errorOf(
          () => r.driverRespond('task-3', driverId: _companyDriver, response: const AcceptTask()),
        ),
        TransportError.notAllowed,
      );
      // A company offer is not addressed to a driver.
      expect(
        await _errorOf(
          () => r.driverRespond('task-2', driverId: _independent, response: const AcceptTask()),
        ),
        TransportError.notAllowed,
      );
    });
  });

  group('counter price decisions', () {
    test('accepting uses the counter price', () async {
      final r = _repo();
      await r.acceptCounter('task-6');
      final t = await _task(r, 'task-6');
      expect(t.status, TaskStatus.accepted);
      expect(t.price, const Price(125000));
      expect(t.counterPrice, isNull);
    });

    test('modifying offers the new price to the same driver', () async {
      final r = _repo();
      await r.modifyPrice('task-6', price: const Price(110000));
      final t = await _task(r, 'task-6');
      expect(t.status, TaskStatus.offered);
      expect(t.price, const Price(110000));
      expect(t.awaitsDriver(MockTransportRepository.otherIndependentDriverId), isTrue);
    });

    test('declining returns the task to the queue', () async {
      final r = _repo();
      await r.declineCounter('task-6');
      expect((await _task(r, 'task-6')).status, TaskStatus.reassignmentQueue);
    });

    test('there is nothing to decide on a task without a counter', () async {
      final r = _repo();
      expect(await _errorOf(() => r.acceptCounter('task-2')), TransportError.notAllowed);
    });
  });
}
