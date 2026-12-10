import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/portak/shipment_request/domain/shipment_request.dart';
import 'package:portak_app/apps/portak/shipment_request/domain/shipment_rules.dart';

const _complete = ShipmentRequest(
  direction: ShipmentDirection.inbound,
  path: ShipmentPath.path1,
  serviceIds: ['storage'],
  origin: 'Shanghai',
  destination: 'Port Sudan',
  goods: 'Spare parts',
  documents: ['policy.pdf'],
);

void main() {
  test('a complete request has no incomplete step', () {
    expect(ShipmentRules.firstIncompleteStep(_complete), isNull);
  });

  test('each step reports its own first problem', () {
    const empty = ShipmentRequest();
    expect(ShipmentRules.validate(0, empty), ShipmentError.noDirection);
    expect(
      ShipmentRules.validate(1, empty.copyWith(direction: ShipmentDirection.inbound)),
      ShipmentError.noPath,
    );
    expect(ShipmentRules.validate(2, empty), ShipmentError.noServices);
    expect(ShipmentRules.validate(3, empty), ShipmentError.missingOrigin);
    expect(
      ShipmentRules.validate(3, empty.copyWith(origin: 'a')),
      ShipmentError.missingDestination,
    );
    expect(
      ShipmentRules.validate(3, empty.copyWith(origin: 'a', destination: 'b')),
      ShipmentError.missingGoods,
    );
    expect(ShipmentRules.validate(4, empty), ShipmentError.noDocuments);
    expect(ShipmentRules.validate(5, empty), isNull);
  });

  test('an export needs no path', () {
    final export = _complete.copyWith(
      direction: ShipmentDirection.outbound,
      clearPath: true,
    );
    expect(ShipmentRules.validate(ShipmentRules.pathStep, export), isNull);
    expect(ShipmentRules.firstIncompleteStep(export), isNull);
  });

  group('factory and invoice (OPEN rule, sample catalog)', () {
    final path3 = _complete.copyWith(
      path: ShipmentPath.path3,
      serviceIds: ['customsClearance'],
    );

    test('required on Path 3 with a service that needs them', () {
      expect(ShipmentRules.needsFactoryAndInvoice(path3), isTrue);
      expect(ShipmentRules.validate(3, path3), ShipmentError.missingFactory);
      expect(
        ShipmentRules.validate(3, path3.copyWith(factoryName: 'F')),
        ShipmentError.missingInvoice,
      );
      expect(
        ShipmentRules.validate(
          3,
          path3.copyWith(factoryName: 'F', invoiceNumber: '1'),
        ),
        isNull,
      );
    });

    test('not required on other paths or other services', () {
      expect(
        ShipmentRules.needsFactoryAndInvoice(
          path3.copyWith(path: ShipmentPath.path2),
        ),
        isFalse,
      );
      expect(
        ShipmentRules.needsFactoryAndInvoice(
          path3.copyWith(serviceIds: ['storage']),
        ),
        isFalse,
      );
    });
  });
}
