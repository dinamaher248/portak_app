import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'app_config.dart';
import 'app_root.dart';

/// Starts one build. Called by each `lib/main_*.dart` entry point.
Future<void> bootstrapApp(AppConfig config, {required List<RouteBase> routes}) async {
  WidgetsFlutterBinding.ensureInitialized();
  final preferences = await SharedPreferences.getInstance();
  runApp(AppRoot(config: config, routes: routes, preferences: preferences));
}
