import 'dart:async';

import 'package:flutter/material.dart';

import '../l10n/formatters.dart';
import '../l10n/l10n.dart';
import '../theme/theme.dart';
import 'status_chip.dart';

/// Shows the time left until [deadline] and calls [onExpired] once.
/// This is display only: the server will own real expiry.
class DeadlineCountdown extends StatefulWidget {
  const DeadlineCountdown({
    super.key,
    required this.deadline,
    this.onExpired,
    this.now = DateTime.now,
  });

  final DateTime deadline;
  final VoidCallback? onExpired;
  final DateTime Function() now;

  @override
  State<DeadlineCountdown> createState() => _DeadlineCountdownState();
}

class _DeadlineCountdownState extends State<DeadlineCountdown> {
  Timer? _timer;
  late Duration _remaining;
  bool _reported = false;

  @override
  void initState() {
    super.initState();
    _start();
  }

  @override
  void didUpdateWidget(DeadlineCountdown oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.deadline != widget.deadline) {
      _reported = false;
      _start();
    }
  }

  void _start() {
    _timer?.cancel();
    _remaining = widget.deadline.difference(widget.now());
    _timer = Timer.periodic(const Duration(seconds: 1), (_) => _tick());
    _checkExpiry();
  }

  void _tick() {
    setState(() => _remaining = widget.deadline.difference(widget.now()));
    _checkExpiry();
  }

  void _checkExpiry() {
    if (_remaining > Duration.zero) return;
    _timer?.cancel();
    if (_reported) return;
    _reported = true;
    // Deferred so the callback never runs during a build.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) widget.onExpired?.call();
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_remaining <= Duration.zero) {
      return StatusChip(
        label: context.l10n.deadlineExpired,
        tone: StatusTone.error,
      );
    }
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(context.l10n.deadlineRemaining, style: AppTextStyles.bodySmall),
        const SizedBox(width: AppSpacing.sm),
        Text(
          AppFormatters.countdown(_remaining),
          textDirection: TextDirection.ltr,
          style: AppTextStyles.code,
        ),
      ],
    );
  }
}
