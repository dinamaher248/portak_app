import 'package:flutter/material.dart';

/// Palette of the drivers app reference: a deep teal-green header with a
/// lighter green counter tile, and a green progress and confirm action.
class DriversColors {
  DriversColors._();

  /// The header block's own computed style in the design preview:
  /// linear-gradient(150deg, rgb(6,78,59), rgb(7,26,51)).
  static const Color headerTop = Color(0xFF064E3B);
  static const Color headerBottom = Color(0xFF071A33);
  static const Color statFill = Color(0xFF0F4B3B);
  static const Color progress = Color(0xFF1C9E60);
  static const Color availableChip = Color(0x3334D399);
  static const Color availableText = Color(0xFF8FE3B0);
  static const Color activeChip = Color(0xFFEDE9FE);
  static const Color activeChipText = Color(0xFF5B21B6);

  /// 150deg in CSS terms: mostly down, leaning to the end side.
  static const LinearGradient headerGradient = LinearGradient(
    begin: Alignment(-0.5, -1),
    end: Alignment(0.5, 1),
    colors: [headerTop, headerBottom],
  );
}
