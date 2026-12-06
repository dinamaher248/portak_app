import '../../core/app/app.dart';

/// Identity of the web-only build for the Admin Dashboard and partner
/// portals. It is not a mobile app and has no launcher artwork.
const AppConfig portalConfig = AppConfig(
  kind: AppKind.portal,
  code: 'portal',
);
