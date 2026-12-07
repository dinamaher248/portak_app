import 'package:flutter/widgets.dart';

import '../../shared/auth/auth.dart';
import 'drivers_config.dart';

/// First screen of the drivers build: mock sign-in, then the starting screen until
/// its features are built.
class DriversShell extends StatelessWidget {
  const DriversShell({super.key});

  @override
  Widget build(BuildContext context) {
    return SignInGate(
      config: driversConfig,
      repositoryFactory: MockAuthRepository.new,
      signedInBuilder: (context, session) =>
          SignedInPlaceholder(config: driversConfig, session: session),
    );
  }
}
