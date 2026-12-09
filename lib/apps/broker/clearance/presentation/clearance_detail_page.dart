import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../shared/transport/presentation/transport_widgets.dart';
import '../domain/clearance.dart';
import '../domain/clearance_rules.dart';
import 'clearance_cubit.dart';
import 'clearance_labels.dart';

/// One clearance request: review each document, set the duties, confirm.
class ClearanceDetailPage extends StatelessWidget {
  const ClearanceDetailPage({super.key, required this.caseId});

  final String caseId;

  Future<void> _assess(BuildContext context) async {
    final l10n = context.l10n;
    final cubit = context.read<ClearanceCubit>();
    final price = await askPrice(
      context,
      title: l10n.brkAssessTitle,
      label: l10n.brkDutiesLabel,
      sendLabel: l10n.brkAssessSend,
    );
    if (price == null) return;
    await cubit.run((r) => r.assessDuties(caseId, price));
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<ClearanceCubit>();
    return BlocBuilder<ClearanceCubit, ClearanceState>(
      builder: (context, state) {
        final c = state.byId(caseId);
        return Scaffold(
          key: const Key('clearance_detail'),
          appBar: AppBar(title: Text(l10n.brkTitle)),
          body: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 640),
              child: c == null
                  ? const CircularProgressIndicator()
                  : ListView(
                      padding: const EdgeInsets.all(AppSpacing.screen),
                      children: [
                        Directionality(
                          textDirection: TextDirection.ltr,
                          child: Text(
                            c.reference,
                            textAlign: TextAlign.start,
                            style: AppTextStyles.heading3,
                          ),
                        ),
                        Text(c.goods),
                        const SizedBox(height: AppSpacing.sm),
                        Text(
                          l10n.clearanceStatusLabel(c.status),
                          key: const Key('clearance_status'),
                          style: AppTextStyles.bodySecondary,
                        ),
                        if (state.error != null)
                          Padding(
                            padding: const EdgeInsets.only(top: AppSpacing.sm),
                            child: Text(
                              l10n.clearanceErrorLabel(state.error!),
                              key: const Key('clearance_error'),
                              style: AppTextStyles.bodyMedium
                                  .copyWith(color: AppColors.error),
                            ),
                          ),
                        const SizedBox(height: AppSpacing.section),
                        Text(
                          l10n.brkDocuments,
                          style: AppTextStyles.sectionTitle,
                        ),
                        for (final d in c.documents)
                          Card(
                            key: Key('doc_${d.name}'),
                            child: Padding(
                              padding: const EdgeInsets.all(AppSpacing.screen),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Directionality(
                                    textDirection: TextDirection.ltr,
                                    child: Text(d.name),
                                  ),
                                  Text(
                                    l10n.documentReviewLabel(d.review),
                                    key: Key('doc_status_${d.name}'),
                                    style: AppTextStyles.bodySecondary,
                                  ),
                                  if (ClearanceRules.canReview(c)) ...[
                                    const SizedBox(height: AppSpacing.sm),
                                    Wrap(
                                      spacing: AppSpacing.sm,
                                      runSpacing: AppSpacing.sm,
                                      children: [
                                        TaskButton(
                                          key: Key('doc_accept_${d.name}'),
                                          primary: true,
                                          label: l10n.brkAcceptDoc,
                                          onPressed: () => cubit.run(
                                            (r) => r.reviewDocument(
                                              c.id,
                                              d.name,
                                              accept: true,
                                            ),
                                          ),
                                        ),
                                        TaskButton(
                                          key: Key('doc_reject_${d.name}'),
                                          label: l10n.brkRejectDoc,
                                          onPressed: () => cubit.run(
                                            (r) => r.reviewDocument(
                                              c.id,
                                              d.name,
                                              accept: false,
                                            ),
                                          ),
                                        ),
                                      ],
                                    ),
                                  ],
                                ],
                              ),
                            ),
                          ),
                        const SizedBox(height: AppSpacing.section),
                        Row(
                          children: [
                            Text('${l10n.brkDutiesLabel}: '),
                            if (c.duties == null)
                              Text(
                                l10n.brkDutiesNotSet,
                                key: const Key('duties_value'),
                              )
                            else
                              PriceText(
                                c.duties!,
                                key: const Key('duties_value'),
                              ),
                          ],
                        ),
                        const SizedBox(height: AppSpacing.betweenCards),
                        if (c.status == ClearanceStatus.documentsReview ||
                            c.status == ClearanceStatus.awaitingDocuments) ...[
                          if (!ClearanceRules.canAssessDuties(c))
                            Text(
                              l10n.brkNeedDocs,
                              key: const Key('need_docs_note'),
                              style: AppTextStyles.bodySmall,
                            ),
                          const SizedBox(height: AppSpacing.sm),
                          ElevatedButton(
                            key: const Key('assess_duties'),
                            style: ElevatedButton.styleFrom(
                              minimumSize:
                                  const Size.fromHeight(AppSizes.button),
                            ),
                            onPressed: ClearanceRules.canAssessDuties(c)
                                ? () => _assess(context)
                                : null,
                            child: Text(l10n.brkAssess),
                          ),
                        ],
                        if (c.status == ClearanceStatus.dutiesAssessed)
                          ElevatedButton(
                            key: const Key('confirm_clearance'),
                            style: ElevatedButton.styleFrom(
                              minimumSize:
                                  const Size.fromHeight(AppSizes.button),
                            ),
                            onPressed: ClearanceRules.canClear(c)
                                ? () => cubit.run((r) => r.markCleared(c.id))
                                : null,
                            child: Text(l10n.brkClear),
                          ),
                        if (c.status == ClearanceStatus.cleared)
                          Text(
                            l10n.brkClearedNote,
                            key: const Key('cleared_note'),
                            textAlign: TextAlign.center,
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
