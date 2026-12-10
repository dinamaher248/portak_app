import 'package:flutter/widgets.dart';

import '../../shared/auth/auth.dart';
import '../../shared/transport/data/mock_transport_repository.dart';
import 'drivers_config.dart';
import 'tasks/drivers_home_page.dart';
import 'trip/data/mock_trip_repository.dart';

/// First screen of the drivers build: mock sign-in, then the driver's tasks
/// (mock data only).
class DriversShell extends StatefulWidget {
  const DriversShell({super.key});

  @override
  State<DriversShell> createState() => _DriversShellState();
}

class _DriversShellState extends State<DriversShell> {
  // Kept for the life of the shell so answers survive navigation.
  final MockTransportRepository _transport = MockTransportRepository();
  final MockTripRepository _trips = MockTripRepository();

  @override
  Widget build(BuildContext context) {
    return SignInGate(
      config: driversConfig,
      repositoryFactory: MockAuthRepository.new,
      signedInBuilder: (context, session) => DriversHomePage(
        config: driversConfig,
        session: session,
        repository: _transport,
        trips: _trips,
      ),
    );
  }
}
