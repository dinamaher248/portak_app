import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/widgets/role_icon.dart';

void main() {
  test('every role icon file exists', () {
    for (final brand in AppBrand.values) {
      expect(File(brand.asset).existsSync(), isTrue, reason: brand.asset);
    }
  });
}
