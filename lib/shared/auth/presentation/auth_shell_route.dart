import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app/app_config.dart';
import '../domain/auth_repository.dart';
import '../domain/auth_session.dart';
import 'session_scope.dart';
import 'sign_in_gate.dart';

typedef SignedInShellBuilder = Widget Function(
  BuildContext context,
  GoRouterState state,
  AuthSession session,
  Widget child,
);

/// A route that holds every signed-in page of a build. Whatever the address,
/// nobody sees a page before signing in; after signing in the person lands
/// on the address they asked for. Pages below read the session with
/// [SessionScope.of].
ShellRoute authShellRoute({
  required AppConfig config,
  required AuthRepository Function() repositoryFactory,
  required SignedInShellBuilder builder,
  required List<RouteBase> routes,
}) {
  return ShellRoute(
    builder: (context, state, child) => SignInGate(
      config: config,
      repositoryFactory: repositoryFactory,
      signedInBuilder: (context, session) => SessionScope(
        session: session,
        child: builder(context, state, session, child),
      ),
    ),
    routes: routes,
  );
}
