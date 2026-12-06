import 'package:flutter/widgets.dart';

import '../../core/app/app.dart';
import 'broker_config.dart';

/// Placeholder home of the Broker app until its features are migrated.
class BrokerShell extends StatelessWidget {
  const BrokerShell({super.key});

  @override
  Widget build(BuildContext context) =>
      const PlaceholderPage(config: brokerConfig);
}
