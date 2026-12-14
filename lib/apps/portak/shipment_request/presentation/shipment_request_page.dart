import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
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
          appBar: _FormHeader(
            onClose: () => Navigator.of(context).maybePop(),
            onNext: state.isReview || state.busy ? null : cubit.next,
          ),
          body: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 640),
              child: ListView(
                padding: const EdgeInsets.all(AppSpacing.screen),
                children: [
                  _StepHeader(step: state.step),
                  const SizedBox(height: AppSpacing.section),
                  _StepBody(state: state),
                  if (state.isReview) ...[
                    const SizedBox(height: AppSpacing.betweenCards),
                    const _QuoteNotice(),
                  ],
                  const SizedBox(height: AppSpacing.betweenCards),
                  _Notice(state: state),
                ],
              ),
            ),
          ),
          // The design keeps the call to action in a bar at the foot of every
          // step. The last step has the one button only; the others also carry
          // back and save-draft under it.
          bottomNavigationBar: state.isReview
              ? _ReviewBar(
                  key: const Key('ship_review_bar'),
                  label: l10n.shipCreateQuote,
                  loading: state.status == ShipmentFormStatus.submitting,
                  onSubmit: cubit.submit,
                )
              : _StepFooter(
                  key: const Key('ship_step_footer'),
                  nextLabel: l10n.shipNext,
                  backLabel: state.isFirstStep ? null : l10n.shipBack,
                  saveLabel: l10n.shipSaveDraft,
                  note: l10n.shipSampleNote,
                  busy: state.busy,
                  onNext: cubit.next,
                  onBack: cubit.back,
                  onSaveDraft: cubit.saveDraft,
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

/// The design's own header: a close control on one edge, the title and the
/// autosave line in the middle, and a circled chevron on the other edge.
class _FormHeader extends StatelessWidget implements PreferredSizeWidget {
  const _FormHeader({required this.onClose, required this.onNext});

  final VoidCallback onClose;
  final VoidCallback? onNext;

  @override
  Size get preferredSize => const Size.fromHeight(64);

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Container(
      color: AppColors.surface,
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
          child: Row(
            children: [
              _HeaderButton(
                key: const Key('ship_close'),
                icon: LucideIcons.x,
                onTap: onClose,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      l10n.shipHeaderTitle,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 15,
                        fontWeight: FontWeight.w800,
                        height: 1.4,
                        color: AppColors.navy,
                      ),
                    ),
                    Text(
                      l10n.shipHeaderAutosave,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 10,
                        fontWeight: FontWeight.w500,
                        height: 1.5,
                        color: AppColors.textSecondary,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              _HeaderButton(
                key: const Key('ship_header_next'),
                icon: LucideIcons.chevronRight,
                filled: true,
                onTap: onNext,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _HeaderButton extends StatelessWidget {
  const _HeaderButton({
    super.key,
    required this.icon,
    required this.onTap,
    this.filled = false,
  });

  final LucideIconData icon;
  final VoidCallback? onTap;
  final bool filled;

  @override
  Widget build(BuildContext context) {
    final enabled = onTap != null;
    return Material(
      color: filled ? AppColors.navy : const Color(0xFFF1F5F9),
      shape: const CircleBorder(),
      child: InkWell(
        customBorder: const CircleBorder(),
        onTap: onTap,
        child: SizedBox(
          width: 36,
          height: 36,
          child: LucideIcon(
            icon,
            size: 18,
            color: filled
                ? (enabled ? AppColors.surface : const Color(0x66FFFFFF))
                : AppColors.navy,
            flipForRtl: true,
          ),
        ),
      ),
    );
  }
}

/// The six-part bar the design uses instead of one continuous line.
class _StepBar extends StatelessWidget {
  const _StepBar({required this.step});

  final int step;

  @override
  Widget build(BuildContext context) {
    return Row(
      key: const Key('ship_step_bar'),
      children: [
        for (var i = 0; i < ShipmentRules.stepCount; i++) ...[
          if (i > 0) const SizedBox(width: 4),
          Expanded(
            child: Container(
              height: 4,
              decoration: BoxDecoration(
                color: i <= step ? AppColors.teal : AppColors.border,
                borderRadius: BorderRadius.circular(999),
              ),
            ),
          ),
        ],
      ],
    );
  }
}

/// The amber line under the summary: a request is not a confirmed price.
class _QuoteNotice extends StatelessWidget {
  const _QuoteNotice();

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const Key('ship_quote_notice'),
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: AppColors.warningTint,
        border: Border.all(color: const Color(0x4DF59E0B)),
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Text(
        context.l10n.shipQuoteNotice,
        style: const TextStyle(
          fontFamily: AppFonts.primary,
          fontSize: 12,
          fontWeight: FontWeight.w600,
          height: 1.6,
          color: AppColors.warningText,
        ),
      ),
    );
  }
}

/// The foot of the earlier steps: the next button, back and save-draft, and
/// the sample-data note, kept out of the scrolling body so they are always
/// reachable.
class _StepFooter extends StatelessWidget {
  const _StepFooter({
    super.key,
    required this.nextLabel,
    required this.backLabel,
    required this.saveLabel,
    required this.note,
    required this.busy,
    required this.onNext,
    required this.onBack,
    required this.onSaveDraft,
  });

  final String nextLabel;
  final String? backLabel;
  final String saveLabel;
  final String note;
  final bool busy;
  final VoidCallback onNext;
  final VoidCallback onBack;
  final VoidCallback onSaveDraft;

  @override
  Widget build(BuildContext context) {
    final back = backLabel;
    return Container(
      decoration: const BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: Color(0xFFE4EAF1))),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              PrimaryButton(
                key: const Key('ship_next'),
                label: nextLabel,
                onPressed: busy ? null : onNext,
              ),
              Row(
                children: [
                  if (back != null)
                    Expanded(
                      child: _TallTextButton(
                        key: const Key('ship_back'),
                        label: back,
                        onPressed: busy ? null : onBack,
                      ),
                    ),
                  Expanded(
                    child: _TallTextButton(
                      key: const Key('ship_save_draft'),
                      label: saveLabel,
                      onPressed: busy ? null : onSaveDraft,
                    ),
                  ),
                ],
              ),
              Text(
                note,
                textAlign: TextAlign.center,
                style: AppTextStyles.bodySmall,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The single call to action of the review step, in its own bar.
class _ReviewBar extends StatelessWidget {
  const _ReviewBar({
    super.key,
    required this.label,
    required this.loading,
    required this.onSubmit,
  });

  final String label;
  final bool loading;
  final VoidCallback onSubmit;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: Color(0xFFE4EAF1))),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
          child: PrimaryButton(
            key: const Key('ship_submit'),
            label: label,
            loading: loading,
            onPressed: onSubmit,
          ),
        ),
      ),
    );
  }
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
        _StepBar(step: step),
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
          Text(l10n.shipCargoType, style: AppTextStyles.bodySecondary),
          const SizedBox(height: AppSpacing.sm),
          for (final id in const ['general', 'food', 'building', 'other'])
            _ChoiceTile(
              key: Key('ship_cargo_$id'),
              label: l10n.cargoLabel(id),
              selected: widget.request.cargoTypeId == id,
              onTap: () => cubit.setDetails(cargoTypeId: id),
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
    final lang = Localizations.localeOf(context).languageCode;
    final origin = request.origin.isEmpty
        ? null
        : l10n.placeLabel(request.origin, lang);
    final destination = request.destination.isEmpty
        ? null
        : l10n.placeLabel(request.destination, lang);
    // The cargo type is the app's own vocabulary, so it reads in both
    // languages; a typed description is the fallback when none is chosen.
    final cargo = request.cargoTypeId != null
        ? l10n.cargoLabel(request.cargoTypeId!)
        : (request.goods.isEmpty ? null : request.goods);
    // The design's own bundle copy, used as the summary headline.
    final title = request.path != null
        ? l10n.shipBundlePortToWarehouse
        : l10n.shipCustomRequest;
    final details = <(String, String)>[
      if (request.factoryName.isNotEmpty) (l10n.shipFactory, request.factoryName),
      if (request.invoiceNumber.isNotEmpty)
        (l10n.shipInvoice, request.invoiceNumber),
      if (request.documents.isNotEmpty)
        (l10n.shipStepDocuments, request.documents.join(', ')),
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _SummaryCard(
          request: request,
          title: title,
          origin: origin,
          destination: destination,
          cargo: cargo,
        ),
        // The design's card carries the headline only; the values the customer
        // typed are listed under it so the last step can still be checked.
        if (details.isNotEmpty) ...[
          const SizedBox(height: AppSpacing.betweenCards),
          for (final (label, value) in details)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.sm),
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
      ],
    );
  }
}

/// One value inside the summary line. Its direction comes from the text, so a
/// Latin place inside an Arabic card keeps its letters in order.
class _FactRun extends StatelessWidget {
  const _FactRun(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: RegExp(r'[\u0600-\u06FF]').hasMatch(text)
          ? TextDirection.rtl
          : TextDirection.ltr,
      child: Text(
        text,
        style: const TextStyle(
          fontFamily: AppFonts.primary,
          fontSize: 12,
          fontWeight: FontWeight.w500,
          height: 1.6,
          color: Color(0xB3FFFFFF),
        ),
      ),
    );
  }
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({
    required this.request,
    required this.title,
    required this.origin,
    required this.destination,
    required this.cargo,
  });

  final ShipmentRequest request;
  final String title;
  final String? origin;
  final String? destination;
  final String? cargo;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final services = request.serviceIds;
    return Container(
      key: const Key('ship_review'),
      width: double.infinity,
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        gradient: AppColors.headerGradient,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              if (request.direction != null)
                Container(
                  key: const Key('ship_review_direction'),
                  padding:
                      const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                  decoration: BoxDecoration(
                    color: const Color(0x2E19B8DB),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(
                    l10n.directionLabel(request.direction!),
                    style: const TextStyle(
                      fontFamily: AppFonts.primary,
                      fontSize: 11,
                      fontWeight: FontWeight.w700,
                      height: 1.5,
                      color: Color(0xFF7FE3F5),
                    ),
                  ),
                ),
              const Spacer(),
              Text(
                l10n.shipReviewDraftTag,
                style: const TextStyle(
                  fontFamily: AppFonts.primary,
                  fontSize: 11,
                  fontWeight: FontWeight.w500,
                  height: 1.5,
                  color: Color(0x99FFFFFF),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            title,
            key: const Key('ship_review_title'),
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 19,
              fontWeight: FontWeight.w800,
              height: 1.4,
              color: AppColors.surface,
            ),
          ),
          if (origin != null || destination != null || cargo != null) ...[
            const SizedBox(height: 4),
            Wrap(
              key: const Key('ship_review_facts'),
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 4,
              runSpacing: 2,
              children: [
                if (origin != null) _FactRun(origin!),
                if (origin != null && destination != null)
                  // Points along the reading direction, never hardcoded.
                  const LucideIcon(
                    LucideIcons.chevronRight,
                    size: 12,
                    color: Color(0xB3FFFFFF),
                    flipForRtl: true,
                  ),
                if (destination != null) _FactRun(destination!),
                if (cargo != null) ...[
                  const _FactRun('\u00b7'),
                  _FactRun(cargo!),
                ],
              ],
            ),
          ],
          const SizedBox(height: 12),
          const Divider(height: 1, color: Color(0x1FFFFFFF)),
          const SizedBox(height: 12),
          if (services.isNotEmpty)
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [
                for (final id in services)
                  Container(
                    key: Key('ship_review_service_$id'),
                    padding: const EdgeInsets.symmetric(
                        horizontal: 10, vertical: 4),
                    decoration: BoxDecoration(
                      color: const Color(0x1FFFFFFF),
                      borderRadius: BorderRadius.circular(999),
                    ),
                    child: Text(
                      l10n.serviceLabel(id),
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                        height: 1.5,
                        color: Color(0xE6FFFFFF),
                      ),
                    ),
                  ),
              ],
            ),
          if (services.contains('customsClearance')) ...[
            const SizedBox(height: 10),
            Row(
              children: [
                const LucideIcon(
                  LucideIcons.shieldCheck,
                  size: 14,
                  color: Color(0xFF7FE3F5),
                ),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(
                    l10n.shipManagedByPortak,
                    key: const Key('ship_review_managed'),
                    style: const TextStyle(
                      fontFamily: AppFonts.primary,
                      fontSize: 11,
                      fontWeight: FontWeight.w600,
                      height: 1.5,
                      color: Color(0xCCFFFFFF),
                    ),
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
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
