import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../domain/trip.dart';
import 'trip_labels.dart';
import 'trips_cubit.dart';

/// The driver's trips and, for each, the stages and the next step.
class TripsPage extends StatelessWidget {
  const TripsPage({
    super.key,
    required this.repository,
    required this.driverId,
  });

  final TripRepository repository;
  final String driverId;

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) => TripsCubit(repository, driverId)..load(),
      child: const _TripsView(),
    );
  }
}

class _TripsView extends StatelessWidget {
  const _TripsView();

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Scaffold(
      key: const Key('trips_page'),
      appBar: AppBar(title: Text(l10n.tripTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: BlocBuilder<TripsCubit, TripsState>(
            builder: (context, state) {
              if (state.loading) return const CircularProgressIndicator();
              if (state.loadFailed) {
                return TextButton(
                  key: const Key('trips_retry'),
                  onPressed: context.read<TripsCubit>().load,
                  child: Text(l10n.trackRetry),
                );
              }
              if (state.trips.isEmpty) {
                return Text(l10n.tripEmpty, key: const Key('trips_empty'));
              }
              return ListView(
                padding: const EdgeInsets.all(AppSpacing.screen),
                children: [
                  for (final t in state.trips)
                    Card(
                      child: ListTile(
                        key: Key('trip_${t.id}'),
                        minTileHeight: AppSizes.input,
                        title: Directionality(
                          textDirection: TextDirection.ltr,
                          child: Text(t.reference, textAlign: TextAlign.start),
                        ),
                        subtitle: Text(
                          '${l10n.trackRoute(t.origin, t.destination)}\n'
                          '${l10n.tripStepLabel(t.step)}',
                        ),
                        isThreeLine: true,
                        trailing: const Icon(Icons.chevron_right),
                        onTap: () => Navigator.of(context).push<void>(
                          MaterialPageRoute(
                            builder: (_) => BlocProvider.value(
                              value: context.read<TripsCubit>(),
                              child: TripDetailPage(tripId: t.id),
                            ),
                          ),
                        ),
                      ),
                    ),
                  const SizedBox(height: AppSpacing.sm),
                  Text(l10n.tripSampleNote, style: AppTextStyles.bodySmall),
                ],
              );
            },
          ),
        ),
      ),
    );
  }
}

class TripDetailPage extends StatelessWidget {
  const TripDetailPage({super.key, required this.tripId});

  final String tripId;

  Future<void> _deliver(BuildContext context) async {
    final cubit = context.read<TripsCubit>();
    final proof = await showProofOfDeliveryDialog(context);
    if (proof == null) return;
    await cubit.run((r) => r.deliver(tripId, proof));
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cubit = context.read<TripsCubit>();
    return BlocBuilder<TripsCubit, TripsState>(
      builder: (context, state) {
        final trip = state.byId(tripId);
        return Scaffold(
          key: const Key('trip_detail'),
          appBar: AppBar(title: Text(l10n.tripTitle)),
          body: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 640),
              child: trip == null
                  ? const CircularProgressIndicator()
                  : ListView(
                      padding: const EdgeInsets.all(AppSpacing.screen),
                      children: [
                        Text(
                          l10n.trackRoute(trip.origin, trip.destination),
                          style: AppTextStyles.heading3,
                        ),
                        const SizedBox(height: AppSpacing.section),
                        Text(l10n.tripStages, style: AppTextStyles.sectionTitle),
                        for (final s in TripStep.values)
                          ListTile(
                            key: Key('step_${s.name}'),
                            contentPadding: EdgeInsets.zero,
                            leading: Icon(
                              s.index <= trip.step.index
                                  ? Icons.check_circle
                                  : Icons.radio_button_unchecked,
                            ),
                            title: Text(l10n.tripStepLabel(s)),
                          ),
                        if (state.error != null)
                          Text(
                            l10n.tripErrNotAllowed,
                            key: const Key('trip_error'),
                            style: AppTextStyles.bodyMedium
                                .copyWith(color: AppColors.error),
                          ),
                        const SizedBox(height: AppSpacing.betweenCards),
                        if (trip.proof != null)
                          Text(
                            l10n.tripProofSaved(trip.proof!.recipientName),
                            key: const Key('trip_proof_saved'),
                          )
                        else if (trip.nextStep != null)
                          ElevatedButton(
                            key: const Key('trip_next'),
                            style: ElevatedButton.styleFrom(
                              minimumSize:
                                  const Size.fromHeight(AppSizes.button),
                            ),
                            onPressed: trip.nextNeedsProof
                                ? () => _deliver(context)
                                : () => cubit.run((r) => r.advance(trip.id)),
                            child: Text(
                              trip.nextNeedsProof
                                  ? l10n.tripConfirmDelivery
                                  : l10n.tripNextStep(
                                      l10n.tripStepLabel(trip.nextStep!),
                                    ),
                            ),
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

/// The proof-of-delivery form, shared by the trip screen and the task detail so
/// a driver fills the same fields wherever delivery is confirmed.
Future<ProofOfDelivery?> showProofOfDeliveryDialog(BuildContext context) {
  return showDialog<ProofOfDelivery>(
    context: context,
    barrierDismissible: false,
    builder: (_) => const _ProofDialog(),
  );
}

class _ProofDialog extends StatefulWidget {
  const _ProofDialog();

  @override
  State<_ProofDialog> createState() => _ProofDialogState();
}

class _ProofDialogState extends State<_ProofDialog> {
  final TextEditingController _recipient = TextEditingController();
  final TextEditingController _note = TextEditingController();
  String? _photo;
  bool _invalid = false;
  int _photos = 0;

  @override
  void dispose() {
    _recipient.dispose();
    _note.dispose();
    super.dispose();
  }

  void _send() {
    if (_recipient.text.trim().isEmpty) {
      setState(() => _invalid = true);
      return;
    }
    Navigator.of(context).pop(
      ProofOfDelivery(
        recipientName: _recipient.text.trim(),
        note: _note.text.trim(),
        photoName: _photo,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return AlertDialog(
      key: const Key('proof_dialog'),
      title: Text(l10n.tripProofTitle),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              key: const Key('proof_recipient'),
              controller: _recipient,
              decoration: InputDecoration(
                labelText: l10n.tripRecipient,
                errorText: _invalid ? l10n.tripErrRecipient : null,
              ),
            ),
            const SizedBox(height: AppSpacing.sm),
            TextField(
              key: const Key('proof_note'),
              controller: _note,
              decoration: InputDecoration(labelText: l10n.tripProofNote),
            ),
            const SizedBox(height: AppSpacing.sm),
            OutlinedButton.icon(
              key: const Key('proof_photo'),
              style: OutlinedButton.styleFrom(
                minimumSize: const Size.fromHeight(AppSizes.minTouch),
              ),
              icon: const LucideIcon(LucideIcons.camera, size: 18),
              label: Text(
                _photo == null
                    ? l10n.tripAddPhoto
                    : l10n.tripPhotoAdded(_photo!),
              ),
              // A made-up file name; the real camera comes with the storage
              // decision.
              onPressed: () =>
                  setState(() => _photo = 'delivery_sample_${++_photos}.jpg'),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          key: const Key('proof_cancel'),
          style: TextButton.styleFrom(
            minimumSize: const Size(AppSizes.minTouch, AppSizes.minTouch),
          ),
          onPressed: () => Navigator.of(context).pop(),
          child: Text(l10n.trCancel),
        ),
        ElevatedButton(
          key: const Key('proof_send'),
          style: ElevatedButton.styleFrom(
            minimumSize: const Size(AppSizes.minTouch, AppSizes.minTouch),
          ),
          onPressed: _send,
          child: Text(l10n.tripConfirmDelivery),
        ),
      ],
    );
  }
}
