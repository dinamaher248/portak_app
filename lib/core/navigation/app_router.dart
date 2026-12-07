import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';

/// Path of the first screen of every build.
const String homePath = '/';

/// Router for one build. For now it has the single route [homePath] showing
/// [home]; feature routes are added when features migrate (Stage 3). Unknown
/// paths show [home] too, so a stale web link never lands on an error page.
GoRouter createAppRouter({required Widget home, String? initialLocation}) {
  return GoRouter(
    initialLocation: initialLocation ?? homePath,
    routes: [
      GoRoute(path: homePath, builder: (context, state) => home),
    ],
    errorBuilder: (context, state) => home,
  );
}
