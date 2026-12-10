import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/app/app_config.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/layout/layout.dart';
import '../../../../core/theme/theme.dart';
import '../../../../core/widgets/widgets.dart';
import '../../../../shared/auth/auth.dart';
import '../domain/shipment_repository.dart';
import '../domain/shipment_request.dart';
import '../../tracking/domain/tracking.dart';
import '../../tracking/presentation/shipments_page.dart';
import '../../account/domain/account.dart';
import '../../account/presentation/account_pages.dart';
import '../../wallet/domain/wallet.dart';
import '../../wallet/presentation/wallet_page.dart';
import 'shipment_labels.dart';
import 'shipment_request_page.dart';

/// Signed-in home of the Portak build for now: start a request, continue or
/// delete a draft, sign out. Tracking and the rest come in later stages.
class PortakHomePage extends StatefulWidget {
  const PortakHomePage({
    super.key,
    required this.config,
    required this.session,
    required this.repository,
    required this.picker,
    required this.tracking,
    required this.wallet,
    required this.account,
  });

  final AppConfig config;
  final AuthSession session;
  final ShipmentRepository repository;
  final DocumentPicker picker;
  final TrackingRepository tracking;
  final WalletRepository wallet;
  final AccountRepository account;

  @override
  State<PortakHomePage> createState() => _PortakHomePageState();
}

class _PortakHomePageState extends State<PortakHomePage> {
  List<ShipmentRequest>? _drafts;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final drafts = await widget.repository.drafts();
    if (mounted) setState(() => _drafts = drafts);
  }

  Future<void> _open([ShipmentRequest? draft]) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => ShipmentRequestPage(
          repository: widget.repository,
          picker: widget.picker,
          draft: draft,
        ),
      ),
    );
    if (mounted) await _load();
  }

  String _draftTitle(AppLocalizations l10n, ShipmentRequest d) {
    final parts = <String>[
      if (d.direction != null) l10n.directionLabel(d.direction!),
      if (d.origin.isNotEmpty) d.origin,
      if (d.destination.isNotEmpty) d.destination,
    ];
    return parts.isEmpty ? l10n.shipUntitledDraft : parts.join(' · ');
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final drafts = _drafts;
    return AdaptiveShell(
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: ListView(
            key: const Key('portak_home'),
            padding: const EdgeInsets.all(AppSpacing.section),
            children: [
              Text(l10n.shipHomeTitle, style: AppTextStyles.heading2),
              const SizedBox(height: AppSpacing.sm),
              Text(
                l10n.signedInAs(widget.session.displayName),
                key: const Key('signed_in_as'),
                style: AppTextStyles.bodySecondary,
              ),
              const SizedBox(height: AppSpacing.section),
              PrimaryButton(
                key: const Key('ship_new'),
                label: l10n.shipNew,
                onPressed: _open,
              ),
              const SizedBox(height: AppSpacing.sm),
              OutlinedButton(
                key: const Key('nav_tracking'),
                style: OutlinedButton.styleFrom(
                  minimumSize: const Size.fromHeight(AppSizes.button),
                ),
                onPressed: () => Navigator.of(context).push<void>(
                  MaterialPageRoute(
                    builder: (_) => ShipmentsPage(
                      tracking: widget.tracking,
                      wallet: widget.wallet,
                    ),
                  ),
                ),
                child: Text(l10n.navTracking),
              ),
              const SizedBox(height: AppSpacing.sm),
              OutlinedButton(
                key: const Key('nav_wallet'),
                style: OutlinedButton.styleFrom(
                  minimumSize: const Size.fromHeight(AppSizes.button),
                ),
                onPressed: () => Navigator.of(context).push<void>(
                  MaterialPageRoute(
                    builder: (_) => WalletPage(wallet: widget.wallet),
                  ),
                ),
                child: Text(l10n.navWallet),
              ),
              const SizedBox(height: AppSpacing.sm),
              OutlinedButton(
                key: const Key('nav_account'),
                style: OutlinedButton.styleFrom(
                  minimumSize: const Size.fromHeight(AppSizes.button),
                ),
                onPressed: () {
                  final auth = context.read<AuthCubit>();
                  Navigator.of(context).push<void>(
                    MaterialPageRoute(
                      builder: (_) => AccountPage(
                        session: widget.session,
                        repository: widget.account,
                        onSignOut: auth.signOut,
                      ),
                    ),
                  );
                },
                child: Text(l10n.accNav),
              ),
              const SizedBox(height: AppSpacing.section),
              Text(l10n.shipDrafts, style: AppTextStyles.sectionTitle),
              const SizedBox(height: AppSpacing.sm),
              if (drafts == null)
                const Center(child: CircularProgressIndicator())
              else if (drafts.isEmpty)
                Text(l10n.shipNoDrafts, key: const Key('ship_no_drafts'))
              else
                for (final d in drafts)
                  ListTile(
                    key: Key('ship_draft_${d.id}'),
                    contentPadding: EdgeInsets.zero,
                    minTileHeight: AppSizes.input,
                    title: Text(_draftTitle(l10n, d)),
                    onTap: () => _open(d),
                    trailing: IconButton(
                      key: Key('ship_draft_delete_${d.id}'),
                      tooltip: l10n.shipDeleteDraft,
                      constraints: const BoxConstraints(
                        minWidth: AppSizes.minTouch,
                        minHeight: AppSizes.minTouch,
                      ),
                      icon: const Icon(Icons.delete_outline),
                      onPressed: () async {
                        await widget.repository.deleteDraft(d.id!);
                        await _load();
                      },
                    ),
                  ),
              const SizedBox(height: AppSpacing.section),
              Center(
                child: ConstrainedBox(
                  constraints:
                      const BoxConstraints(minHeight: AppSizes.minTouch),
                  child: TextButton(
                    key: const Key('sign_out'),
                    onPressed: () => context.read<AuthCubit>().signOut(),
                    child: Text(l10n.signOut),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
