import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../layout/layout.dart';

/// One top-level destination of a build: a path, a localized label, an icon.
class TabDestination {
  const TabDestination({
    required this.path,
    required this.label,
    required this.icon,
    this.keyName,
  });

  final String path;
  final String label;
  final IconData icon;

  /// Gives the destination the key `tab_<keyName>`, for tests.
  final String? keyName;
}

/// The tab that owns [location]: the longest destination path that is a
/// prefix of it, with `/` matching only itself. Falls back to the first.
int tabIndexFor(String location, List<TabDestination> tabs) {
  var best = 0;
  var bestLength = -1;
  for (var i = 0; i < tabs.length; i++) {
    final path = tabs[i].path;
    final matches = path == '/'
        ? location == '/'
        : location == path || location.startsWith('$path/');
    if (matches && path.length > bestLength) {
      best = i;
      bestLength = path.length;
    }
  }
  return best;
}

/// Page frame with bottom bar / rail for [tabs], showing the routed [child].
/// Pages opened above a tab (details, forms) keep the same bar.
Widget buildTabShell({
  required BuildContext context,
  required GoRouterState state,
  required Widget child,
  required List<TabDestination> tabs,
}) {
  return AdaptiveShell(
    body: child,
    selectedIndex: tabIndexFor(state.uri.path, tabs),
    destinations: [
      for (final t in tabs)
        ShellDestination(
          icon: t.icon,
          label: t.label,
          key: t.keyName == null ? null : Key('tab_${t.keyName}'),
        ),
    ],
    onSelected: (i) => context.go(tabs[i].path),
  );
}
