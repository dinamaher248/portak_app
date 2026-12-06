import 'package:flutter/widgets.dart';

import '../../core/app/app.dart';
import 'portak_config.dart';

/// Placeholder home of the Portak app until its features are migrated.
class PortakShell extends StatelessWidget {
  const PortakShell({super.key});

  @override
  Widget build(BuildContext context) =>
      const PlaceholderPage(config: portakConfig);
}
