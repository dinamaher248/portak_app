import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart' show ReadContext;

import '../l10n/formatters.dart';
import '../l10n/l10n.dart';
import '../l10n/locale_cubit.dart';
import '../theme/theme.dart';
import '../widgets/widgets.dart';

/// Review screen for the shared components, reachable only in demo mode.
/// Everything shown here is sample content, not business data.
class ComponentGallery extends StatefulWidget {
  const ComponentGallery({super.key});

  @override
  State<ComponentGallery> createState() => _ComponentGalleryState();
}

class _ComponentGalleryState extends State<ComponentGallery> {
  int _choice = 0;
  int _tab = 0;
  late final DateTime _deadline =
      DateTime.now().add(const Duration(minutes: 30));

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final sample = l10n.currencySdg;
    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.demoBadge),
        actions: [
          TextButton(
            onPressed: () => context.read<LocaleCubit>().toggle(),
            style: TextButton.styleFrom(foregroundColor: AppColors.surface),
            child: Text(l10n.languageToggle),
          ),
        ],
      ),
      bottomNavigationBar: AppBottomNav(
        currentIndex: _tab,
        onTap: (index) => setState(() => _tab = index),
        items: [
          for (final icon in const [
            Icons.home_outlined,
            Icons.inventory_2_outlined,
            Icons.local_shipping_outlined,
            Icons.account_balance_wallet_outlined,
            Icons.person_outline,
          ])
            AppNavItem(icon: icon, label: 'Tab'),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.screen),
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceEvenly,
            children: [for (final brand in AppBrand.values) RoleIcon(brand)],
          ),
          const SizedBox(height: AppSpacing.section),
          const StepProgress(current: 2),
          const SizedBox(height: AppSpacing.section),
          for (var i = 0; i < 2; i++) ...[
            SelectionCard(
              icon: Icons.inventory_2_outlined,
              title: 'Sample ${i + 1}',
              description: l10n.stateEmptyMessage,
              badge: i == 0 ? l10n.demoBadge : null,
              selected: _choice == i,
              onTap: () => setState(() => _choice = i),
            ),
            const SizedBox(height: AppSpacing.betweenCards),
          ],
          KpiCard(
            icon: Icons.payments_outlined,
            value: AppFormatters.amount(1234, sample),
            label: l10n.demoBadge,
            changePercent: 4.2,
          ),
          const SizedBox(height: AppSpacing.betweenCards),
          const LtrCode('PTK-0000-0000', copyable: true),
          DeadlineCountdown(deadline: _deadline),
          const SizedBox(height: AppSpacing.betweenCards),
          DocumentTile(
            title: 'Sample document',
            fileName: 'sample.pdf',
            status: DocumentStatus.rejected,
            rejectionReason: l10n.demoBadge,
            onUpload: () => ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(content: Text(l10n.demoBadge)),
            ),
          ),
          const SizedBox(height: AppSpacing.section),
          const TimelineView(
            entries: [
              TimelineEntry(
                title: 'Stage 1',
                status: TimelineStatus.done,
                icon: Icons.anchor,
              ),
              TimelineEntry(
                title: 'Stage 2',
                status: TimelineStatus.current,
                icon: Icons.local_shipping_outlined,
              ),
              TimelineEntry(
                title: 'Stage 3',
                status: TimelineStatus.upcoming,
                icon: Icons.flag_outlined,
              ),
            ],
          ),
          AdminTable(
            columns: const ['ID', 'Status'],
            rows: [
              AdminTableRow(
                cells: [
                  const LtrCode('PTK-0000-0000'),
                  StatusChip(
                    label: l10n.docUnderReview,
                    tone: StatusTone.warning,
                  ),
                ],
              ),
            ],
          ),
          const EmptyStateView(),
          ErrorStateView(onRetry: () {}),
          OfflineStateView(onRetry: () {}),
          const LoadingStateView(items: 2),
        ],
      ),
    );
  }
}
