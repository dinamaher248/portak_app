import 'package:flutter/material.dart';

import 'package:portak_app/config/theme.dart';
import 'package:portak_app/config/constants.dart';

// AUTH
import 'package:portak_app/screens/user/auth/splash_screen.dart';
import 'package:portak_app/screens/user/auth/onboarding_screen.dart';
import 'package:portak_app/screens/user/auth/login_screen.dart';
import 'package:portak_app/screens/user/auth/otp_screen.dart';
import 'package:portak_app/screens/user/auth/register_screen.dart';

// DASHBOARD
import 'package:portak_app/screens/user/dashboard/dashboard_screen.dart';
import 'package:portak_app/screens/user/dashboard/notifications_screen.dart';
import 'package:portak_app/screens/user/settings/settings.dart';

// SHIPMENT
import 'package:portak_app/screens/user/shipment/add_shipment_screen.dart';
import 'package:portak_app/screens/user/shipment/shipments_screen.dart';
import 'package:portak_app/screens/user/shipment/shipment_details_screen.dart';
import 'package:portak_app/screens/user/shipment/shipment_tracking_screen.dart';
import 'package:portak_app/screens/user/shipment/shipment_summary_screen.dart';
import 'package:portak_app/screens/user/shipment/payment_screen.dart';
import 'package:portak_app/screens/user/shipment/success_screen.dart';

// WALLET
import 'package:portak_app/screens/user/wallet/wallet_screen.dart';
import 'package:portak_app/screens/user/wallet/deposit_screen.dart';
import 'package:portak_app/screens/user/wallet/transfer_screen.dart';
import 'package:portak_app/screens/user/wallet/wallet_success_screen.dart';


// PROFILE
import 'package:portak_app/screens/user/profile/profile_screen.dart';

// settings
import 'package:portak_app/screens/user/settings/settings.dart';
import 'package:portak_app/screens/user/settings//help_center.dart';

final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const PortakApp());
}

class PortakApp extends StatelessWidget {
  const PortakApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      navigatorKey: navigatorKey,
      title: AppConstants.appName,
      debugShowCheckedModeBanner: false,
      theme: AppTheme.lightTheme(),

      initialRoute: '/splash',

      routes: {
        // AUTH
        '/splash': (context) => const SplashScreen(),
        '/onboarding': (context) => const OnboardingScreen(),
        '/login': (context) => const LoginScreen(),
        '/otp': (context) => const OtpScreen(),
        '/register': (context) => const RegisterScreen(),

        // DASHBOARD
        '/dashboard': (context) => const DashboardScreen(),
        '/notifications': (context) => const NotificationsScreen(),

        // SHIPMENT
        '/add_shipment': (context) => const AddShipmentScreen(),
        '/shipments': (context) => const ShipmentsScreen(),
        '/shipment_details': (context) => const ShipmentDetailsScreen(),
        '/shipment_tracking': (context) => const ShipmentTrackingScreen(),
        '/payment': (context) => const PaymentScreen(),

        // WALLET
        '/wallet': (context) => const WalletScreen(),
        '/deposit': (context) => const DepositScreen(),
        '/transfer': (context) => const TransferScreen(),

        // PROFILE
        '/profile': (context) => const ProfileScreen(),

        // settings
        '/settings': (context) => const SettingsScreen(),
        '/help_center': (context) => const HelpCenterScreen(),
      },

      onUnknownRoute: (settings) {
        return MaterialPageRoute(
          builder: (context) => const DashboardScreen(),
        );
      },
    );
  }
}