import 'package:flutter/widgets.dart';

import '../../core/api/api_config.dart';
import '../../shared/auth/auth.dart';
import 'broker_config.dart';
import 'clearance/data/api_clearance_repository.dart';
import 'clearance/data/mock_clearance_repository.dart';
import 'clearance/domain/clearance.dart';
import 'clearance/presentation/broker_home_page.dart';
import 'onboarding/broker_onboarding_page.dart';

/// First screen of the broker build: the onboarding, then the mock sign-in,
/// then the clearance shell (mock data only).
class BrokerShell extends StatefulWidget {
  const BrokerShell({super.key, this.startWithOnboarding = true});

  /// Tests pump the shell straight at sign-in.
  final bool startWithOnboarding;

  @override
  State<BrokerShell> createState() => _BrokerShellState();
}

class _BrokerShellState extends State<BrokerShell> {
  // Kept for the life of the shell so changes survive navigation.
  final ApiConnection _api = ApiConnection();
  late final ClearanceRepository _clearance = ApiConfig.isConfigured
      ? ApiClearanceRepository(_api.client)
      : MockClearanceRepository();
  late bool _onboarding = widget.startWithOnboarding;

  @override
  Widget build(BuildContext context) {
    if (_onboarding) {
      return BrokerOnboardingPage(
        onDone: () => setState(() => _onboarding = false),
      );
    }
    return SignInGate(
      config: brokerConfig,
      repositoryFactory:
          authRepositoryFactory(brokerConfig.kind, connection: _api),
      signedInBuilder: (context, session) => BrokerHomePage(
        config: brokerConfig,
        session: session,
        repository: _clearance,
      ),
    );
  }
}
