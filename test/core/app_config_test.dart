import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/broker/broker_config.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/portals/shell/portal_config.dart';

void main() {
  final configs = [portakConfig, driversConfig, brokerConfig, portalConfig];

  test('every build has its own kind and code name', () {
    expect(configs.map((c) => c.kind).toSet().length, 4);
    expect(configs.map((c) => c.code).toSet().length, 4);
    expect(
      configs.map((c) => c.code),
      ['portak', 'drivers', 'broker', 'portal'],
    );
  });

  test('the unnamed broker app is development-only', () {
    expect(brokerConfig.releasable, isFalse);
    expect(portakConfig.releasable, isTrue);
    expect(driversConfig.releasable, isTrue);
  });

  test('configs with equal values are equal', () {
    expect(
      const AppConfig(kind: AppKind.portal, code: 'portal'),
      portalConfig,
    );
  });
}
