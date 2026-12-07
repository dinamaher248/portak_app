import 'package:flutter/widgets.dart';

import '../../shared/auth/auth.dart';
import 'portak_config.dart';

/// First screen of the portak build: mock sign-in, then the starting screen until
/// its features are built.
class PortakShell extends StatelessWidget {
  const PortakShell({super.key});

  @override
  Widget build(BuildContext context) {
    return SignInGate(
      config: portakConfig,
      repositoryFactory: MockAuthRepository.new,
      signedInBuilder: (context, session) =>
          SignedInPlaceholder(config: portakConfig, session: session),
    );
  }
}
