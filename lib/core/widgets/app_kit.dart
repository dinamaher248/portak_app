import 'package:flutter/material.dart';

import '../icons/lucide_icon.dart';
import '../l10n/l10n.dart';
import '../theme/theme.dart';

/// One tab of an app shell's bottom bar.
class AppNavItemData {
  const AppNavItemData({
    required this.icon,
    required this.label,
    this.badge = 0,
  });

  final LucideIconData icon;
  final String label;
  final int badge;
}

/// Bottom bar shared by the customer, driver and broker shells: one surface,
/// one divider and one inactive colour from the design's tokens, with the
/// app's own [accent] on the active tab and a marker above its icon. A tab
/// can carry a count.
class AppKitNav extends StatelessWidget {
  const AppKitNav({
    super.key,
    required this.items,
    required this.currentIndex,
    required this.onTap,
    this.itemKeys,
    this.accent = AppColors.teal,
  });

  final List<AppNavItemData> items;
  final int currentIndex;
  final ValueChanged<int> onTap;
  final List<Key>? itemKeys;

  /// The active tab's colour: the one role accent each app declares.
  final Color accent;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: AppColors.surface,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 60,
          child: Row(
            children: [
              for (var i = 0; i < items.length; i++)
                Expanded(
                  child: InkWell(
                    key: itemKeys != null && i < itemKeys!.length
                        ? itemKeys![i]
                        : Key('app_tab_$i'),
                    onTap: () => onTap(i),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Container(
                          width: 24,
                          height: 2,
                          margin: const EdgeInsets.only(bottom: 4),
                          color: i == currentIndex ? accent : Colors.transparent,
                        ),
                        Stack(
                          clipBehavior: Clip.none,
                          children: [
                            LucideIcon(
                              items[i].icon,
                              size: 20,
                              color: i == currentIndex
                                  ? accent
                                  : AppColors.textSecondary,
                            ),
                            if (items[i].badge > 0)
                              PositionedDirectional(
                                top: -6,
                                end: -8,
                                child: Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 4,
                                  ),
                                  constraints: const BoxConstraints(
                                    minWidth: 16,
                                    minHeight: 16,
                                  ),
                                  alignment: Alignment.center,
                                  decoration: const BoxDecoration(
                                    color: AppColors.error,
                                    shape: BoxShape.circle,
                                  ),
                                  child: Text(
                                    '${items[i].badge}',
                                    style: const TextStyle(
                                      fontFamily: AppFonts.primary,
                                      fontSize: 8,
                                      fontWeight: FontWeight.w800,
                                      height: 1.2,
                                      color: AppColors.surface,
                                    ),
                                  ),
                                ),
                              ),
                          ],
                        ),
                        const SizedBox(height: 2),
                        Text(
                          items[i].label,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            fontFamily: AppFonts.primary,
                            fontSize: 9,
                            fontWeight: FontWeight.w600,
                            height: 1.4,
                            color: i == currentIndex
                                ? accent
                                : AppColors.textSecondary,
                          ),
                        ),
                      ],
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

/// Full-bleed gradient block that carries an app's header and counters.
class AppGradientHeader extends StatelessWidget {
  const AppGradientHeader({
    super.key,
    required this.gradient,
    required this.child,
    this.padding = const EdgeInsets.fromLTRB(16, 14, 16, 18),
  });

  final Gradient gradient;
  final Widget child;
  final EdgeInsetsGeometry padding;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(gradient: gradient),
      child: Padding(padding: padding, child: child),
    );
  }
}

/// The translucent counter tile of the reference headers.
class AppStatTile extends StatelessWidget {
  const AppStatTile({
    super.key,
    required this.value,
    required this.label,
    this.caption,
    this.fill = const Color(0x1FFFFFFF),
    this.valueColor = AppColors.surface,
    this.labelColor = const Color(0x8CFFFFFF),
    this.captionColor = const Color(0xFF8FE3B0),
  });

  final String value;
  final String label;
  final String? caption;
  final Color fill;
  final Color valueColor;
  final Color labelColor;
  final Color captionColor;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            value,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontFamily: AppFonts.mono,
              fontSize: 18,
              fontWeight: FontWeight.w800,
              height: 1.2,
              color: valueColor,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 10,
              fontWeight: FontWeight.w600,
              height: 1.4,
              color: labelColor,
            ),
          ),
          if (caption != null) ...[
            const SizedBox(height: 1),
            Text(
              caption!,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontFamily: AppFonts.primary,
                fontSize: 9,
                fontWeight: FontWeight.w500,
                height: 1.4,
                color: captionColor,
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// Small status pill, optionally with a leading dot.
class AppPill extends StatelessWidget {
  const AppPill({
    super.key,
    required this.label,
    required this.fg,
    required this.bg,
    this.dot = false,
    this.icon,
  });

  final String label;
  final Color fg;
  final Color bg;
  final bool dot;
  final LucideIconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(AppRadius.pill),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (dot) ...[
            Container(
              width: 5,
              height: 5,
              decoration: BoxDecoration(color: fg, shape: BoxShape.circle),
            ),
            const SizedBox(width: 4),
          ],
          if (icon != null) ...[
            LucideIcon(icon!, size: 11, color: fg),
            const SizedBox(width: 4),
          ],
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 10,
              fontWeight: FontWeight.w700,
              height: 1.4,
              color: fg,
            ),
          ),
        ],
      ),
    );
  }
}

/// Section title with an optional trailing action link.
class AppSectionHeading extends StatelessWidget {
  const AppSectionHeading({
    super.key,
    required this.title,
    this.actionLabel,
    this.onAction,
  });

  final String title;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: Text(
            title,
            style: const TextStyle(
              fontFamily: AppFonts.primary,
              fontSize: 14,
              fontWeight: FontWeight.w800,
              height: 1.5,
              color: AppColors.navy,
            ),
          ),
        ),
        if (actionLabel != null)
          TextButton(
            onPressed: onAction,
            style: TextButton.styleFrom(
              foregroundColor: AppColors.tealText,
              minimumSize: const Size(44, 32),
              padding: const EdgeInsets.symmetric(horizontal: 6),
              textStyle: const TextStyle(
                fontFamily: AppFonts.primary,
                fontSize: 11,
                fontWeight: FontWeight.w700,
              ),
            ),
            child: Text(actionLabel!),
          ),
      ],
    );
  }
}

/// White rounded card of the reference, with an optional accent edge.
class AppCard extends StatelessWidget {
  const AppCard({
    super.key,
    required this.child,
    this.onTap,
    this.padding = const EdgeInsets.all(14),
    this.accentColor,
    this.borderColor,
  });

  final Widget child;
  final VoidCallback? onTap;
  final EdgeInsetsGeometry padding;
  final Color? accentColor;
  final Color? borderColor;

  @override
  Widget build(BuildContext context) {
    final body = Padding(padding: padding, child: child);
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.card),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Container(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: borderColor ?? AppColors.border),
          ),
          child: accentColor == null
              ? body
              : IntrinsicHeight(
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Container(width: 4, color: accentColor),
                      Expanded(child: body),
                    ],
                  ),
                ),
        ),
      ),
    );
  }
}

/// Rounded square icon tile used by lists and headers.
class AppIconDisc extends StatelessWidget {
  const AppIconDisc({
    super.key,
    required this.icon,
    required this.color,
    required this.background,
    this.size = 36,
    this.iconSize = 18,
    this.radius,
  });

  final LucideIconData icon;
  final Color color;
  final Color background;
  final double size;
  final double iconSize;
  final double? radius;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(radius ?? AppRadius.iconBox),
      ),
      child: LucideIcon(icon, size: iconSize, color: color),
    );
  }
}

/// Visible notice for a control that is not built yet: the standard says a
/// tap must say so instead of doing nothing.
void showNotBuilt(BuildContext context) {
  final l10n = context.l10n;
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Text(l10n.featureComingSoon),
        duration: const Duration(seconds: 2),
      ),
    );
}
