/// Width classes shared by every app and portal.
enum WindowClass {
  /// Phones. Navigation sits at the bottom.
  compact,

  /// Tablets and narrow windows. Navigation is a collapsed side rail.
  medium,

  /// Desktop and wide web. Navigation is an extended side rail.
  expanded,
}

/// Width limits in logical pixels. Below [compactMax] is compact, below
/// [mediumMax] is medium, anything wider is expanded.
abstract final class Breakpoints {
  static const double compactMax = 600;
  static const double mediumMax = 1024;

  /// Widest the page content grows on large screens (chosen value, 7 Dec
  /// 2026; recorded in the architecture plan). The area outside is empty.
  static const double maxContentWidth = 1200;

  static WindowClass of(double width) {
    if (width < compactMax) return WindowClass.compact;
    if (width < mediumMax) return WindowClass.medium;
    return WindowClass.expanded;
  }
}
