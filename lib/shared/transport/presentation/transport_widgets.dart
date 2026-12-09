import 'package:flutter/material.dart';

import '../../../core/l10n/l10n.dart';
import '../../../core/theme/theme.dart';
import '../domain/price.dart';
import '../domain/transport_task.dart';
import 'tasks_cubit.dart';
import 'transport_labels.dart';

/// A price, always read left to right.
class PriceText extends StatelessWidget {
  const PriceText(this.price, {super.key, this.style});

  final Price price;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => Directionality(
        textDirection: TextDirection.ltr,
        child: Text(price.display, style: style),
      );
}

/// Card with a task's route, status and price, and the actions below it.
class TaskCard extends StatelessWidget {
  const TaskCard({super.key, required this.task, this.actions = const []});

  final TransportTask task;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final counter = task.counterPrice;
    return Card(
      key: Key('task_${task.id}'),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.screen),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Directionality(
              textDirection: TextDirection.ltr,
              child: Text(task.reference, style: AppTextStyles.sectionTitle),
            ),
            const SizedBox(height: AppSpacing.xs),
            Text(l10n.trackRoute(task.origin, task.destination)),
            const SizedBox(height: AppSpacing.xs),
            Text(
              l10n.taskStatusLabel(task.status),
              key: Key('task_status_${task.id}'),
              style: AppTextStyles.bodySecondary,
            ),
            const SizedBox(height: AppSpacing.sm),
            Row(
              children: [
                Text('${l10n.trPrice}: '),
                PriceText(task.price),
              ],
            ),
            if (counter != null)
              Row(
                children: [
                  Text('${l10n.trCounterPrice}: '),
                  PriceText(counter, key: Key('task_counter_${task.id}')),
                ],
              ),
            if (actions.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.sm),
              Wrap(spacing: AppSpacing.sm, runSpacing: AppSpacing.sm, children: actions),
            ],
          ],
        ),
      ),
    );
  }
}

/// A button at least 44 px tall.
class TaskButton extends StatelessWidget {
  const TaskButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.primary = false,
  });

  final String label;
  final VoidCallback onPressed;
  final bool primary;

  @override
  Widget build(BuildContext context) {
    final size = const Size(AppSizes.minTouch, AppSizes.minTouch);
    return primary
        ? ElevatedButton(
            style: ElevatedButton.styleFrom(minimumSize: size),
            onPressed: onPressed,
            child: Text(label),
          )
        : OutlinedButton(
            style: OutlinedButton.styleFrom(minimumSize: size),
            onPressed: onPressed,
            child: Text(label),
          );
  }
}

/// The failure of the last action, or nothing.
class TransportErrorBanner extends StatelessWidget {
  const TransportErrorBanner(this.state, {super.key});

  final TasksState state;

  @override
  Widget build(BuildContext context) {
    final error = state.error;
    if (error == null) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.all(AppSpacing.screen),
      child: Semantics(
        liveRegion: true,
        child: Text(
          context.l10n.transportErrorLabel(error),
          key: const Key('transport_error'),
          style: AppTextStyles.bodyMedium.copyWith(color: AppColors.error),
        ),
      ),
    );
  }
}

/// Asks for a price. Returns it, or null when cancelled.
Future<Price?> askPrice(
  BuildContext context, {
  required String title,
  required String label,
  required String sendLabel,
}) {
  return showDialog<Price>(
    context: context,
    barrierDismissible: false,
    builder: (_) => _PriceDialog(title: title, label: label, sendLabel: sendLabel),
  );
}

class _PriceDialog extends StatefulWidget {
  const _PriceDialog({
    required this.title,
    required this.label,
    required this.sendLabel,
  });

  final String title;
  final String label;
  final String sendLabel;

  @override
  State<_PriceDialog> createState() => _PriceDialogState();
}

class _PriceDialogState extends State<_PriceDialog> {
  final TextEditingController _controller = TextEditingController();
  bool _invalid = false;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _send() {
    final price = Price.tryParse(_controller.text);
    if (price == null) {
      setState(() => _invalid = true);
      return;
    }
    Navigator.of(context).pop(price);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return AlertDialog(
      key: const Key('price_dialog'),
      title: Text(widget.title),
      content: TextField(
        key: const Key('price_input'),
        controller: _controller,
        autofocus: true,
        keyboardType: const TextInputType.numberWithOptions(decimal: true),
        textDirection: TextDirection.ltr,
        decoration: InputDecoration(
          labelText: widget.label,
          suffixText: sampleTransportCurrency,
          errorText: _invalid ? l10n.drvErrInvalidPrice : null,
        ),
        onSubmitted: (_) => _send(),
      ),
      actions: [
        TextButton(
          key: const Key('price_cancel'),
          style: TextButton.styleFrom(
            minimumSize: const Size(AppSizes.minTouch, AppSizes.minTouch),
          ),
          onPressed: () => Navigator.of(context).pop(),
          child: Text(l10n.trCancel),
        ),
        ElevatedButton(
          key: const Key('price_send'),
          style: ElevatedButton.styleFrom(
            minimumSize: const Size(AppSizes.minTouch, AppSizes.minTouch),
          ),
          onPressed: _send,
          child: Text(widget.sendLabel),
        ),
      ],
    );
  }
}
