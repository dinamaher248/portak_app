import 'package:flutter/material.dart';

import '../../core/theme/theme.dart';

/// Palette of the broker / customs reference.
///
/// The role identity is the header: the design's own computed style is
/// linear-gradient(150deg, rgb(120,53,15), rgb(7,26,51)) — amber 900 into the
/// shared navy. Everything else (card fills, dividers, bottom bar, pills)
/// comes from the shared [AppColors] tokens so the three apps agree.
class BrokerColors {
  BrokerColors._();

  static const Color headerTop = Color(0xFF78350F);
  static const Color headerBottom = AppColors.navy;

  /// Counter tiles sit on the role header, tinted by it as the design draws
  /// them (the shared card fill applies to cards on the page, not here).
  static const Color statFill = Color(0xFF5E3B2C);

  /// The broker app's one role accent (the design's amber action).
  static const Color action = Color(0xFFF59E0B);

  static const Color urgentBg = AppColors.errorTint;
  static const Color urgentFg = AppColors.errorText;
  static const Color urgentAccent = Color(0xFFEF4444);
  static const Color pendingBg = AppColors.warningTint;
  static const Color pendingFg = AppColors.warningText;
  static const Color doneBg = AppColors.successTint;
  static const Color doneFg = AppColors.successText;

  /// 150deg in CSS terms: mostly down, leaning to the end side.
  static const LinearGradient headerGradient = LinearGradient(
    begin: Alignment(-0.5, -1),
    end: Alignment(0.5, 1),
    colors: [headerTop, headerBottom],
  );
}
