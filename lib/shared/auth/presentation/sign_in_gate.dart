import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/app/app_config.dart';
import '../../../core/app/placeholder_page.dart';
import '../../../core/l10n/l10n.dart';
import '../domain/auth_repository.dart';
import '../data/preferences_session_store.dart';
import '../domain/auth_session.dart';
import 'auth_cubit.dart';
import 'auth_state.dart';
import 'otp_page.dart';
import 'sign_in_page.dart';

typedef SignedInBuilder = Widget Function(
  BuildContext context,
  AuthSession session,
);

/// Shows the sign-in steps until someone signs in, then [signedInBuilder].
/// The session is saved in shared preferences and restored on start; it is
/// cleared only by signing out or when it expires. The repository is created
/// once and kept for the life of this widget.
class SignInGate extends StatefulWidget {
  const SignInGate({
    super.key,
    required this.config,
    required this.repositoryFactory,
    required this.signedInBuilder,
    this.resendCooldown = const Duration(seconds: 30),
  });

  final AppConfig config;
  final AuthRepository Function() repositoryFactory;
  final SignedInBuilder signedInBuilder;
  final Duration resendCooldown;

  @override
  State<SignInGate> createState() => _SignInGateState();
}

class _SignInGateState extends State<SignInGate> {
  late final AuthRepository _repository = widget.repositoryFactory();
  AuthCubit? _cubitOrNull;

  AuthCubit get _cubit => _cubitOrNull!;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_cubitOrNull != null) return;
    // AppRoot provides the preferences above the router.
    final preferences = context.read<SharedPreferences>();
    _cubitOrNull = AuthCubit(
      _repository,
      app: widget.config.kind,
      store: PreferencesSessionStore(preferences, widget.config.kind),
      resendCooldown: widget.resendCooldown,
    )..restore();
  }

  @override
  void dispose() {
    _cubitOrNull?.close();
    super.dispose();
  }

  AuthDemoControls? get _demoControls {
    final repository = _repository;
    // The two interfaces are unrelated, so `is` does not promote; cast.
    if (repository is! AuthDemoControls) return null;
    final controls = repository as AuthDemoControls;
    return controls.demoEnabled ? controls : null;
  }

  @override
  Widget build(BuildContext context) {
    return BlocProvider.value(
      value: _cubit,
      child: BlocBuilder<AuthCubit, AuthState>(
        builder: (context, state) {
          switch (state.status) {
            case AuthStatus.signedIn:
              return widget.signedInBuilder(context, state.session!);
            case AuthStatus.awaitingCode:
            case AuthStatus.verifying:
              return OtpPage(
                config: widget.config,
                demoControls: _demoControls,
              );
            case AuthStatus.restoring:
              return const Scaffold(
                body: Center(child: CircularProgressIndicator()),
              );
            case AuthStatus.signedOut:
            case AuthStatus.sendingCode:
              return SignInPage(
                config: widget.config,
                demoControls: _demoControls,
              );
          }
        },
      ),
    );
  }
}

/// Signed-in home of a build whose features are not migrated yet: the
/// starting screen plus who is signed in and a sign-out button.
class SignedInPlaceholder extends StatelessWidget {
  const SignedInPlaceholder({
    super.key,
    required this.config,
    required this.session,
  });

  final AppConfig config;
  final AuthSession session;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return PlaceholderPage(
      config: config,
      footer: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            l10n.signedInAs(session.displayName),
            key: const Key('signed_in_as'),
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: 4),
          Text(l10n.demoSignedInNote, textAlign: TextAlign.center),
          const SizedBox(height: 8),
          const SignOutButton(),
        ],
      ),
    );
  }
}

/// Ends the session and returns to the first sign-in step.
class SignOutButton extends StatelessWidget {
  const SignOutButton({super.key});

  @override
  Widget build(BuildContext context) {
    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 48),
      child: TextButton(
        key: const Key('sign_out'),
        onPressed: () => context.read<AuthCubit>().signOut(),
        child: Text(context.l10n.signOut),
      ),
    );
  }
}
