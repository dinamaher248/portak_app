import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/apps/broker/broker_config.dart';
import 'package:portak_app/apps/drivers/drivers_config.dart';
import 'package:portak_app/apps/portak/portak_config.dart';
import 'package:portak_app/core/app/app.dart';
import 'package:portak_app/portals/shell/portal_config.dart';

/// Checks that the native and web build files agree with the Dart configs.
/// These are file checks only: they do not build Android, iOS or web.

const _flavors = {
  'legacy': ('com.example.portak_app', 'portak'),
  'portak': ('com.portak.app', 'Portak'),
  'drivers': ('com.portak.drivers', 'Portak Drivers'),
  'broker': ('com.portak.broker', 'Portak Broker'),
};

(int, int) _pngSize(String path) {
  final bytes = File(path).readAsBytesSync();
  final data = ByteData.sublistView(Uint8List.fromList(bytes));
  return (data.getUint32(16), data.getUint32(20));
}

String _hex(AppConfig config) {
  final rgb = config.branding.splashBackground.toARGB32() & 0xFFFFFF;
  return '#${rgb.toRadixString(16).padLeft(6, '0').toUpperCase()}';
}

void main() {
  final gradle = File('android/app/build.gradle.kts').readAsStringSync();

  group('android flavors', () {
    for (final f in _flavors.entries) {
      test('${f.key} has its application ID and name', () {
        final (id, label) = f.value;
        final block = RegExp(
          'create\\("${f.key}"\\) \\{([^}]*)\\}',
        ).firstMatch(gradle);
        expect(block, isNotNull, reason: 'flavor ${f.key} missing');
        expect(block!.group(1), contains('applicationId = "$id"'));
        expect(block.group(1), contains('"app_name", "$label"'));
      });
    }

    test('application IDs are unique', () {
      final ids = _flavors.values.map((v) => v.$1).toSet();
      expect(ids.length, _flavors.length);
    });

    test('the manifest takes its label from the flavor', () {
      final manifest =
          File('android/app/src/main/AndroidManifest.xml').readAsStringSync();
      expect(manifest, contains('android:label="@string/app_name"'));
    });

    test('each app flavor has launcher icons at five sizes', () {
      const sizes = {
        'mdpi': 48,
        'hdpi': 72,
        'xhdpi': 96,
        'xxhdpi': 144,
        'xxxhdpi': 192,
      };
      for (final flavor in ['portak', 'drivers', 'broker']) {
        for (final d in sizes.entries) {
          final path =
              'android/app/src/$flavor/res/mipmap-${d.key}/ic_launcher.png';
          expect(File(path).existsSync(), isTrue, reason: path);
          expect(_pngSize(path), (d.value, d.value), reason: path);
        }
      }
    });

    test('the legacy entry point and its icons are untouched', () {
      expect(File('lib/main.dart').existsSync(), isTrue);
      expect(
        File('android/app/src/main/res/mipmap-hdpi/ic_launcher.png')
            .existsSync(),
        isTrue,
      );
    });
  });

  group('web targets', () {
    final english = jsonDecode(
      File('lib/core/l10n/arb/app_en.arb').readAsStringSync(),
    ) as Map<String, dynamic>;

    final targets = <String, (AppConfig, String)>{
      'portak': (portakConfig, english['appName'] as String),
      'drivers': (driversConfig, english['appNameDrivers'] as String),
      'broker': (brokerConfig, english['appNameBroker'] as String),
      'portal': (portalConfig, english['appNamePortal'] as String),
    };

    for (final t in targets.entries) {
      final (config, name) = t.value;
      final base = 'web_targets/${t.key}';

      test('${t.key} manifest matches the app config and English name', () {
        final manifest = jsonDecode(
          File('$base/manifest.json').readAsStringSync(),
        ) as Map<String, dynamic>;
        expect(manifest['name'], name);
        expect(manifest['short_name'], name);
        expect(manifest['theme_color'], _hex(config));
        expect(manifest['background_color'], _hex(config));
      });

      test('${t.key} icons listed in the manifest exist at the right size',
          () {
        final manifest = jsonDecode(
          File('$base/manifest.json').readAsStringSync(),
        ) as Map<String, dynamic>;
        final icons = manifest['icons'] as List<dynamic>;
        expect(icons.length, 4);
        for (final icon in icons) {
          final map = icon as Map<String, dynamic>;
          final path = '$base/${map['src']}';
          final side = int.parse((map['sizes'] as String).split('x').first);
          expect(File(path).existsSync(), isTrue, reason: path);
          expect(_pngSize(path), (side, side), reason: path);
        }
        expect(File('$base/favicon.png').existsSync(), isTrue);
      });
    }

    test('the broker name is the same in Arabic and English', () {
      final arabic = jsonDecode(
        File('lib/core/l10n/arb/app_ar.arb').readAsStringSync(),
      ) as Map<String, dynamic>;
      expect(arabic['appNameBroker'], 'Portak Broker');
      expect(english['appNameBroker'], 'Portak Broker');
    });

    test('the broker app is releasable under the confirmed name', () {
      expect(brokerConfig.releasable, isTrue);
    });

    test('build scripts exist for every web target', () {
      expect(File('tool/build_web.sh').existsSync(), isTrue);
      expect(File('tool/build_web.ps1').existsSync(), isTrue);
      final sh = File('tool/build_web.sh').readAsStringSync();
      final ps = File('tool/build_web.ps1').readAsStringSync();
      for (final key in targets.keys) {
        expect(sh, contains('$key)'));
        expect(ps, contains(key));
      }
    });
  });
}
