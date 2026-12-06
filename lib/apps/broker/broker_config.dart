import 'package:flutter/painting.dart';

import '../../core/app/app.dart';

/// Identity of the broker / customs build. The client has not named this app,
/// so `broker` is only a code name, the label is neutral and the build is
/// development-only until a public name and final artwork are approved. The
/// artwork below is the development icon supplied from Figma, not a final
/// identity.
const AppConfig brokerConfig = AppConfig(
  kind: AppKind.broker,
  code: 'broker',
  branding: AppBranding(
    logoAsset: 'assets/apps/broker/icon.png',
    splashBackground: Color(0xFF12BFE6),
    approved: false,
  ),
  releasable: false,
);
