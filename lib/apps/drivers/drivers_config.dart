import 'package:flutter/painting.dart';

import '../../core/app/app.dart';

/// Identity of the drivers app, "Portak Drivers".
const AppConfig driversConfig = AppConfig(
  kind: AppKind.drivers,
  code: 'drivers',
  branding: AppBranding(
    logoAsset: 'assets/apps/drivers/icon.png',
    splashBackground: Color(0xFFEEF8FB),
  ),
);
