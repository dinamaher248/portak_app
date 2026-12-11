import 'apps/broker/broker_config.dart';
import 'apps/broker/broker_routes.dart';
import 'core/app/app.dart';

Future<void> main() => bootstrapApp(brokerConfig, routes: brokerRoutes());
