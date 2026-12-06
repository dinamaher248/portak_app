import 'apps/drivers/drivers_config.dart';
import 'apps/drivers/drivers_shell.dart';
import 'core/app/app.dart';

Future<void> main() => bootstrapApp(driversConfig, home: const DriversShell());
