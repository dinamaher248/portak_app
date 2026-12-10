import 'package:flutter/widgets.dart';

import 'breakpoints.dart';

/// Centres [child] and stops it growing wider than
/// [Breakpoints.maxContentWidth].
class ContentFrame extends StatelessWidget {
  const ContentFrame({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: AlignmentDirectional.topCenter,
      child: ConstrainedBox(
        constraints:
            const BoxConstraints(maxWidth: Breakpoints.maxContentWidth),
        child: child,
      ),
    );
  }
}
