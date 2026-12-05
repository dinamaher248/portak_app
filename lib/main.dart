import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart'
    show BlocBuilder, BlocProvider;
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'config/theme.dart';
import 'config/router.dart';
import 'core/l10n/l10n.dart';
import 'core/l10n/locale_cubit.dart';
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
  final preferences = await SharedPreferences.getInstance();
  runApp(
    BlocProvider(
      create: (_) => LocaleCubit(preferences),
      child: const PortakApp(),
    ),
  );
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
      child: BlocBuilder<LocaleCubit, Locale>(
        builder: (context, locale) => MaterialApp(
          navigatorKey: navigatorKey,
          onGenerateTitle: (context) => context.l10n.appName,
          debugShowCheckedModeBanner: false,
          theme: AppTheme.lightTheme(),
          locale: locale,
          supportedLocales: AppLocalizations.supportedLocales,
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          initialRoute: '/splash',
          onGenerateRoute: AppRouter.generateRoute,
          onUnknownRoute: (_) => MaterialPageRoute(
            builder: (_) => const SplashScreen(),
          ),
        ),
      ),
    );
  }
}
