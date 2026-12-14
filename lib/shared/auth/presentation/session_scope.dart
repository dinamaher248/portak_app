import 'package:flutter/widgets.dart';

import '../domain/auth_session.dart';

/// Gives every screen under the signed-in area the current session, so
/// routed pages need not be handed it by hand.
class SessionScope extends InheritedWidget {
  const SessionScope({super.key, required this.session, required super.child});

  final AuthSession session;

  static AuthSession of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<SessionScope>();
    assert(scope != null, 'No SessionScope above this screen');
    return scope!.session;
  }

  @override
  bool updateShouldNotify(SessionScope oldWidget) =>
      session != oldWidget.session;
}
