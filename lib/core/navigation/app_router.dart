import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';

/// Path of the first screen of every build.
const String homePath = '/';

/// Router for one build. Give either a single [home] screen or the build's
/// [routes]. An unknown path goes to [homePath], so a stale web link never
/// lands on an error page.
GoRouter createAppRouter({
  Widget? home,
  List<RouteBase>? routes,
  String? initialLocation,
}) {
  assert((home == null) != (routes == null), 'Give home or routes, not both');
  return GoRouter(
    initialLocation: initialLocation ?? homePath,
    routes: routes ??
        [GoRoute(path: homePath, builder: (context, state) => home!)],
    errorBuilder: (context, state) =>
        home ?? const _GoHome(),
  );
}

/// Sends an unknown location back to [homePath].
class _GoHome extends StatefulWidget {
  const _GoHome();

  @override
  State<_GoHome> createState() => _GoHomeState();
}

class _GoHomeState extends State<_GoHome> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.go(homePath);
    });
  }

  @override
  Widget build(BuildContext context) => const SizedBox.shrink();
}
