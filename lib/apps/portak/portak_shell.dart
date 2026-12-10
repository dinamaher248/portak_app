import 'package:flutter/widgets.dart';

import '../../shared/auth/auth.dart';
import 'portak_config.dart';
import 'tracking/data/mock_tracking_repository.dart';
import 'account/data/mock_account_repository.dart';
import 'wallet/data/mock_wallet_repository.dart';
import 'shipment_request/data/mock_shipment_repository.dart';
import 'shipment_request/presentation/portak_home_page.dart';

/// First screen of the Portak build: mock sign-in, then the shipment request
/// home (mock data only).
class PortakShell extends StatefulWidget {
  const PortakShell({super.key});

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

  @override
  Widget build(BuildContext context) {
    return SignInGate(
      config: portakConfig,
      repositoryFactory: MockAuthRepository.new,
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
