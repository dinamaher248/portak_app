import 'core/app/app.dart';
import 'portals/shell/portal_config.dart';
import 'portals/shell/portal_shell.dart';

Future<void> main() => bootstrapApp(portalConfig, home: const PortalShell());
