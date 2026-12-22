import 'dart:math';

import 'package:flutter/material.dart';

import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../../../core/widgets/primary_button.dart';
import '../../../../core/widgets/state_views.dart';
import '../domain/charges.dart';

/// Paying one charge from the wallet, in the only order the server allows:
/// start the payment (which creates a deduction request), ask for a code,
/// then approve that exact request with the code and its hash.
///
/// Nothing is taken before the last step, and the last step carries an
/// idempotency key so a retry cannot take the money twice.
class ChargePaymentPage extends StatefulWidget {
  const ChargePaymentPage({
    super.key,
    required this.chargeId,
    required this.payments,
  });

  final String chargeId;
  final ChargePaymentRepository payments;

  @override
  State<ChargePaymentPage> createState() => _ChargePaymentPageState();
}

enum _Stage { ready, code, done }

class _ChargePaymentPageState extends State<ChargePaymentPage> {
  final TextEditingController _code = TextEditingController();

  _Stage _stage = _Stage.ready;
  Charge? _charge;
  bool _loading = true;
  DeductionRequest? _request;
  String? _failure;
  bool _busy = false;
  String? _idempotencyKey;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final charges = await widget.payments.charges();
      Charge? found;
      for (final charge in charges) {
        if (charge.id == widget.chargeId) found = charge;
      }
      if (!mounted) return;
      setState(() {
        _charge = found;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _failure = context.l10n.stateErrorMessage;
      });
    }
  }

  String get _key => _idempotencyKey ??= _newKey();

  static String _newKey() {
    const alphabet = '0123456789abcdef';
    final random = Random.secure();
    return List<String>.generate(
      32,
      (index) => alphabet[random.nextInt(alphabet.length)],
    ).join();
  }

  Future<void> _start() async {
    setState(() {
      _busy = true;
      _failure = null;
    });
    try {
      var charge = _charge;
      if (charge == null) return;
      if (charge.canApprove) {
        charge = await widget.payments.approveCharge(charge.id);
      }
      final request = await widget.payments.startPayment(charge.id);
      await widget.payments.sendCode(request.id);
      if (!mounted) return;
      setState(() {
        _request = request;
        _stage = _Stage.code;
        _busy = false;
      });
    } on ChargePaymentException catch (error) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _failure = _messageFor(error);
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _failure = context.l10n.payRequestFailed;
      });
    }
  }

  Future<void> _approve() async {
    final request = _request;
    final code = _code.text.trim();
    if (request == null || code.length != 6) return;
    setState(() {
      _busy = true;
      _failure = null;
    });
    try {
      await widget.payments.approveWithCode(
        request: request,
        code: code,
        idempotencyKey: _key,
      );
      if (!mounted) return;
      setState(() {
        _busy = false;
        _stage = _Stage.done;
      });
    } on ChargePaymentException catch (error) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _failure = _messageFor(error);
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _failure = context.l10n.payErrFailed;
      });
    }
  }

  String _messageFor(ChargePaymentException error) {
    final l10n = context.l10n;
    switch (error.failure) {
      case ChargePaymentFailure.insufficientFunds:
        return l10n.payErrInsufficient;
      case ChargePaymentFailure.expired:
        return l10n.payExpired;
      case ChargePaymentFailure.alreadyUsed:
        return l10n.payAlreadyUsed;
      case ChargePaymentFailure.changed:
        return l10n.payAmountChanged;
      case ChargePaymentFailure.walletFrozen:
      case ChargePaymentFailure.notFound:
      case ChargePaymentFailure.offline:
      case ChargePaymentFailure.serverError:
        return l10n.payErrFailed;
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final language = Localizations.localeOf(context).languageCode;
    final charge = _charge;
    if (_loading || charge == null) {
      return Scaffold(
        backgroundColor: AppColors.background,
        appBar: AppBar(title: Text(l10n.payFromWallet)),
        body: Center(
          child: _loading
              ? const CircularProgressIndicator()
              : MessageStateView(
                  icon: Icons.error_outline,
                  title: l10n.stateErrorTitle,
                  message: _failure ?? l10n.stateErrorMessage,
                  actionLabel: l10n.actionRetry,
                  onAction: _load,
                ),
        ),
      );
    }
    final description = charge.description(language) ?? charge.service ?? '';

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(title: Text(l10n.payFromWallet)),
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.screen),
        children: [
          AppCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(description, style: AppTextStyles.sectionTitle),
                const SizedBox(height: AppSpacing.xs),
                Text(charge.amount.display, style: AppTextStyles.heading3),
                if (charge.trackingNumber != null) ...[
                  const SizedBox(height: AppSpacing.xs),
                  Text(charge.trackingNumber!, style: AppTextStyles.bodySmall),
                ],
              ],
            ),
          ),
          const SizedBox(height: AppSpacing.screen),
          if (_stage == _Stage.ready)
            PrimaryButton(
              label: l10n.payFromWallet,
              loading: _busy,
              onPressed: charge.canPay || charge.canApprove ? _start : null,
              disabledReason: charge.isPaid ? l10n.payPaid : null,
            ),
          if (_stage == _Stage.code) ...[
            Text(l10n.payCodeTitle, style: AppTextStyles.sectionTitle),
            const SizedBox(height: AppSpacing.sm),
            TextField(
              controller: _code,
              keyboardType: TextInputType.number,
              maxLength: 6,
              decoration: const InputDecoration(counterText: ''),
            ),
            const SizedBox(height: AppSpacing.sm),
            PrimaryButton(
              label: l10n.payApprove,
              loading: _busy,
              onPressed: _approve,
            ),
            TextButton(
              onPressed: _busy
                  ? null
                  : () async {
                      final request = _request;
                      if (request == null) return;
                      await widget.payments.sendCode(request.id);
                    },
              child: Text(l10n.sendCode),
            ),
          ],
          if (_stage == _Stage.done)
            MessageStateView(
              icon: Icons.check_circle_outline,
              title: l10n.payPaid,
              message: charge.amount.display,
            ),
          if (_failure != null) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(
              _failure!,
              style: AppTextStyles.bodySmall.copyWith(color: AppColors.errorText),
            ),
          ],
        ],
      ),
    );
  }
}

/// Every charge that still has to be paid, so the customer can pick one and
/// approve it with a code.
class ChargesPage extends StatefulWidget {
  const ChargesPage({super.key, required this.payments});

  final ChargePaymentRepository payments;

  @override
  State<ChargesPage> createState() => _ChargesPageState();
}

class _ChargesPageState extends State<ChargesPage> {
  List<Charge>? _charges;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final charges = await widget.payments.charges();
      if (mounted) setState(() => _charges = charges);
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final language = Localizations.localeOf(context).languageCode;
    final charges = _charges;
    Widget body;
    if (_failed) {
      body = Center(
        child: MessageStateView(
          icon: Icons.error_outline,
          title: l10n.stateErrorTitle,
          message: l10n.stateErrorMessage,
          actionLabel: l10n.actionRetry,
          onAction: _load,
        ),
      );
    } else if (charges == null) {
      body = const Center(child: CircularProgressIndicator());
    } else if (charges.isEmpty) {
      body = Center(
        child: EmptyStateView(
          title: l10n.chargeDue,
          message: l10n.stateEmptyMessage,
        ),
      );
    } else {
      body = ListView.separated(
        padding: const EdgeInsets.all(AppSpacing.screen),
        itemCount: charges.length,
        separatorBuilder: (context, index) => const SizedBox(height: AppSpacing.sm),
        itemBuilder: (context, index) {
          final charge = charges[index];
          return AppCard(
            onTap: () async {
              await Navigator.of(context).push<void>(
                MaterialPageRoute(
                  builder: (context) => ChargePaymentPage(
                    chargeId: charge.id,
                    payments: widget.payments,
                  ),
                ),
              );
              if (mounted) await _load();
            },
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  charge.description(language) ?? charge.service ?? '',
                  style: AppTextStyles.sectionTitle,
                ),
                const SizedBox(height: AppSpacing.xs),
                Text(charge.amount.display, style: AppTextStyles.bodyMedium),
                if (charge.trackingNumber != null)
                  Text(charge.trackingNumber!, style: AppTextStyles.bodySmall),
              ],
            ),
          );
        },
      );
    }
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(title: Text(l10n.chargeDue)),
      body: body,
    );
  }
}
