import 'dart:io';
import 'dart:ui' show Color;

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

  test('the broker app is named and releasable like the other apps', () {
    expect(brokerConfig.releasable, isTrue);
    expect(portakConfig.releasable, isTrue);
    expect(driversConfig.releasable, isTrue);
  });

  test('configs with equal values are equal', () {
    expect(
      const AppConfig(
        kind: AppKind.portal,
        code: 'portal',
        branding: AppBranding(
          logoAsset: 'assets/images/portak_logo.png',
          splashBackground: Color(0xFF041435),
        ),
      ),
      portalConfig,
    );
  });

  test('each app has its own logo and the three apps do not share one', () {
    final apps = [portakConfig, driversConfig, brokerConfig];
    expect(apps.map((c) => c.branding.logoAsset).toSet().length, 3);
    expect(
      apps.map((c) => c.branding.logoAsset),
      [
        'assets/apps/portak/icon.png',
        'assets/apps/drivers/icon.png',
        'assets/apps/broker/icon.png',
      ],
    );
  });

  test('app artwork is not the role icon set', () {
    for (final c in configs) {
      expect(c.branding.logoAsset.startsWith('assets/icons/'), isFalse);
    }
  });

  test('only the unnamed broker app has unapproved artwork', () {
    expect(brokerConfig.branding.approved, isFalse);
    expect(portakConfig.branding.approved, isTrue);
    expect(driversConfig.branding.approved, isTrue);
    expect(portalConfig.branding.approved, isTrue);
  });

  test('every logo file exists and the 2048 px originals are kept', () {
    for (final c in configs) {
      expect(File(c.branding.logoAsset).existsSync(), isTrue,
          reason: c.branding.logoAsset);
    }
    for (final name in ['portak', 'drivers', 'broker']) {
      expect(File('design/app_icons/${name}_2048.png').existsSync(), isTrue,
          reason: name);
    }
    for (final role in ['client', 'driver', 'broker']) {
      expect(File('assets/icons/portak_$role.png').existsSync(), isTrue,
          reason: role);
    }
  });
}
