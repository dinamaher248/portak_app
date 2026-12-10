import 'package:flutter/painting.dart';

import '../../core/app/app.dart';

/// Identity of the customer app, "Portak".
const AppConfig portakConfig = AppConfig(
  kind: AppKind.portak,
  code: 'portak',
  branding: AppBranding(
    logoAsset: 'assets/apps/portak/icon.png',
    splashBackground: Color(0xFF062451),
  ),
);
