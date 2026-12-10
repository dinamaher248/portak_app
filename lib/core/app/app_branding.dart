import 'package:equatable/equatable.dart';
import 'package:flutter/painting.dart';

/// Artwork of one build: the picture shown on the splash and starting
/// screens, and the colour behind it. Launcher icons per platform are wired
/// in a later stage; this is only what the Flutter code itself shows.
class AppBranding extends Equatable {
  const AppBranding({
    required this.logoAsset,
    required this.splashBackground,
    this.approved = true,
  });

  /// Asset path of the picture shown on the splash and starting screens.
  final String logoAsset;

  /// Splash background, taken from the logo's own background colour so the
  /// picture blends in. No new colours are invented here.
  final Color splashBackground;

  /// False while the artwork is development-only (the unnamed broker app).
  final bool approved;

  @override
  List<Object?> get props => [logoAsset, splashBackground, approved];
}
