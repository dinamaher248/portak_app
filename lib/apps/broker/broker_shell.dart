import 'package:flutter/widgets.dart';

import '../../shared/auth/auth.dart';
import 'broker_config.dart';
import 'clearance/data/mock_clearance_repository.dart';
import 'clearance/presentation/broker_home_page.dart';

/// First screen of the broker build: mock sign-in, then the clearance
/// requests (mock data only).
class BrokerShell extends StatefulWidget {
  const BrokerShell({super.key});

  @override
  State<BrokerShell> createState() => _BrokerShellState();
}

class _BrokerShellState extends State<BrokerShell> {
  // Kept for the life of the shell so changes survive navigation.
  final MockClearanceRepository _clearance = MockClearanceRepository();

  @override
  Widget build(BuildContext context) {
    return SignInGate(
      config: brokerConfig,
      repositoryFactory: MockAuthRepository.new,
      signedInBuilder: (context, session) => BrokerHomePage(
        config: brokerConfig,
        session: session,
        repository: _clearance,
      ),
    );
  }
}
