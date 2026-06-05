import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../providers/auth_provider.dart';

// Auth screens
import '../screens/user/auth/splash_screen.dart';
import '../screens/user/auth/onboarding_screen.dart';
import '../screens/user/auth/login_screen.dart';
import '../screens/user/auth/otp_screen.dart';
import '../screens/user/auth/register_screen.dart';

// Customer screens
import '../screens/user/dashboard/dashboard_screen.dart';
import '../screens/user/dashboard/notifications_screen.dart';
import '../screens/user/shipment/shipments_screen.dart';
import '../screens/user/shipment/add_shipment_screen.dart';
import '../screens/user/shipment/shipment_details_screen.dart';
import '../screens/user/shipment/shipment_tracking_screen.dart';
import '../screens/user/shipment/payment_screen.dart';
import '../screens/user/wallet/wallet_screen.dart';
import '../screens/user/wallet/deposit_screen.dart';
import '../screens/user/wallet/transfer_screen.dart';
import '../screens/user/profile/profile_screen.dart';
import '../screens/user/settings/settings.dart';
import '../screens/user/settings/help_center.dart';
import '../screens/user/documents/documents_screen.dart';
import '../screens/user/support/support_screen.dart';
import '../screens/user/support/submit_ticket_screen.dart';
import '../screens/user/profile/address_book_screen.dart';
import '../screens/user/storage/storage_screen.dart';
import '../screens/user/shipment/shipment_invoice.dart';
import '../screens/user/storage_selection_screen.dart';

// Customs agent screens
import '../screens/customs/customs_dashboard_screen.dart';
import '../screens/customs/customs_shipment_details_screen.dart';
import '../screens/customs/customs_update_screen.dart';
import '../screens/customs/customs_cost_entry_screen.dart';
import '../screens/customs/customs_profile_screen.dart';
import '../screens/customs/customs_cleared_screen.dart';
import '../screens/customs/customs_document_upload_screen.dart';
import '../models/shipment_model.dart';

// Operations screens
import '../screens/operations/ops_main_scaffold.dart';

// Driver screens
import '../screens/driver/driver_dashboard_screen.dart';

class AppRouter {
  static Route<dynamic> generateRoute(RouteSettings settings) {
    switch (settings.name) {
      // ── Auth ─────────────────────────────────────────────────────────
      case '/splash':
        return _build(const SplashScreen(), settings);
      case '/onboarding':
        return _build(const OnboardingScreen(), settings);
      case '/login':
        return _build(const LoginScreen(), settings);
      case '/otp':
        return _build(const OtpScreen(), settings);
      case '/register':
        return _build(const RegisterScreen(), settings);

      // ── Customer ─────────────────────────────────────────────────────
      case '/dashboard':
        return _build(const DashboardScreen(), settings);
      case '/notifications':
        return _build(const NotificationsScreen(), settings);
      case '/shipments':
        return _build(const ShipmentsScreen(), settings);
      case '/add_shipment':
        return _build(const AddShipmentScreen(), settings);
      case '/shipment_details':
        return _build(const ShipmentDetailsScreen(), settings);
      case '/shipment_tracking':
        return _build(const ShipmentTrackingScreen(), settings);
      case '/payment':
        return _build(const PaymentScreen(), settings);
      case '/wallet':
        return _build(const WalletScreen(), settings);
      case '/deposit':
        return _build(const DepositScreen(), settings);
      case '/transfer':
        return _build(const TransferScreen(), settings);
      case '/profile':
        return _build(const ProfileScreen(), settings);
      case '/settings':
        return _build(const SettingsScreen(), settings);
      case '/help_center':
        return _build(const HelpCenterScreen(), settings);
      case '/documents':
        return _build(const DocumentsScreen(), settings);
      case '/support':
        return _build(const SupportScreen(), settings);
      case '/submit_ticket':
        return _build(const SubmitTicketScreen(), settings);
      case '/address_book':
        return _build(const AddressBookScreen(), settings);
      case '/storage':
        return _build(const StorageScreen(), settings);
      case '/shipment_invoice':
        return _build(const ShipmentInvoiceScreen(), settings);
      case '/storage_selection':
        final args = settings.arguments as Map<String, dynamic>?;
        return _build(StorageSelectionScreen(shipmentId: args?['shipmentId'] ?? 'N/A'), settings);

      // ── Customs Agent ────────────────────────────────────────────────
      case '/customs':
        return _build(const CustomsDashboardScreen(), settings);
      case '/customs/details':
        return _build(const CustomsShipmentDetailsScreen(), settings);
      case '/customs/update':
        return _build(const CustomsUpdateScreen(), settings);
      case '/customs/costs':
        return _build(const CustomsCostEntryScreen(), settings);
      case '/customs/profile':
        return _build(const CustomsProfileScreen(), settings);
      case '/customs/cleared':
        return _build(const CustomsClearedScreen(), settings);
      case '/customs/upload':
        final shipment = settings.arguments as Shipment;
        return _build(CustomsDocumentUploadScreen(shipment: shipment), settings);

      // ── Operations Admin ──────────────────────────────────────────────
      case '/operations':
        return _build(const OpsMainScaffold(), settings);
      case '/operations/shipments':
        return _build(const OpsMainScaffold(initialTab: 1), settings);
      case '/operations/warehouses':
        return _build(const OpsMainScaffold(initialTab: 2), settings);
      case '/operations/drivers':
        return _build(const OpsMainScaffold(initialTab: 3), settings);
      case '/operations/users':
        return _build(const OpsMainScaffold(initialTab: 4), settings);
      case '/operations/customs-agents':
        return _build(const OpsMainScaffold(initialTab: 5), settings);
      case '/operations/employees':
        return _build(const OpsMainScaffold(initialTab: 6), settings);
      case '/operations/wallets':
        return _build(const OpsMainScaffold(initialTab: 7), settings);
      case '/operations/reports':
        return _build(const OpsMainScaffold(initialTab: 8), settings);

      // ── Driver ────────────────────────────────────────────────────────
      case '/driver':
        return _build(const DriverDashboardScreen(), settings);

      default:
        return _build(const SplashScreen(), settings);
    }
  }

  /// Redirect to the correct home screen based on role after login
  static String homeRouteForRole(String? role) {
    switch (role) {
      case 'customs_agent':
        return '/customs';
      case 'admin':
      case 'employee':
      case 'warehouse_manager':
        return '/operations';
      case 'driver':
        return '/driver';
      default:
        return '/dashboard';
    }
  }

  static MaterialPageRoute _build(Widget page, RouteSettings settings) =>
      MaterialPageRoute(builder: (_) => page, settings: settings);
}

/// Wrapper that forces auth check and redirects to correct portal.
class AuthGate extends StatelessWidget {
  const AuthGate({super.key});

  @override
  Widget build(BuildContext context) {
    return Consumer<AuthProvider>(
      builder: (context, auth, _) {
        if (auth.status == AuthStatus.unknown) {
          return const Scaffold(
            body: Center(child: CircularProgressIndicator()),
          );
        }
        if (auth.status == AuthStatus.unauthenticated) {
          return const OnboardingScreen();
        }
        final route = AppRouter.homeRouteForRole(auth.user?.roleName);
        return Navigator(
          onGenerateRoute: AppRouter.generateRoute,
          initialRoute: route,
        );
      },
    );
  }
}
