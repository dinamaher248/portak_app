import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/app/app_config.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/widgets/widgets.dart';
import '../domain/auth_repository.dart';
import '../domain/phone_number.dart';
import 'auth_cubit.dart';
import 'auth_state.dart';
import 'auth_widgets.dart';

/// Step 1: the phone number.
class SignInPage extends StatefulWidget {
  const SignInPage({super.key, required this.config, this.demoControls});

  final AppConfig config;

  /// Set only in demo mode.
  final AuthDemoControls? demoControls;

  @override
  State<SignInPage> createState() => _SignInPageState();
}

class _SignInPageState extends State<SignInPage> {
  final TextEditingController _phone = TextEditingController();

  @override
  void dispose() {
    _phone.dispose();
    super.dispose();
  }

  void _submit() => context.read<AuthCubit>().submitPhone(_phone.text);

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final controls = widget.demoControls;
    return BlocBuilder<AuthCubit, AuthState>(
      builder: (context, state) => AuthScaffold(
        key: const Key('sign_in_page'),
        config: widget.config,
        title: l10n.signInTitle,
        subtitle: l10n.signInSubtitle,
        children: [
          TextField(
            key: const Key('sign_in_phone'),
            controller: _phone,
            keyboardType: TextInputType.phone,
            textInputAction: TextInputAction.done,
            textDirection: TextDirection.ltr,
            autofillHints: const [AutofillHints.telephoneNumberNational],
            inputFormatters: [
              FilteringTextInputFormatter.allow(RegExp(r'[0-9٠-٩+\s\-]')),
            ],
            decoration: InputDecoration(
              labelText: l10n.phoneLabel,
              hintText: l10n.phoneHint,
              prefixText: '+${PhoneNumber.countryCode} ',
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
