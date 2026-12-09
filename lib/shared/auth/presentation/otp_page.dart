import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/app/app_config.dart';
import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../../../core/widgets/widgets.dart';
import '../domain/auth_repository.dart';
import 'auth_cubit.dart';
import 'auth_state.dart';
import 'auth_widgets.dart';

/// Step 2: the code sent to the number.
class OtpPage extends StatefulWidget {
  const OtpPage({super.key, required this.config, this.demoControls});

  final AppConfig config;

  /// Set only in demo mode.
  final AuthDemoControls? demoControls;

  @override
  State<OtpPage> createState() => _OtpPageState();
}

class _OtpPageState extends State<OtpPage> {
  final TextEditingController _code = TextEditingController();

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  void _submit() => context.read<AuthCubit>().submitCode(_code.text);

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final controls = widget.demoControls;
    return BlocBuilder<AuthCubit, AuthState>(
      builder: (context, state) {
        final identifier = state.identifier;
        // Isolate the number so it reads left to right inside Arabic text.
        final shownPhone =
            identifier == null ? '' : '\u2066${identifier.display}\u2069';
        final waiting = state.resendSeconds > 0;
        return AuthScaffold(
          key: const Key('otp_page'),
          config: widget.config,
          title: l10n.otpTitle,
          subtitle: l10n.otpSubtitle(shownPhone),
          children: [
            TextField(
              key: const Key('otp_code'),
              controller: _code,
              keyboardType: TextInputType.number,
              textInputAction: TextInputAction.done,
              textDirection: TextDirection.ltr,
              textAlign: TextAlign.center,
              maxLength: otpLength,
              autofillHints: const [AutofillHints.oneTimeCode],
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              decoration: InputDecoration(
                labelText: l10n.otpLabel,
                counterText: '',
              ),
              onSubmitted: (_) => _submit(),
            ),
            const SizedBox(height: 12),
            AuthErrorText(state.failure),
            PrimaryButton(
              key: const Key('otp_submit'),
              label: l10n.verifyCode,
              loading: state.status == AuthStatus.verifying,
              onPressed: _submit,
            ),
            const SizedBox(height: AppSpacing.betweenCards),
            if (waiting)
              Text(
                l10n.resendIn('${state.resendSeconds}'),
                key: const Key('otp_resend_wait'),
                textAlign: TextAlign.center,
                style: AppTextStyles.bodySmall,
              )
            else
              ConstrainedBox(
                constraints:
                    const BoxConstraints(minHeight: AppSizes.minTouch),
                child: TextButton(
                  key: const Key('otp_resend'),
                  onPressed: () => context.read<AuthCubit>().resendCode(),
                  child: Text(l10n.resendCode),
                ),
              ),
            ConstrainedBox(
              constraints: const BoxConstraints(minHeight: AppSizes.minTouch),
              child: TextButton(
                key: const Key('otp_change_number'),
                onPressed: () => context.read<AuthCubit>().changeIdentifier(),
                child: Text(l10n.changeNumber),
              ),
            ),
            if (controls != null)
              DemoPanel(controls: controls, app: widget.config.kind),
          ],
        );
      },
    );
  }
}
