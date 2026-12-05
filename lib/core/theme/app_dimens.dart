import 'package:flutter/material.dart';

class AppSpacing {
  AppSpacing._();

  static const double xs = 4;
  static const double sm = 8;
  static const double betweenCards = 12;
  static const double screen = 16;
  static const double section = 24;
  static const double xl = 32;
}

class AppRadius {
  AppRadius._();

  static const double iconBox = 12;
  static const double input = 14;
  static const double card = 16;
  static const double button = 16;
  static const double pill = 999;
}

class AppSizes {
  AppSizes._();

  static const double minTouch = 44;
  static const double iconBox = 44;
  static const double input = 52;
  static const double button = 52;
  static const double chip = 26;
}

class AppShadows {
  AppShadows._();

  static const List<BoxShadow> prominent = [
    BoxShadow(
      color: Color(0x1A000000),
      offset: Offset(0, 10),
      blurRadius: 15,
      spreadRadius: -3,
    ),
  ];
}
