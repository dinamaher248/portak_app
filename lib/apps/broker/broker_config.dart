import 'package:flutter/painting.dart';

import '../../core/app/app.dart';

/// Identity of the broker / customs build. "Portak Broker" and
/// `com.portak.broker` were confirmed as the official name and ID by the
/// project owner on 7 Dec 2026, so the build is releasable. The artwork is
/// still the icon supplied from Figma and stays marked unapproved until the
/// owner approves it as final.
const AppConfig brokerConfig = AppConfig(
  kind: AppKind.broker,
  code: 'broker',
  branding: AppBranding(
    logoAsset: 'assets/apps/broker/icon.png',
    splashBackground: Color(0xFF12BFE6),
    approved: false,
  ),
);
