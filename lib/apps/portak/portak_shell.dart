import 'package:flutter/widgets.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../shared/auth/auth.dart';
import 'onboarding/onboarding_store.dart';
import 'onboarding/portak_onboarding_page.dart';
import 'portak_config.dart';
import 'tracking/data/mock_tracking_repository.dart';
import 'account/data/mock_account_repository.dart';
import 'wallet/data/mock_wallet_repository.dart';
import 'shipment_request/data/mock_shipment_repository.dart';
import 'shipment_request/presentation/portak_home_page.dart';

/// First screen of the Portak build: the onboarding (once), then the mock
/// sign-in, then the shipment request home (mock data only).
class PortakShell extends StatefulWidget {
  const PortakShell({super.key, this.startWithOnboarding = true});

  /// Tests pump the shell straight at sign-in.
  final bool startWithOnboarding;

  @override
  State<PortakShell> createState() => _PortakShellState();
}

class _PortakShellState extends State<PortakShell> {
  // Kept for the life of the shell so drafts survive navigation.
  final MockShipmentRepository _shipments = MockShipmentRepository();
  final MockDocumentPicker _picker = MockDocumentPicker();
  final MockTrackingRepository _tracking = MockTrackingRepository();
  final MockWalletRepository _wallet = MockWalletRepository();
  final MockAccountRepository _account = MockAccountRepository();

  bool _onboarding = false;
  bool _decided = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_decided) return;
    _decided = true;
    if (!widget.startWithOnboarding) return;
    _onboarding = !OnboardingStore(context.read<SharedPreferences>()).seen;
  }

  Future<void> _finishOnboarding() async {
    await OnboardingStore(context.read<SharedPreferences>()).markSeen();
    if (mounted) setState(() => _onboarding = false);
  }

  @override
  Widget build(BuildContext context) {
    if (_onboarding) {
      return PortakOnboardingPage(onDone: _finishOnboarding);
    }
    return SignInGate(
      config: portakConfig,
      repositoryFactory: authRepositoryFactory(portakConfig.kind),
      signedInBuilder: (context, session) => PortakHomePage(
        config: portakConfig,
        session: session,
        repository: _shipments,
        picker: _picker,
        tracking: _tracking,
        wallet: _wallet,
        account: _account,
      ),
    );
  }
}
