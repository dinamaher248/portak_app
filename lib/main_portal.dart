import 'core/app/app.dart';
import 'portals/shell/portal_config.dart';
import 'portals/shell/portal_routes.dart';

Future<void> main() => bootstrapApp(portalConfig, routes: portalRoutes());
