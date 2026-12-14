import 'package:flutter/material.dart';

/// Palette of the broker / customs reference: a warm copper header, a
/// lighter brown counter tile, an orange action, and red / amber / green
/// accents for how urgent a case is.
class BrokerColors {
  BrokerColors._();

  static const Color headerTop = Color(0xFF4E2B1C);
  static const Color headerBottom = Color(0xFF3F3537);
  static const Color statFill = Color(0xFF5E3B2C);
  static const Color action = Color(0xFFE78A09);
  static const Color urgentBg = Color(0xFFFEE2E2);
  static const Color urgentFg = Color(0xFFB91C1C);
  static const Color urgentAccent = Color(0xFFEF4444);
  static const Color pendingBg = Color(0xFFFEF3C7);
  static const Color pendingFg = Color(0xFF92400E);
  static const Color doneBg = Color(0xFFDCFCE7);
  static const Color doneFg = Color(0xFF15803D);

  static const LinearGradient headerGradient = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [headerTop, headerBottom],
  );
}
