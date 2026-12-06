import 'apps/broker/broker_config.dart';
import 'apps/broker/broker_shell.dart';
import 'core/app/app.dart';

Future<void> main() => bootstrapApp(brokerConfig, home: const BrokerShell());
