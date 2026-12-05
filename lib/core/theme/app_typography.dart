import 'package:flutter/material.dart';

import 'app_colors.dart';

class AppFonts {
  AppFonts._();

  static const String primary = 'Alexandria';
  static const String mono = 'DM Mono';
}

class AppTextStyles {
  AppTextStyles._();

  static const TextStyle _base = TextStyle(
    fontFamily: AppFonts.primary,
    color: AppColors.navy,
    height: 1.6,
  );

  static final TextStyle screenTitle =
      _base.copyWith(fontSize: 24, fontWeight: FontWeight.w800, height: 1.4);
  static final TextStyle sectionTitle =
      _base.copyWith(fontSize: 18, fontWeight: FontWeight.w700);
  static final TextStyle body = _base.copyWith(fontSize: 16);
  static final TextStyle bodySecondary =
      _base.copyWith(fontSize: 14, color: AppColors.textSecondary);
  static final TextStyle fieldLabel =
      _base.copyWith(fontSize: 14, fontWeight: FontWeight.w500);
  static final TextStyle badge =
      _base.copyWith(fontSize: 12, fontWeight: FontWeight.w600, height: 1.4);
  static final TextStyle tabLabel =
      _base.copyWith(fontSize: 10, fontWeight: FontWeight.w700, height: 1.4);
  static final TextStyle kpiNumber =
      _base.copyWith(fontSize: 24, fontWeight: FontWeight.w800, height: 1.3);

  /// Reference codes, container and invoice numbers.
  static const TextStyle code = TextStyle(
    fontFamily: AppFonts.mono,
    fontSize: 14,
    fontWeight: FontWeight.w500,
    color: AppColors.navy,
  );

  // Legacy names. They stay `const` because old screens use them in const trees.
  static const TextStyle heading1 = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 30,
      fontWeight: FontWeight.w800,
      color: AppColors.navy,
      height: 1.3);
  static const TextStyle heading2 = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 28,
      fontWeight: FontWeight.w800,
      color: AppColors.navy,
      height: 1.3);
  static const TextStyle heading3 = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 24,
      fontWeight: FontWeight.w800,
      color: AppColors.navy,
      height: 1.4);
  static const TextStyle heading4 = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 18,
      fontWeight: FontWeight.w700,
      color: AppColors.navy,
      height: 1.4);
  static const TextStyle bodyLarge = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 16,
      color: AppColors.navy,
      height: 1.6);
  static const TextStyle bodyMedium = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 14,
      color: AppColors.textSecondary,
      height: 1.6);
  static const TextStyle bodySmall = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 12,
      color: AppColors.textSecondary,
      height: 1.6);
  static const TextStyle labelLarge = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 14,
      fontWeight: FontWeight.w600,
      color: AppColors.navy,
      height: 1.4);
  static const TextStyle labelMedium = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 12,
      fontWeight: FontWeight.w600,
      color: AppColors.textSecondary,
      height: 1.4);
  static const TextStyle labelSmall = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 10,
      fontWeight: FontWeight.w600,
      color: AppColors.textSecondary,
      height: 1.4);
  static const TextStyle buttonLarge = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 16,
      fontWeight: FontWeight.w700,
      color: AppColors.surface,
      height: 1.5);
  static const TextStyle buttonMedium = TextStyle(
      fontFamily: AppFonts.primary,
      fontSize: 14,
      fontWeight: FontWeight.w700,
      color: AppColors.surface,
      height: 1.5);
}
