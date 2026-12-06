import 'apps/portak/portak_config.dart';
import 'apps/portak/portak_shell.dart';
import 'core/app/app.dart';

Future<void> main() => bootstrapApp(portakConfig, home: const PortakShell());
