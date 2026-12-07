import 'package:flutter/widgets.dart';

import '../../shared/auth/auth.dart';
import 'broker_config.dart';

/// First screen of the broker build: mock sign-in, then the starting screen until
/// its features are built.
class BrokerShell extends StatelessWidget {
  const BrokerShell({super.key});

  @override
  Widget build(BuildContext context) {
    return SignInGate(
      config: brokerConfig,
      repositoryFactory: MockAuthRepository.new,
      signedInBuilder: (context, session) =>
          SignedInPlaceholder(config: brokerConfig, session: session),
    );
  }
}
