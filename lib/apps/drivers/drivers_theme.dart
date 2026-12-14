import 'package:flutter/material.dart';

import '../../core/theme/theme.dart';

/// Palette of the drivers app reference.
///
/// The role identity is the header block's own computed style in the design:
/// linear-gradient(150deg, rgb(6,78,59), rgb(7,26,51)). Everything else (card
/// fills, dividers, bottom bar, pills) comes from the shared [AppColors]
/// tokens so the three apps agree.
class DriversColors {
  DriversColors._();

  static const Color headerTop = Color(0xFF064E3B);
  static const Color headerBottom = AppColors.navy;

  /// Counter tiles sit on the role header, tinted by it as the design draws
  /// them (the shared card fill applies to cards on the page, not here).
  static const Color statFill = Color(0xFF0F4B3B);

  /// The driver app's one role accent (the design's green action).
  static const Color progress = Color(0xFF1C9E60);
  static const Color availableChip = Color(0x3334D399);
  static const Color availableText = Color(0xFF8FE3B0);
  static const Color activeChip = AppColors.infoTint;
  static const Color activeChipText = AppColors.infoText;

  /// 150deg in CSS terms: mostly down, leaning to the end side.
  static const LinearGradient headerGradient = LinearGradient(
    begin: Alignment(-0.5, -1),
    end: Alignment(0.5, 1),
    colors: [headerTop, headerBottom],
  );
}
