import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/app/app_config.dart';
import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';
import '../../../../shared/auth/auth.dart';
import '../../../../core/l10n/locale_cubit.dart';
import '../../../../core/widgets/app_kit.dart';
import '../../home/presentation/portak_drawer.dart';
import '../../home/presentation/portak_home_view.dart';
import '../../../../shared/notifications/notifications.dart';
import '../../wallet/domain/charges.dart';
import '../../wallet/presentation/charge_payment_page.dart';
import '../domain/shipment_repository.dart';
import '../domain/shipment_request.dart';
import '../../tracking/domain/tracking.dart';
import '../../tracking/presentation/shipment_detail_page.dart';
import '../../tracking/presentation/shipments_page.dart';
import '../../account/domain/account.dart';
import '../../account/presentation/account_pages.dart';
import '../../wallet/domain/wallet.dart';
import '../../wallet/presentation/wallet_page.dart';
import 'shipment_labels.dart';
import 'shipment_request_page.dart';

/// Signed-in home of the Portak build, laid out to the Portak Figma reference:
/// header, counters, new-request card, quick actions, the active shipment and
/// the latest shipments. Everything shown comes from the mock repositories
/// that are already wired to the shell.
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
    this.apiRequestPage,
    this.notifications,
    this.payments,
  });

  final AppConfig config;
  final AuthSession session;
  final ShipmentRepository repository;
  final DocumentPicker picker;
  final TrackingRepository tracking;
  final WalletRepository wallet;
  final AccountRepository account;

  /// The published-form request flow. Null on a build with no server, where
  /// the sample wizard below is what runs.
  final Widget Function()? apiRequestPage;

  /// The notification list and the charges to pay; both need a server.
  final NotificationRepository? notifications;
  final ChargePaymentRepository? payments;

  @override
  State<PortakHomePage> createState() => _PortakHomePageState();
}

class _PortakHomePageState extends State<PortakHomePage> {
  final GlobalKey<ScaffoldState> _scaffoldKey = GlobalKey<ScaffoldState>();

  /// The tab shown inside the shell. The bottom bar stays on screen for all
  /// five, as the design draws it.
  int _tab = 0;
  List<ShipmentRequest>? _drafts;
  List<TrackedShipment>? _shipments;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final drafts = await widget.repository.drafts();
    List<TrackedShipment>? shipments;
    try {
      shipments = await widget.tracking.shipments();
    } catch (_) {
      shipments = null;
    }
    if (!mounted) return;
    setState(() {
      _drafts = drafts;
      _shipments = shipments;
    });
  }

  Future<void> _open([ShipmentRequest? draft]) async {
    final apiPage = widget.apiRequestPage;
    if (apiPage != null && draft == null) {
      await Navigator.of(context).push<void>(
        MaterialPageRoute(builder: (_) => apiPage()),
      );
      if (mounted) await _load();
      return;
    }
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

  Future<void> _openTracking() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => ShipmentsPage(
          tracking: widget.tracking,
          wallet: widget.wallet,
          onCreate: _open,
        ),
      ),
    );
    if (mounted) await _load();
  }

  Future<void> _openShipment(TrackedShipment shipment) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => ShipmentDetailPage(
          shipmentId: shipment.id,
          tracking: widget.tracking,
          wallet: widget.wallet,
        ),
      ),
    );
    if (mounted) await _load();
  }

  /// The tracking tab opens the shipment being tracked, as the reference does;
  /// with nothing in flight it falls back to the full list.
  Future<void> _openActiveTracking() async {
    final shipments = _shipments ?? const <TrackedShipment>[];
    final active =
        shipments.where((s) => s.status != TrackingStatus.delivered).toList();
    if (active.isEmpty) return _openTracking();
    return _openShipment(active.first);
  }

  void _comingSoon() {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(context.l10n.featureComingSoon)),
    );
  }

  Future<void> _openWallet() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => WalletPage(wallet: widget.wallet),
      ),
    );
  }

  Future<void> _openAccount() async {
    final auth = context.read<AuthCubit>();
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => AccountPage(
          session: widget.session,
          repository: widget.account,
          onSignOut: auth.signOut,
          totalShipments: _shipments?.length,
          deliveredShipments: _shipments
              ?.where((s) => s.status == TrackingStatus.delivered)
              .length,
        ),
      ),
    );
  }

  Widget _trackingTab(TrackedShipment? active) {
    if (active == null) {
      return ShipmentsPage(
        tracking: widget.tracking,
        wallet: widget.wallet,
        onCreate: _open,
        embedded: true,
      );
    }
    return ShipmentDetailPage(
      shipmentId: active.id,
      tracking: widget.tracking,
      wallet: widget.wallet,
      embedded: true,
    );
  }

  void _onTab(int index) {
    if (_tab == index) return;
    setState(() => _tab = index);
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
    final shipments = _shipments ?? const <TrackedShipment>[];
    final total = shipments.length;
    final delivered = shipments
        .where((s) => s.status == TrackingStatus.delivered)
        .length;
    final active = shipments
        .where((s) => s.status != TrackingStatus.delivered)
        .toList();
    final activeShipment = active.isEmpty ? null : active.first;
    final recent = shipments.take(4).toList();

    return Scaffold(
      key: _scaffoldKey,
      backgroundColor: AppColors.pageBackground,
      drawer: PortakDrawer(
        displayName: widget.session.displayName,
        accountLine: l10n.accVerifiedAccount,
        onClose: () => Navigator.of(context).maybePop(),
        items: [
          PortakDrawerItem(
            key: const Key('drawer_services'),
            icon: LucideIcons.anchor,
            label: l10n.drawerServices,
            onTap: _comingSoon,
          ),
          PortakDrawerItem(
            key: const Key('drawer_journey'),
            icon: LucideIcons.truck,
            label: l10n.drawerJourney,
            onTap: _comingSoon,
          ),
          PortakDrawerItem(
            key: const Key('drawer_shipments'),
            icon: LucideIcons.package,
            label: l10n.homeTabShipments,
            active: _tab == 1,
            onTap: _openTracking,
          ),
          PortakDrawerItem(
            key: const Key('drawer_documents'),
            icon: LucideIcons.fileCheck,
            label: l10n.accDocuments,
            onTap: () => Navigator.of(context).push<void>(
              MaterialPageRoute(
                builder: (_) => DocumentsPage(repository: widget.account),
              ),
            ),
          ),
          PortakDrawerItem(
            key: const Key('drawer_wallet'),
            icon: LucideIcons.wallet,
            label: l10n.drawerWalletInvoices,
            active: _tab == 3,
            onTap: _openWallet,
          ),
          if (widget.notifications != null)
            PortakDrawerItem(
              key: const Key('drawer_notifications'),
              icon: LucideIcons.bell,
              label: l10n.accNotifications,
              onTap: () => Navigator.of(context).push<void>(
                MaterialPageRoute(
                  builder: (_) =>
                      NotificationsPage(repository: widget.notifications!),
                ),
              ),
            ),
          if (widget.payments != null)
            PortakDrawerItem(
              key: const Key('drawer_charges'),
              icon: LucideIcons.wallet,
              label: l10n.chargeDue,
              onTap: () => Navigator.of(context).push<void>(
                MaterialPageRoute(
                  builder: (_) => ChargesPage(payments: widget.payments!),
                ),
              ),
            ),
          PortakDrawerItem(
            key: const Key('drawer_storage'),
            icon: LucideIcons.download,
            label: l10n.drawerPartnerStorage,
            onTap: _comingSoon,
          ),
          PortakDrawerItem(
            key: const Key('drawer_rate'),
            icon: LucideIcons.circleCheckBig,
            label: l10n.drawerRateServices,
            onTap: _comingSoon,
          ),
          PortakDrawerItem(
            key: const Key('drawer_company'),
            icon: LucideIcons.user,
            label: l10n.drawerCompany,
            active: _tab == 4,
            onTap: _openAccount,
          ),
          PortakDrawerItem(
            key: const Key('drawer_language'),
            icon: LucideIcons.wifi,
            label: l10n.drawerLanguage,
            onTap: () => context.read<LocaleCubit>().toggle(),
          ),
          PortakDrawerItem(
            key: const Key('drawer_settings'),
            icon: LucideIcons.ellipsis,
            label: l10n.accSettings,
            onTap: () => Navigator.of(context).push<void>(
              MaterialPageRoute(
                builder: (_) => SettingsPage(
                  onSignOut: context.read<AuthCubit>().signOut,
                ),
              ),
            ),
          ),
          PortakDrawerItem(
            key: const Key('drawer_help'),
            icon: LucideIcons.lifeBuoy,
            label: l10n.drawerHelp,
            onTap: () => Navigator.of(context).push<void>(
              MaterialPageRoute(
                builder: (_) => SupportPage(repository: widget.account),
              ),
            ),
          ),
        ],
      ),
      body: IndexedStack(
        index: _tab,
        children: [
          Column(
        children: [
          Container(
            decoration: const BoxDecoration(gradient: AppColors.headerGradient),
            child: Column(
              children: [
                PortakHomeHeader(
                  displayName: widget.session.displayName,
                  onMenu: () => _scaffoldKey.currentState?.openDrawer(),
                  onNotifications: _comingSoon,
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
                  child: PortakKpiRow(
                    total: total,
                    active: active.length,
                    delivered: delivered,
                  ),
                ),
              ],
            ),
          ),
          Expanded(
            child: ListView(
              key: const Key('portak_home'),
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
              children: [
                NewShipmentCard(
                  key: const Key('ship_new'),
                  onTap: _open,
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: QuickActionCard(
                        key: const Key('nav_tracking'),
                        icon: LucideIcons.map,
                        label: l10n.homeQuickTrack,
                        tint: AppColors.teal,
                        onTap: _openTracking,
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: QuickActionCard(
                        key: const Key('nav_documents'),
                        icon: LucideIcons.upload,
                        label: l10n.homeQuickDocs,
                        tint: const Color(0xFF6366F1),
                        onTap: _comingSoon,
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: QuickActionCard(
                        key: const Key('nav_wallet'),
                        icon: LucideIcons.wallet,
                        label: l10n.homeQuickWallet,
                        tint: AppColors.success,
                        onTap: _openWallet,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 20),
                SectionHeading(
                  title: l10n.homeActiveShipment,
                  actionLabel: l10n.homeLiveTracking,
                  onAction: _openTracking,
                ),
                const SizedBox(height: 8),
                if (activeShipment != null)
                  ActiveShipmentCard(
                    key: const Key('home_active_shipment'),
                    shipment: activeShipment,
                    onTap: () => _openShipment(activeShipment),
                  )
                else
                  Text(l10n.trackEmpty, key: const Key('home_no_active')),
                const SizedBox(height: 20),
                SectionHeading(
                  title: l10n.homeRecent,
                  actionLabel: l10n.homeSeeAll,
                  onAction: _openTracking,
                ),
                const SizedBox(height: 8),
                for (final s in recent) ...[
                  RecentShipmentRow(
                    key: Key('home_recent_${s.id}'),
                    shipment: s,
                    onTap: () => _openShipment(s),
                  ),
                  const SizedBox(height: 8),
                ],
                const SizedBox(height: 12),
                SectionHeading(title: l10n.shipDrafts),
                const SizedBox(height: 8),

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
                        icon: const LucideIcon(LucideIcons.x, size: 20),
                        onPressed: () async {
                          await widget.repository.deleteDraft(d.id!);
                          await _load();
                        },
                      ),
                    ),
                const SizedBox(height: 16),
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
        ],
      ),
          ShipmentsPage(
            tracking: widget.tracking,
            wallet: widget.wallet,
            onCreate: _open,
            embedded: true,
          ),
          _trackingTab(activeShipment),
          WalletPage(
            wallet: widget.wallet,
            picker: widget.picker,
            embedded: true,
          ),
          AccountPage(
            session: widget.session,
            repository: widget.account,
            onSignOut: context.read<AuthCubit>().signOut,
            totalShipments: total,
            deliveredShipments: delivered,
            embedded: true,
          ),
        ],
      ),
      bottomNavigationBar: AppKitNav(
        currentIndex: _tab,
        onTap: _onTab,
        accent: AppColors.teal,
        itemKeys: const [
          Key('home_tab_0'),
          Key('home_tab_1'),
          Key('home_tab_2'),
          Key('home_tab_3'),
          Key('nav_account'),
        ],
        items: [
          AppNavItemData(icon: LucideIcons.house, label: l10n.homeTabHome),
          AppNavItemData(icon: LucideIcons.package, label: l10n.homeTabShipments),
          AppNavItemData(icon: LucideIcons.map, label: l10n.homeTabTrack),
          AppNavItemData(
            icon: LucideIcons.wallet,
            label: l10n.homeTabWallet,
            badge: active.length,
          ),
          AppNavItemData(icon: LucideIcons.user, label: l10n.homeTabAccount),
        ],
      ),
    );
  }
}
