import 'package:flutter/material.dart';

import '../../../../core/icons/lucide_icon.dart';
import '../../../../core/icons/lucide_icons.dart';
import '../../../../core/l10n/l10n.dart';
import '../../../../core/theme/theme.dart';

/// One destination in the navigation drawer.
class PortakDrawerItem {
  const PortakDrawerItem({
    required this.key,
    required this.icon,
    required this.label,
    required this.onTap,
    this.active = false,
  });

  final Key key;
  final LucideIconData icon;
  final String label;
  final VoidCallback onTap;
  final bool active;
}

/// The navigation drawer of the Portak reference: the account block, the
/// promo banner, the destination list and the protection line at the foot.
class PortakDrawer extends StatefulWidget {
  const PortakDrawer({
    super.key,
    required this.displayName,
    required this.accountLine,
    required this.items,
    required this.onClose,
  });

  final String displayName;

  /// The company line under the name, already localised and joined.
  final String accountLine;
  final List<PortakDrawerItem> items;
  final VoidCallback onClose;

  @override
  State<PortakDrawer> createState() => _PortakDrawerState();
}

class _PortakDrawerState extends State<PortakDrawer> {
  bool _bannerVisible = true;

  @override
  Widget build(BuildContext context) {
    final screen = MediaQuery.sizeOf(context).width;
    return Drawer(
      key: const Key('portak_drawer'),
      // The design leaves the page visible behind the panel.
      width: (screen * 0.84).clamp(280.0, 340.0),
      backgroundColor: AppColors.surface,
      shape: const RoundedRectangleBorder(),
      child: Column(
        children: [
          _Header(
            displayName: widget.displayName,
            accountLine: widget.accountLine,
            onClose: widget.onClose,
          ),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
              children: [
                if (_bannerVisible)
                  _PromoBanner(
                    onClose: () => setState(() => _bannerVisible = false),
                  ),
                if (_bannerVisible) const SizedBox(height: 8),
                for (final item in widget.items)
                  _Row(item: item, onTap: () => _select(item)),
                const SizedBox(height: 8),
                const Divider(height: 1),
                const SizedBox(height: 12),
                const _ProtectionNote(),
              ],
            ),
          ),
        ],
      ),
    );
  }

  void _select(PortakDrawerItem item) {
    widget.onClose();
    item.onTap();
  }
}

class _Header extends StatelessWidget {
  const _Header({
    required this.displayName,
    required this.accountLine,
    required this.onClose,
  });

  final String displayName;
  final String accountLine;
  final VoidCallback onClose;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      decoration: const BoxDecoration(gradient: AppColors.headerGradient),
      padding: const EdgeInsetsDirectional.fromSTEB(16, 12, 16, 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              const PortakAvatar(size: 52),
              const Spacer(),
              _RoundIcon(
                key: const Key('drawer_close'),
                icon: LucideIcons.x,
                onTap: onClose,
              ),
            ],
          ),
          const SizedBox(height: 14),
          Text(
            displayName,
            key: const Key('drawer_name'),
            textAlign: TextAlign.start,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 18,
              fontWeight: FontWeight.w800,
              height: 1.4,
              color: AppColors.surface,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            accountLine,
            key: const Key('drawer_account_line'),
            textAlign: TextAlign.start,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 12,
              fontWeight: FontWeight.w500,
              height: 1.5,
              color: Color(0xB3FFFFFF),
            ),
          ),
        ],
      ),
    );
  }
}

class _RoundIcon extends StatelessWidget {
  const _RoundIcon({super.key, required this.icon, required this.onTap});

  final LucideIconData icon;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0x1AFFFFFF),
      shape: const CircleBorder(),
      child: InkWell(
        customBorder: const CircleBorder(),
        onTap: onTap,
        child: SizedBox(
          width: 36,
          height: 36,
          child: LucideIcon(icon, size: 18, color: AppColors.surface),
        ),
      ),
    );
  }
}

/// The Portak mark in a rounded navy tile, as the reference draws the account.
class PortakAvatar extends StatelessWidget {
  const PortakAvatar({super.key, this.size = 48});

  final double size;

  @override
  Widget build(BuildContext context) {
    // The app mark is already the navy tile with the white "P" that the
    // reference draws, so it is shown as it is, only rounded.
    return ClipRRect(
      borderRadius: BorderRadius.circular(size * 0.3),
      child: Image.asset(
        'assets/images/portak_logo.png',
        key: const Key('portak_avatar_logo'),
        width: size,
        height: size,
        fit: BoxFit.cover,
      ),
    );
  }
}

class _PromoBanner extends StatelessWidget {
  const _PromoBanner({required this.onClose});

  final VoidCallback onClose;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return ClipRRect(
      borderRadius: BorderRadius.circular(AppRadius.card),
      child: Stack(
        children: [
          Container(
            key: const Key('drawer_banner'),
            width: double.infinity,
            height: 88,
            decoration: const BoxDecoration(gradient: AppColors.headerGradient),
            padding: const EdgeInsetsDirectional.fromSTEB(16, 12, 12, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Container(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                  decoration: BoxDecoration(
                    color: const Color(0x3306B6D4),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(
                    l10n.drawerPromoBadge,
                    style: const TextStyle(
                      fontFamily: AppFonts.primary,
                      fontSize: 9,
                      fontWeight: FontWeight.w700,
                      height: 1.5,
                      color: AppColors.teal,
                    ),
                  ),
                ),
                const SizedBox(height: 6),
                Text(
                  l10n.drawerPromoTitle,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                    height: 1.4,
                    color: AppColors.surface,
                  ),
                ),
                const SizedBox(height: 4),
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      l10n.drawerPromoAction,
                      style: const TextStyle(
                        fontFamily: AppFonts.primary,
                        fontSize: 10,
                        fontWeight: FontWeight.w600,
                        height: 1.4,
                        color: AppColors.teal,
                      ),
                    ),
                    const LucideIcon(
                      LucideIcons.chevronRight,
                      size: 14,
                      color: AppColors.teal,
                      flipForRtl: true,
                    ),
                  ],
                ),
              ],
            ),
          ),
          PositionedDirectional(
            top: 6,
            start: 6,
            child: Material(
              color: const Color(0x66000000),
              shape: const CircleBorder(),
              child: InkWell(
                customBorder: const CircleBorder(),
                onTap: onClose,
                child: const SizedBox(
                  width: 22,
                  height: 22,
                  child: LucideIcon(
                    LucideIcons.x,
                    size: 12,
                    color: AppColors.surface,
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.item, required this.onTap});

  final PortakDrawerItem item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: item.active ? const Color(0xFFF1F5F9) : Colors.transparent,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        key: item.key,
        borderRadius: BorderRadius.circular(12),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 15),
          child: Row(
            children: [
              Container(
                width: 38,
                height: 38,
                decoration: const BoxDecoration(
                  // Sampled from the design: a 7% brand-teal disc.
                  color: Color(0x1219B8DB),
                  shape: BoxShape.circle,
                ),
                child: LucideIcon(
                  item.icon,
                  size: 16,
                  color: AppColors.teal,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  item.label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontFamily: AppFonts.primary,
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    height: 1.5,
                    color: AppColors.navy,
                  ),
                ),
              ),
              const LucideIcon(
                LucideIcons.chevronRight,
                size: 18,
                color: Color(0xFF9AA9B8),
                flipForRtl: true,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ProtectionNote extends StatelessWidget {
  const _ProtectionNote();

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const Key('drawer_protection'),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: const Color(0x1400A86B),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          const LucideIcon(
            LucideIcons.shieldCheck,
            size: 14,
            color: AppColors.success,
          ),
          const SizedBox(width: 6),
          Flexible(
            child: Text(
              context.l10n.drawerProtected,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                fontFamily: AppFonts.primary,
                fontSize: 11,
                fontWeight: FontWeight.w600,
                height: 1.4,
                color: AppColors.success,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
