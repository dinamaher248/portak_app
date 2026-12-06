import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../demo/component_gallery.dart';
import '../demo/demo_mode.dart';
import '../l10n/l10n.dart';
import '../l10n/locale_cubit.dart';
import '../theme/theme.dart';
import 'app_config.dart';

/// `--dart-define=PORTAK_GALLERY=true` (with PORTAK_DEMO) opens the
/// component review screen instead of the app.
const bool _showGallery =
    DemoMode.enabled && bool.fromEnvironment('PORTAK_GALLERY');

/// Shared MaterialApp for every build: theme, language, RTL and the title.
/// Real routing arrives in a later stage; [home] is the only screen for now.
class AppRoot extends StatelessWidget {
  const AppRoot({
    super.key,
    required this.config,
    required this.home,
    required this.preferences,
    this.splashDuration = const Duration(milliseconds: 1200),
  });

  final AppConfig config;
  final Widget home;
  final SharedPreferences preferences;

  /// How long the temporary splash shows. Zero skips it.
  final Duration splashDuration;

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) => LocaleCubit(preferences),
      child: BlocBuilder<LocaleCubit, Locale>(
        builder: (context, locale) => MaterialApp(
          onGenerateTitle: (context) => config.displayName(context.l10n),
          debugShowCheckedModeBanner: false,
          theme: AppTheme.lightTheme(),
          locale: locale,
          supportedLocales: AppLocalizations.supportedLocales,
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          home: _showGallery
              ? const ComponentGallery()
              : SplashGate(
                  config: config,
                  duration: splashDuration,
                  child: home,
                ),
        ),
      ),
    );
  }
}
