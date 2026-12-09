import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/widgets.dart';
import '../domain/shipment_repository.dart';
import '../domain/shipment_request.dart';
import '../domain/shipment_rules.dart';
import 'shipment_cubit.dart';
import 'shipment_labels.dart';

/// The six-step request form. Pass [draft] to continue a saved draft.
class ShipmentRequestPage extends StatelessWidget {
  const ShipmentRequestPage({
    super.key,
    required this.repository,
    required this.picker,
    this.draft,
  });

  final ShipmentRepository repository;
  final DocumentPicker picker;
  final ShipmentRequest? draft;

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) => ShipmentCubit(repository, picker, draft: draft),
      child: const _FormScaffold(),
    );
  }
}

class _FormScaffold extends StatelessWidget {
  const _FormScaffold();

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return BlocBuilder<ShipmentCubit, ShipmentFormState>(
      builder: (context, state) {
        if (state.status == ShipmentFormStatus.submitted) {
          return _SubmittedView(reference: state.reference!);
        }
        final cubit = context.read<ShipmentCubit>();
        return Scaffold(
          key: const Key('shipment_form'),
          appBar: AppBar(title: Text(l10n.shipNew)),
          body: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 640),
              child: ListView(
                padding: const EdgeInsets.all(AppSpacing.screen),
                children: [
                  _StepHeader(step: state.step),
                  const SizedBox(height: AppSpacing.section),
                  _StepBody(state: state),
                  const SizedBox(height: AppSpacing.betweenCards),
                  _Notice(state: state),
                  const SizedBox(height: AppSpacing.betweenCards),
                  if (state.isReview)
                    PrimaryButton(
                      key: const Key('ship_submit'),
                      label: l10n.shipSubmit,
                      loading: state.status == ShipmentFormStatus.submitting,
                      onPressed: cubit.submit,
                    )
                  else
                    PrimaryButton(
                      key: const Key('ship_next'),
                      label: l10n.shipNext,
                      onPressed: state.busy ? null : cubit.next,
                    ),
                  const SizedBox(height: AppSpacing.sm),
                  Row(
                    children: [
                      if (!state.isFirstStep)
                        Expanded(
                          child: _TallTextButton(
                            key: const Key('ship_back'),
                            label: l10n.shipBack,
                            onPressed: state.busy ? null : cubit.back,
                          ),
                        ),
                      Expanded(
                        child: _TallTextButton(
                          key: const Key('ship_save_draft'),
                          label: l10n.shipSaveDraft,
                          onPressed: state.busy ? null : cubit.saveDraft,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  Text(
                    l10n.shipSampleNote,
                    textAlign: TextAlign.center,
                    style: AppTextStyles.bodySmall,
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}

class _TallTextButton extends StatelessWidget {
  const _TallTextButton({super.key, required this.label, this.onPressed});

  final String label;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) => ConstrainedBox(
        constraints: const BoxConstraints(minHeight: AppSizes.minTouch),
        child: TextButton(onPressed: onPressed, child: Text(label)),
      );
}

class _StepHeader extends StatelessWidget {
  const _StepHeader({required this.step});

  final int step;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          l10n.shipStepOf('${step + 1}', '${ShipmentRules.stepCount}'),
          key: const Key('ship_step_counter'),
          style: AppTextStyles.bodySecondary,
        ),
        const SizedBox(height: AppSpacing.sm),
        LinearProgressIndicator(
          value: (step + 1) / ShipmentRules.stepCount,
          minHeight: 6,
        ),
        const SizedBox(height: AppSpacing.betweenCards),
        Text(
          l10n.stepTitle(step),
          key: const Key('ship_step_title'),
          style: AppTextStyles.heading2,
        ),
      ],
    );
  }
}

/// Error, "draft saved" or failure message under the step.
class _Notice extends StatelessWidget {
  const _Notice({required this.state});

  final ShipmentFormState state;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    String? text;
    var isError = true;
    if (state.error != null) {
      text = l10n.errorLabel(state.error!);
    } else if (state.status == ShipmentFormStatus.failed) {
      text = l10n.shipFailed;
    } else if (state.status == ShipmentFormStatus.draftSaved) {
      text = l10n.shipDraftSaved;
      isError = false;
    }
    if (text == null) return const SizedBox.shrink();
    return Semantics(
      liveRegion: true,
      child: Text(
        text,
        key: Key(isError ? 'ship_error' : 'ship_draft_saved'),
        style: AppTextStyles.bodyMedium
            .copyWith(color: isError ? AppColors.error : null),
      ),
    );
  }
}

class _StepBody extends StatelessWidget {
  const _StepBody({required this.state});

  final ShipmentFormState state;

  @override
  Widget build(BuildContext context) {
    switch (state.step) {
      case ShipmentRules.directionStep:
        return _DirectionStep(request: state.request);
      case ShipmentRules.pathStep:
        return _PathStep(request: state.request);
      case ShipmentRules.servicesStep:
        return _ServicesStep(request: state.request);
      case ShipmentRules.detailsStep:
        return _DetailsStep(request: state.request);
      case ShipmentRules.documentsStep:
        return _DocumentsStep(request: state.request);
      default:
        return _ReviewStep(request: state.request);
    }
  }
}

class _ChoiceTile extends StatelessWidget {
  const _ChoiceTile({
    super.key,
    required this.label,
    required this.selected,
    required this.onTap,
    this.multi = false,
  });

  final String label;
  final bool selected;
  final bool multi;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(AppRadius.card),
          child: Container(
            constraints: const BoxConstraints(minHeight: AppSizes.input),
            padding: const EdgeInsets.symmetric(horizontal: AppSpacing.screen),
            decoration: BoxDecoration(
              border: Border.all(
                color: selected ? AppColors.teal : AppColors.border,
                width: selected ? 2 : 1,
              ),
              borderRadius: BorderRadius.circular(AppRadius.card),
            ),
            child: Row(
              children: [
                Expanded(child: Text(label, style: AppTextStyles.bodyMedium)),
                Icon(
                  multi
                      ? (selected
                          ? Icons.check_box
                          : Icons.check_box_outline_blank)
                      : (selected
                          ? Icons.radio_button_checked
                          : Icons.radio_button_off),
                  color: selected ? AppColors.teal : null,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _DirectionStep extends StatelessWidget {
  const _DirectionStep({required this.request});

  final ShipmentRequest request;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<ShipmentCubit>();
    return Column(
      children: [
        for (final d in ShipmentDirection.values)
          _ChoiceTile(
            key: Key('ship_direction_${d.name}'),
            label: l10n.directionLabel(d),
            selected: request.direction == d,
            onTap: () => cubit.setDirection(d),
          ),
      ],
    );
  }
}

class _PathStep extends StatelessWidget {
  const _PathStep({required this.request});

  final ShipmentRequest request;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    if (!ShipmentRules.usesPath(request.direction)) {
      return Text(
        l10n.shipPathNotApplicable,
        key: const Key('ship_path_na'),
        style: AppTextStyles.bodyMedium,
      );
    }
    final cubit = context.read<ShipmentCubit>();
    return Column(
      children: [
        for (final p in ShipmentPath.values)
          _ChoiceTile(
            key: Key('ship_path_${p.name}'),
            label: l10n.pathLabel(p),
            selected: request.path == p,
            onTap: () => cubit.setPath(p),
          ),
      ],
    );
  }
}

class _ServicesStep extends StatelessWidget {
  const _ServicesStep({required this.request});

  final ShipmentRequest request;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<ShipmentCubit>();
    return Column(
      children: [
        for (final s in ShipmentRules.services)
          _ChoiceTile(
            key: Key('ship_service_${s.id}'),
            label: l10n.serviceLabel(s.id),
            multi: true,
            selected: request.serviceIds.contains(s.id),
            onTap: () => cubit.toggleService(s.id),
          ),
      ],
    );
  }
}

class _DetailsStep extends StatefulWidget {
  const _DetailsStep({required this.request});

  final ShipmentRequest request;

  @override
  State<_DetailsStep> createState() => _DetailsStepState();
}

class _DetailsStepState extends State<_DetailsStep> {
  late final _origin = TextEditingController(text: widget.request.origin);
  late final _destination =
      TextEditingController(text: widget.request.destination);
  late final _goods = TextEditingController(text: widget.request.goods);
  late final _factory = TextEditingController(text: widget.request.factoryName);
  late final _invoice =
      TextEditingController(text: widget.request.invoiceNumber);

  @override
  void dispose() {
    for (final c in [_origin, _destination, _goods, _factory, _invoice]) {
      c.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<ShipmentCubit>();
    final extra = ShipmentRules.needsFactoryAndInvoice(widget.request);
    Widget field(Key key, TextEditingController c, String label,
        void Function(String) onChanged,
        {int lines = 1}) {
      return Padding(
        padding: const EdgeInsets.only(bottom: AppSpacing.betweenCards),
        child: TextField(
          key: key,
          controller: c,
          minLines: lines,
          maxLines: lines,
          decoration: InputDecoration(labelText: label),
          onChanged: onChanged,
        ),
      );
    }

    return Column(
      children: [
        field(const Key('ship_origin'), _origin, l10n.shipOrigin,
            (v) => cubit.setDetails(origin: v)),
        field(const Key('ship_destination'), _destination, l10n.shipDestination,
            (v) => cubit.setDetails(destination: v)),
        field(const Key('ship_goods'), _goods, l10n.shipGoods,
            (v) => cubit.setDetails(goods: v),
            lines: 3),
        if (extra) ...[
          Text(
            l10n.shipFactoryInvoiceNote,
            key: const Key('ship_factory_note'),
            style: AppTextStyles.bodySmall,
          ),
          const SizedBox(height: AppSpacing.sm),
          field(const Key('ship_factory'), _factory, l10n.shipFactory,
              (v) => cubit.setDetails(factoryName: v)),
          field(const Key('ship_invoice'), _invoice, l10n.shipInvoice,
              (v) => cubit.setDetails(invoiceNumber: v)),
        ],
      ],
    );
  }
}

class _DocumentsStep extends StatelessWidget {
  const _DocumentsStep({required this.request});

  final ShipmentRequest request;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<ShipmentCubit>();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(l10n.shipDocumentsHint, style: AppTextStyles.bodySecondary),
        const SizedBox(height: AppSpacing.betweenCards),
        if (request.documents.isEmpty)
          Text(l10n.shipNoDocuments, key: const Key('ship_no_documents')),
        for (final name in request.documents)
          ListTile(
            key: Key('ship_doc_$name'),
            contentPadding: EdgeInsets.zero,
            leading: const Icon(Icons.description_outlined),
            title: Directionality(
              textDirection: TextDirection.ltr,
              child: Text(name, textAlign: TextAlign.start),
            ),
            trailing: IconButton(
              key: Key('ship_doc_remove_$name'),
              tooltip: l10n.shipRemove,
              constraints: const BoxConstraints(
                minWidth: AppSizes.minTouch,
                minHeight: AppSizes.minTouch,
              ),
              icon: const Icon(Icons.close),
              onPressed: () => cubit.removeDocument(name),
            ),
          ),
        const SizedBox(height: AppSpacing.sm),
        ConstrainedBox(
          constraints: const BoxConstraints(minHeight: AppSizes.button),
          child: OutlinedButton.icon(
            key: const Key('ship_add_document'),
            icon: const Icon(Icons.upload_file),
            label: Text(l10n.shipAddDocument),
            onPressed: cubit.addDocument,
          ),
        ),
      ],
    );
  }
}

class _ReviewStep extends StatelessWidget {
  const _ReviewStep({required this.request});

  final ShipmentRequest request;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final notSet = l10n.shipNotSet;
    final rows = <(String, String)>[
      (
        l10n.shipStepDirection,
        request.direction == null
            ? notSet
            : l10n.directionLabel(request.direction!),
      ),
      if (ShipmentRules.usesPath(request.direction))
        (
          l10n.shipStepPath,
          request.path == null ? notSet : l10n.pathLabel(request.path!),
        ),
      (
        l10n.shipStepServices,
        request.serviceIds.isEmpty
            ? notSet
            : request.serviceIds.map(l10n.serviceLabel).join('، '),
      ),
      (l10n.shipOrigin, request.origin.isEmpty ? notSet : request.origin),
      (
        l10n.shipDestination,
        request.destination.isEmpty ? notSet : request.destination,
      ),
      (l10n.shipGoods, request.goods.isEmpty ? notSet : request.goods),
      if (ShipmentRules.needsFactoryAndInvoice(request)) ...[
        (
          l10n.shipFactory,
          request.factoryName.isEmpty ? notSet : request.factoryName,
        ),
        (
          l10n.shipInvoice,
          request.invoiceNumber.isEmpty ? notSet : request.invoiceNumber,
        ),
      ],
      (
        l10n.shipStepDocuments,
        request.documents.isEmpty ? notSet : request.documents.join(', '),
      ),
    ];
    return Column(
      key: const Key('ship_review'),
      children: [
        for (final (label, value) in rows)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.betweenCards),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  flex: 2,
                  child: Text(label, style: AppTextStyles.bodySecondary),
                ),
                Expanded(
                  flex: 3,
                  child: Text(value, style: AppTextStyles.bodyMedium),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

class _SubmittedView extends StatelessWidget {
  const _SubmittedView({required this.reference});

  final String reference;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Scaffold(
      key: const Key('shipment_submitted'),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 420),
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.section),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.check_circle_outline, size: 64),
                const SizedBox(height: AppSpacing.betweenCards),
                Text(l10n.shipSubmittedTitle, style: AppTextStyles.heading2),
                const SizedBox(height: AppSpacing.sm),
                Text(
                  l10n.shipSubmittedBody(reference),
                  key: const Key('ship_reference'),
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: AppSpacing.sm),
                Text(
                  l10n.shipSampleNote,
                  textAlign: TextAlign.center,
                  style: AppTextStyles.bodySmall,
                ),
                const SizedBox(height: AppSpacing.section),
                PrimaryButton(
                  key: const Key('ship_back_home'),
                  label: l10n.shipBackHome,
                  onPressed: () => Navigator.of(context).maybePop(),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
