import 'package:flutter/material.dart';

import '../theme/theme.dart';

/// Full-width main action. A disabled button should say why.
class PrimaryButton extends StatelessWidget {
  const PrimaryButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.loading = false,
    this.disabledReason,
  });

  final String label;
  final VoidCallback? onPressed;
  final bool loading;
  final String? disabledReason;

  @override
  Widget build(BuildContext context) {
    final reason = disabledReason;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ElevatedButton(
          onPressed: loading ? null : onPressed,
          child: loading
              ? const SizedBox.square(
                  dimension: 20,
                  child: CircularProgressIndicator(strokeWidth: 2),
                )
              : Text(label, textAlign: TextAlign.center),
        ),
        if (onPressed == null && reason != null)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.xs),
            child: Text(
              reason,
              textAlign: TextAlign.center,
              style: AppTextStyles.bodySmall,
            ),
          ),
      ],
    );
  }
}
