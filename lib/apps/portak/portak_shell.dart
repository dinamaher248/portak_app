import 'package:flutter/widgets.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../core/api/api_config.dart';
import '../../shared/auth/auth.dart';
import '../../shared/files/data/api_file_repository.dart';
import '../../shared/files/data/device_file_picker.dart';
import '../../shared/notifications/data/api_notification_repository.dart';
import '../../shared/notifications/domain/app_notification.dart';
import 'shipment_request/data/api_service_form_repository.dart';
import 'shipment_request/domain/service_form.dart';
import 'shipment_request/presentation/service_request_page.dart';
import 'wallet/data/api_charge_payment_repository.dart';
import 'wallet/domain/charges.dart';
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
  // One link to the server per build; empty unless the build was pointed at
  // one with --dart-define=PORTAK_API_BASE_URL.
  final ApiConnection _api = ApiConnection();

  // Kept for the life of the shell so drafts survive navigation.
  final MockShipmentRepository _shipments = MockShipmentRepository();
  final MockDocumentPicker _picker = MockDocumentPicker();
  final MockTrackingRepository _tracking = MockTrackingRepository();
  final MockWalletRepository _wallet = MockWalletRepository();
  final MockAccountRepository _account = MockAccountRepository();

  late final ServiceFormRepository? _forms =
      ApiConfig.isConfigured ? ApiServiceFormRepository(_api.client) : null;
  late final NotificationRepository? _notifications =
      ApiConfig.isConfigured ? ApiNotificationRepository(_api.client) : null;
  late final ChargePaymentRepository? _payments =
      ApiConfig.isConfigured ? ApiChargePaymentRepository(_api.client) : null;
  late final ApiFileRepository? _files =
      ApiConfig.isConfigured ? ApiFileRepository(_api.client) : null;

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
      repositoryFactory:
          authRepositoryFactory(portakConfig.kind, connection: _api),
      signedInBuilder: (context, session) => PortakHomePage(
        config: portakConfig,
        session: session,
        repository: _shipments,
        picker: _picker,
        tracking: _tracking,
        wallet: _wallet,
        account: _account,
        apiRequestPage: _forms == null
            ? null
            : () => ServiceRequestPage(
                  forms: _forms!,
                  files: _files,
                  picker: createFilePicker(),
                ),
        notifications: _notifications,
        payments: _payments,
      ),
    );
  }
}
