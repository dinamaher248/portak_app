import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../l10n/l10n.dart';
import '../theme/theme.dart';

/// A reference code (shipment, container, B/L, invoice) that always reads
/// left to right, even inside Arabic layouts.
class LtrCode extends StatelessWidget {
  const LtrCode(this.code, {super.key, this.style, this.copyable = false});

  final String code;
  final TextStyle? style;
  final bool copyable;

  @override
  Widget build(BuildContext context) {
    final text = Text(
      code,
      textDirection: TextDirection.ltr,
      style: style ?? AppTextStyles.code,
    );
    if (!copyable) return text;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Flexible(child: text),
        IconButton(
          tooltip: context.l10n.actionCopy,
          constraints: const BoxConstraints(
            minWidth: AppSizes.minTouch,
            minHeight: AppSizes.minTouch,
          ),
          icon: const Icon(Icons.copy_rounded, size: 18),
          onPressed: () => _copy(context),
        ),
      ],
    );
  }

  Future<void> _copy(BuildContext context) async {
    final messenger = ScaffoldMessenger.of(context);
    final message = context.l10n.copied;
    await Clipboard.setData(ClipboardData(text: code));
    messenger.showSnackBar(SnackBar(content: Text(message)));
  }
}
