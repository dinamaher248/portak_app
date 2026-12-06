import 'package:flutter/widgets.dart';

import '../../core/app/app.dart';
import 'drivers_config.dart';

/// Placeholder home of the Drivers app until its features are migrated.
class DriversShell extends StatelessWidget {
  const DriversShell({super.key});

  @override
  Widget build(BuildContext context) =>
      const PlaceholderPage(config: driversConfig);
}
