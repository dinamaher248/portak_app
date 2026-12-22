import 'package:flutter/widgets.dart';

import '../../core/api/api_config.dart';
import '../../shared/auth/auth.dart';
import '../../shared/transport/data/mock_transport_repository.dart';
import 'drivers_config.dart';
import 'onboarding/driver_onboarding_page.dart';
import 'tasks/drivers_home_page.dart';
import 'trip/data/api_trip_repository.dart';
import 'trip/data/mock_trip_repository.dart';
import 'trip/domain/trip.dart';

/// First screen of the drivers build: the onboarding, then the mock sign-in,
/// then the driver shell (mock data only).
class DriversShell extends StatefulWidget {
  const DriversShell({super.key, this.startWithOnboarding = true});

  /// Tests pump the shell straight at sign-in.
  final bool startWithOnboarding;

  @override
  State<DriversShell> createState() => _DriversShellState();
}

class _DriversShellState extends State<DriversShell> {
  // Kept for the life of the shell so answers survive navigation.
  final ApiConnection _api = ApiConnection();
  final MockTransportRepository _transport = MockTransportRepository();
  late final TripRepository _trips =
      ApiConfig.isConfigured ? ApiTripRepository(_api.client) : MockTripRepository();
  late bool _onboarding = widget.startWithOnboarding;

  @override
  Widget build(BuildContext context) {
    if (_onboarding) {
      return DriverOnboardingPage(
        onDone: () => setState(() => _onboarding = false),
      );
    }
    return SignInGate(
      config: driversConfig,
      repositoryFactory:
          authRepositoryFactory(driversConfig.kind, connection: _api),
      signedInBuilder: (context, session) => DriversHomePage(
        config: driversConfig,
        session: session,
        repository: _transport,
        trips: _trips,
      ),
    );
  }
}
