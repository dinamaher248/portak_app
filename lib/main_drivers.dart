import 'apps/drivers/drivers_config.dart';
import 'apps/drivers/drivers_routes.dart';
import 'core/app/app.dart';

Future<void> main() => bootstrapApp(driversConfig, routes: driversRoutes());
