import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'config/constants.dart';
import 'config/theme.dart';
import 'config/router.dart';
import 'services/api_service.dart';
import 'providers/auth_provider.dart';
import 'providers/shipment_provider.dart';
import 'providers/wallet_provider.dart';
import 'providers/notifications_provider.dart';

// Screens loaded directly (non-provider-gated)
import 'screens/user/auth/splash_screen.dart';

final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Initialize Dio client
  ApiService().initialize();
  runApp(const PortakApp());
}

class PortakApp extends StatelessWidget {
  const PortakApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        ChangeNotifierProvider(create: (_) => AuthProvider()..checkAuth()),
        ChangeNotifierProvider(create: (_) => ShipmentProvider()),
        ChangeNotifierProvider(create: (_) => WalletProvider()),
        ChangeNotifierProvider(create: (_) => NotificationsProvider()),
      ],
      child: MaterialApp(
        navigatorKey: navigatorKey,
        title: AppConstants.appName,
        debugShowCheckedModeBanner: false,
        theme: AppTheme.lightTheme(),
        initialRoute: '/splash',
        onGenerateRoute: AppRouter.generateRoute,
        onUnknownRoute: (_) => MaterialPageRoute(
          builder: (_) => const SplashScreen(),
        ),
      ),
    );
  }
}
