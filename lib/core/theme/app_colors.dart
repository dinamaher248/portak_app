import 'package:flutter/material.dart';

/// PORTAK palette.
///
/// Every base token below is the Figma design's own value, read from the
/// design's computed style (Figma file n7l1tjwW8sJW7da1XBj7Vd):
///
///   --background #f3f7fa   --foreground #071a33   --card #ffffff
///   --primary #071a33      --secondary #e6f3f7    --accent #19b8db
///   --muted #eaf0f4        --muted-foreground #617286
///   --border #071a331c     --destructive #d4183d
///
/// The three apps share these tokens: card fills, dividers, bottom bars,
/// chips and status pills are drawn from them in the customer, driver and
/// broker builds. What stays per app is the role identity the design gives
/// each one: its header gradient and its single accent (see the per-app
/// theme files).
class AppColors {
  AppColors._();

  // Base tokens.
  static const Color navy = Color(0xFF071A33); // --foreground / --primary
  static const Color navyLight = Color(0xFF102845);
  static const Color navyGradientEnd = Color(0xFF143B64);
  static const Color teal = Color(0xFF19B8DB); // --accent

  /// Darker teal for small text: the brand teal is too light on white.
  static const Color tealText = Color(0xFF006D80);

  /// The design's secondary tint, used for info surfaces and selected cards.
  static const Color secondaryTint = Color(0xFFE6F3F7);
  static const Color tealSurface = secondaryTint;
  static const Color tealTint = Color(0x1419B8DB); // accent at 8%

  /// The design's muted fill, used for quiet tiles and neutral pills.
  static const Color muted = Color(0xFFEAF0F4);

  static const Color textPrimary = navy;
  static const Color textSecondary = Color(0xFF617286);
  static const Color pageBackground = Color(0xFFF3F7FA);
  static const Color surface = Color(0xFFFFFFFF);
  static const Color border = Color(0x1C071A33); // 11%
  static const Color neutral = Color(0xFFCBD5E1);

  // Status vocabulary: one set of pairs for every pill in all three apps,
  // matching the pale 100 / 700 pairs the design draws its pills with.
  static const Color infoTint = Color(0xFFEDE9FE);
  static const Color infoText = Color(0xFF5B21B6);
  static const Color successTint = Color(0xFFDCFCE7);
  static const Color successText = Color(0xFF15803D);
  static const Color warningTint = Color(0xFFFEF3C7);
  static const Color warningText = Color(0xFF92400E);
  static const Color errorTint = Color(0xFFFEE2E2);
  static const Color errorText = Color(0xFFB91C1C);
  static const Color neutralTint = muted;
  static const Color neutralText = navy;

  static const Color success = Color(0xFF4CAF50);
  static const Color warning = Color(0xFFF59E0B);
  static const Color error = Color(0xFFD4183D);
  static const Color info = teal;

  /// The customer app's header block, and the block the driver and broker
  /// headers are drawn at: the design's 150deg gradient direction.
  static const LinearGradient headerGradient = LinearGradient(
    begin: Alignment(-0.5, -1),
    end: Alignment(0.5, 1),
    colors: [navy, navyGradientEnd],
  );

  /// The onboarding slides' own gradient in the design:
  /// linear-gradient(155deg, #071a33, #143b64 65%, #0b315c).
  static const LinearGradient onboardingGradient = LinearGradient(
    begin: Alignment(-0.5, -1),
    end: Alignment(0.5, 1),
    colors: [navy, navyGradientEnd, Color(0xFF0B315C)],
    stops: [0, 0.65, 1],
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
  static const Color lightGray = muted;
  static const Color veryLightGray = pageBackground;
  static const Color inClearance = teal;
  static const Color inTransit = Color(0xFF6366F1);
  static const Color delivered = success;
  static const Color background = pageBackground;
  static const Color cardBackground = surface;
}
