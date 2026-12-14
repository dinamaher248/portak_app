import 'package:flutter/material.dart';

/// Palette of the drivers app reference: a deep teal-green header with a
/// lighter green counter tile, and a green progress and confirm action.
class DriversColors {
  DriversColors._();

  static const Color headerTop = Color(0xFF064C3B);
  static const Color headerBottom = Color(0xFF063537);
  static const Color statFill = Color(0xFF0F4B3B);
  static const Color progress = Color(0xFF1C9E60);
  static const Color availableChip = Color(0x3334D399);
  static const Color availableText = Color(0xFF8FE3B0);
  static const Color activeChip = Color(0xFFEDE9FE);
  static const Color activeChipText = Color(0xFF5B21B6);

  static const LinearGradient headerGradient = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [headerTop, headerBottom],
  );
}
