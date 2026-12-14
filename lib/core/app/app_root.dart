import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../demo/component_gallery.dart';
import '../demo/demo_mode.dart';
import '../l10n/l10n.dart';
import '../l10n/locale_cubit.dart';
import '../navigation/navigation.dart';
import '../theme/theme.dart';
import 'app_config.dart';
import 'splash_page.dart';

/// `--dart-define=PORTAK_GALLERY=true` (with PORTAK_DEMO) opens the
/// component review screen instead of the app.
const bool _showGallery =
    DemoMode.enabled && bool.fromEnvironment('PORTAK_GALLERY');

/// Shared MaterialApp for every build: theme, language, RTL, title, routing
/// and the temporary splash.
class AppRoot extends StatefulWidget {
  const AppRoot({
    super.key,
    required this.config,
    this.home,
    this.routes,
    this.initialLocation,
    required this.preferences,
    this.splashDuration = const Duration(milliseconds: 1200),
  }) : assert((home == null) != (routes == null),
            'Give home or routes, not both');

  final AppConfig config;

  /// A single screen, for a build without routes.
  final Widget? home;

  /// The build's routes; see [createAppRouter].
  final List<RouteBase>? routes;

  /// Where to start; the default is the first screen. For tests.
  final String? initialLocation;
  final SharedPreferences preferences;

  /// How long the temporary splash shows. Zero skips it.
  final Duration splashDuration;

  @override
  State<AppRoot> createState() => _AppRootState();
}

class _AppRootState extends State<AppRoot> {
  // Created once: rebuilding the router on a language change would reset
  // the current page.
  late final GoRouter _router = _showGallery
      ? createAppRouter(home: const ComponentGallery())
      : createAppRouter(
          home: widget.home,
          routes: widget.routes,
          initialLocation: widget.initialLocation,
        );

  @override
  void dispose() {
    _router.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return RepositoryProvider<SharedPreferences>.value(
      value: widget.preferences,
      child: BlocProvider(
      create: (_) => LocaleCubit(widget.preferences),
      child: BlocBuilder<LocaleCubit, Locale>(
        builder: (context, locale) => MaterialApp.router(
          onGenerateTitle: (context) =>
              widget.config.displayName(context.l10n),
          debugShowCheckedModeBanner: false,
          theme: AppTheme.lightTheme(),
          locale: locale,
          supportedLocales: AppLocalizations.supportedLocales,
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          routerConfig: _router,
          builder: (context, child) => SplashGate(
            config: widget.config,
            duration: widget.splashDuration,
            child: child ?? const SizedBox.shrink(),
          ),
        ),
      ),
      ),
    );
  }
}
