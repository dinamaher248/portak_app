import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'app_config.dart';
import 'app_root.dart';

/// Starts one build. Called by each `lib/main_*.dart` entry point.
///
/// A build either gives its addresses ([routes]) or a single first screen
/// ([home]); the three app builds start at their shell, the portal at its
/// routes.
Future<void> bootstrapApp(
  AppConfig config, {
  List<RouteBase>? routes,
  Widget? home,
}) async {
  WidgetsFlutterBinding.ensureInitialized();
  final preferences = await SharedPreferences.getInstance();
  runApp(AppRoot(
    config: config,
    routes: routes,
    home: home,
    preferences: preferences,
  ));
}
