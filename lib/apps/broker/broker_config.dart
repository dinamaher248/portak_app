import 'package:flutter/painting.dart';

import '../../core/app/app.dart';

/// Identity of the broker / customs build. "Portak Broker" and
/// `com.portak.broker` are working values set by the project owner on 7 Dec
/// 2026, not a client-confirmed public name. `releasable` stays false and the
/// artwork is the development icon supplied from Figma, not a final identity,
/// until the client approves the name.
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
