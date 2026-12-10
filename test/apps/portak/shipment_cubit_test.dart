import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/shipment_request/data/mock_shipment_repository.dart';
import 'package:portak_app/apps/portak/shipment_request/domain/shipment_request.dart';
import 'package:portak_app/apps/portak/shipment_request/domain/shipment_rules.dart';
import 'package:portak_app/apps/portak/shipment_request/presentation/shipment_cubit.dart';

void main() {
  late MockShipmentRepository repo;
  late ShipmentCubit cubit;

  setUp(() {
    repo = MockShipmentRepository(latency: Duration.zero);
    cubit = ShipmentCubit(repo, MockDocumentPicker());
  });
  tearDown(() => cubit.close());

  void fillAll() {
    cubit
      ..setDirection(ShipmentDirection.inbound)
      ..setPath(ShipmentPath.path1)
      ..toggleService('storage')
      ..setDetails(origin: 'Shanghai', destination: 'Port Sudan', goods: 'Parts');
  }

  test('next is refused with an error until the step is complete', () {
    cubit.next();
    expect(cubit.state.step, 0);
    expect(cubit.state.error, ShipmentError.noDirection);
    cubit.setDirection(ShipmentDirection.outbound);
    expect(cubit.state.error, isNull);
    cubit.next();
    expect(cubit.state.step, 1);
  });

  test('back goes one step and never below the first', () {
    cubit.back();
    expect(cubit.state.step, 0);
    cubit
      ..setDirection(ShipmentDirection.outbound)
      ..next()
      ..back();
    expect(cubit.state.step, 0);
  });

  test('switching to export drops the chosen path', () {
    cubit
      ..setDirection(ShipmentDirection.inbound)
      ..setPath(ShipmentPath.path2)
      ..setDirection(ShipmentDirection.outbound);
    expect(cubit.state.request.path, isNull);
  });

  test('services toggle on and off', () {
    cubit.toggleService('storage');
    expect(cubit.state.request.serviceIds, ['storage']);
    cubit.toggleService('storage');
    expect(cubit.state.request.serviceIds, isEmpty);
  });

  test('documents are added and removed', () async {
    await cubit.addDocument();
    await cubit.addDocument();
    expect(cubit.state.request.documents.length, 2);
    cubit.removeDocument(cubit.state.request.documents.first);
    expect(cubit.state.request.documents.length, 1);
  });

  test('a draft can be saved with nothing filled in, keeping its id', () async {
    await cubit.saveDraft();
    expect(cubit.state.status, ShipmentFormStatus.draftSaved);
    final id = cubit.state.request.id;
    expect(id, isNotNull);
    await cubit.saveDraft();
    expect(cubit.state.request.id, id);
    expect((await repo.drafts()).length, 1);
  });

  test('editing after a save clears the saved note', () async {
    await cubit.saveDraft();
    cubit.setDirection(ShipmentDirection.inbound);
    expect(cubit.state.status, ShipmentFormStatus.editing);
  });

  test('submit of an incomplete request jumps to the first incomplete step',
      () async {
    cubit.setDirection(ShipmentDirection.inbound);
    await cubit.submit();
    expect(cubit.state.status, ShipmentFormStatus.editing);
    expect(cubit.state.step, ShipmentRules.pathStep);
    expect(cubit.state.error, ShipmentError.noPath);
    expect(repo.submitted, isEmpty);
  });

  test('a complete request is submitted and its draft removed', () async {
    fillAll();
    await cubit.addDocument();
    await cubit.saveDraft();
    expect((await repo.drafts()).length, 1);
    await cubit.submit();
    expect(cubit.state.status, ShipmentFormStatus.submitted);
    expect(cubit.state.reference, startsWith('SAMPLE-'));
    expect(await repo.drafts(), isEmpty);
  });

  test('a draft opens with its saved values', () {
    final c = ShipmentCubit(
      repo,
      MockDocumentPicker(),
      draft: const ShipmentRequest(id: 'draft-1', origin: 'X'),
    );
    expect(c.state.request.origin, 'X');
    expect(c.state.step, 0);
    c.close();
  });
}
