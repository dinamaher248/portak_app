import 'package:flutter/material.dart';

/// PORTAK palette (Figma Make + UI gaps report).
class AppColors {
  AppColors._();

  static const Color navy = Color(0xFF071A33);
  static const Color navyLight = Color(0xFF102845);
  static const Color navyGradientEnd = Color(0xFF143B64);
  static const Color teal = Color(0xFF19B8DB);

  /// Darker teal for small text: the brand teal is too light on white.
  static const Color tealText = Color(0xFF006D80);
  static const Color tealSurface = Color(0xFFE4F8FC);
  static const Color tealTint = Color(0x1419B8DB); // 8%

  static const Color textSecondary = Color(0xFF617286);
  static const Color pageBackground = Color(0xFFF0F4F8);
  static const Color surface = Color(0xFFFFFFFF);
  static const Color border = Color(0x1C071A33); // 11%
  static const Color neutral = Color(0xFFCBD5E1);

  static const Color success = Color(0xFF4CAF50);
  static const Color successTint = Color(0x1A4CAF50);
  static const Color successText = Color(0xFF065F46);
  static const Color warning = Color(0xFFF59E0B);
  static const Color warningTint = Color(0x1AF59E0B);
  static const Color warningText = Color(0xFF92400E);
  static const Color error = Color(0xFFD4183D);
  static const Color errorTint = Color(0x1AD4183D);
  static const Color info = teal;

  static const LinearGradient headerGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [navy, navyGradientEnd],
  );

  static const LinearGradient brandGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [teal, navy],
  );

  // Legacy names still used by screens that are not migrated yet.
  static const Color primaryDark = navy;
  static const Color primaryLight = navyGradientEnd;
  static const Color secondary = teal;
  static const Color white = surface;
  static const Color black = Color(0xFF000000);
  static const Color darkGray = navy;
  static const Color mediumGray = textSecondary;
  static const Color lightGray = Color(0xFFE2E8F0);
  static const Color veryLightGray = pageBackground;
  static const Color inClearance = teal;
  static const Color inTransit = Color(0xFF6366F1);
  static const Color delivered = success;
  static const Color background = pageBackground;
  static const Color cardBackground = surface;
}
