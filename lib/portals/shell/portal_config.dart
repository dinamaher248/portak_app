import 'package:flutter/painting.dart';

import '../../core/app/app.dart';

/// Identity of the web-only build for the Admin Dashboard and partner
/// portals. It is not a mobile app and has no launcher icon; it shows the
/// existing Portak logo.
const AppConfig portalConfig = AppConfig(
  kind: AppKind.portal,
  code: 'portal',
  branding: AppBranding(
    logoAsset: 'assets/images/portak_logo.png',
    splashBackground: Color(0xFF041435),
  ),
);
