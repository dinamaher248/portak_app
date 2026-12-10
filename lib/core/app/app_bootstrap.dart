import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'app_config.dart';
import 'app_root.dart';

/// Starts one build. Called by each `lib/main_*.dart` entry point.
Future<void> bootstrapApp(AppConfig config, {required Widget home}) async {
  WidgetsFlutterBinding.ensureInitialized();
  final preferences = await SharedPreferences.getInstance();
  runApp(AppRoot(config: config, home: home, preferences: preferences));
}
