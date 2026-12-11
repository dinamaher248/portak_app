import 'package:equatable/equatable.dart';
import 'package:flutter/material.dart';

import 'breakpoints.dart';
import 'content_frame.dart';

/// One entry in the shell's navigation. [label] is already localized by the
/// caller; the shell has no text of its own.
class ShellDestination extends Equatable {
  const ShellDestination({
    required this.icon,
    required this.label,
    this.selectedIcon,
    this.key,
  });

  /// Optional key put on the destination, for tests.
  final Key? key;
  final IconData icon;
  final IconData? selectedIcon;
  final String label;

  @override
  List<Object?> get props => [icon, selectedIcon, label, key];
}

/// Page frame that adapts to the window width: bottom bar on phones, side
/// rail on tablets, extended rail on wide screens, with the content kept
/// inside [Breakpoints.maxContentWidth]. Direction (RTL/LTR) follows the
/// ambient [Directionality].
///
/// With fewer than two [destinations] there is nothing to navigate between,
/// so only the content frame is shown (the placeholder shells use this).
class AdaptiveShell extends StatelessWidget {
  const AdaptiveShell({
    super.key,
    required this.body,
    this.destinations = const [],
    this.selectedIndex = 0,
    this.onSelected,
  });

  final Widget body;
  final List<ShellDestination> destinations;
  final int selectedIndex;
  final ValueChanged<int>? onSelected;

  bool get _hasNavigation => destinations.length >= 2;

  @override
  Widget build(BuildContext context) {
    final content = ContentFrame(child: body);

    if (!_hasNavigation) {
      return Scaffold(body: SafeArea(child: content));
    }

    final windowClass = Breakpoints.of(MediaQuery.sizeOf(context).width);

    if (windowClass == WindowClass.compact) {
      return Scaffold(
        body: SafeArea(child: content),
        bottomNavigationBar: NavigationBar(
          key: const Key('shell_bottom_bar'),
          selectedIndex: selectedIndex,
          onDestinationSelected: onSelected,
          destinations: [
            for (final d in destinations)
              NavigationDestination(
                key: d.key,
                icon: Icon(d.icon),
                selectedIcon: Icon(d.selectedIcon ?? d.icon),
                label: d.label,
              ),
          ],
        ),
      );
    }

    final extended = windowClass == WindowClass.expanded;
    return Scaffold(
      body: SafeArea(
        child: Row(
          children: [
            NavigationRail(
              key: const Key('shell_rail'),
              extended: extended,
              labelType: extended
                  ? NavigationRailLabelType.none
                  : NavigationRailLabelType.all,
              selectedIndex: selectedIndex,
              onDestinationSelected: onSelected,
              destinations: [
                for (final d in destinations)
                  NavigationRailDestination(
                    icon: Icon(d.icon, key: d.key),
                    selectedIcon: Icon(d.selectedIcon ?? d.icon),
                    label: Text(d.label),
                  ),
              ],
            ),
            const VerticalDivider(width: 1),
            Expanded(child: content),
          ],
        ),
      ),
    );
  }
}
