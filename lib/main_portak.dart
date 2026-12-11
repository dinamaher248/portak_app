import 'apps/portak/portak_config.dart';
import 'apps/portak/portak_routes.dart';
import 'core/app/app.dart';

Future<void> main() => bootstrapApp(portakConfig, routes: portakRoutes());
