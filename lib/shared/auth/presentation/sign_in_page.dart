import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/app/app_config.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../../../core/widgets/widgets.dart';
import '../domain/auth_repository.dart';
import '../domain/login_identifier.dart';
import 'auth_cubit.dart';
import 'auth_state.dart';
import 'auth_widgets.dart';

/// Step 1: phone number (default) or email, on the same screen.
class SignInPage extends StatefulWidget {
  const SignInPage({super.key, required this.config, this.demoControls});

  final AppConfig config;

  /// Set only in demo mode.
  final AuthDemoControls? demoControls;

  @override
  State<SignInPage> createState() => _SignInPageState();
}

class _SignInPageState extends State<SignInPage> {
  final TextEditingController _input = TextEditingController();
  IdentifierKind _kind = IdentifierKind.phone;

  @override
  void dispose() {
    _input.dispose();
    super.dispose();
  }

  void _submit() => context.read<AuthCubit>().submitIdentifier(_input.text, _kind);

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final controls = widget.demoControls;
    return BlocBuilder<AuthCubit, AuthState>(
      builder: (context, state) => AuthScaffold(
        key: const Key('sign_in_page'),
        config: widget.config,
        title: widget.config.kind == AppKind.drivers
            ? l10n.signInWelcome
            : l10n.signInTitle,
        subtitle: l10n.signInSubtitle,
        roleLabel: widget.config.kind == AppKind.drivers
            ? l10n.drvSignInRole
            : null,
        children: [
          SegmentedButton<IdentifierKind>(
            key: const Key('sign_in_kind'),
            segments: [
              ButtonSegment(
                value: IdentifierKind.phone,
                label: Text(l10n.signInTabPhone),
              ),
              ButtonSegment(
                value: IdentifierKind.email,
                label: Text(l10n.signInTabEmail),
              ),
            ],
            style: const ButtonStyle(
              minimumSize:
                  WidgetStatePropertyAll(Size(0, AppSizes.minTouch)),
            ),
            selected: {_kind},
            onSelectionChanged: (selection) => setState(() {
              _kind = selection.first;
              _input.clear();
            }),
          ),
          const SizedBox(height: 12),
          TextField(
            key: const Key('sign_in_identifier'),
            controller: _input,
            keyboardType: _kind == IdentifierKind.phone
                ? TextInputType.phone
                : TextInputType.emailAddress,
            textInputAction: TextInputAction.done,
            textDirection: TextDirection.ltr,
            autofillHints: [
              _kind == IdentifierKind.phone
                  ? AutofillHints.telephoneNumber
                  : AutofillHints.email,
            ],
            inputFormatters: _kind == IdentifierKind.phone
                ? [FilteringTextInputFormatter.allow(RegExp(r'[0-9٠-٩+\s\-().]'))]
                : null,
            decoration: InputDecoration(
              labelText: _kind == IdentifierKind.phone
                  ? l10n.phoneLabel
                  : l10n.emailLabel,
              hintText: _kind == IdentifierKind.phone
                  ? l10n.phoneHint
                  : l10n.emailHint,
            ),
            onSubmitted: (_) => _submit(),
          ),
          const SizedBox(height: 12),
          AuthErrorText(state.failure),
          PrimaryButton(
            key: const Key('sign_in_submit'),
            label: l10n.sendCode,
            loading: state.status == AuthStatus.sendingCode,
            onPressed: _submit,
          ),
          if (controls != null)
            DemoPanel(controls: controls, app: widget.config.kind),
        ],
      ),
    );
  }
}
