import 'package:equatable/equatable.dart';

import '../l10n/l10n.dart';
import '../widgets/role_icon.dart';

/// The four things built from this repository: three apps and one web-only
/// build for the Admin Dashboard and partner portals.
enum AppKind { portak, drivers, broker, portal }

/// Identity of one build. Each entry point passes its own config to
/// [bootstrapApp]; nothing else decides which app is running.
class AppConfig extends Equatable {
  const AppConfig({
    required this.kind,
    required this.code,
    this.brand,
    this.releasable = true,
  });

  final AppKind kind;

  /// Internal code name (flavor, scheme, web target). Not a public name.
  final String code;

  /// Launcher artwork, or null when the build has no approved artwork.
  final AppBrand? brand;

  /// False until the client names the app. A non-releasable build is for
  /// development only and gets no store ID.
  final bool releasable;

  /// Public name for the title bar and task switcher. The broker app only
  /// has a neutral development label until the client names it.
  String displayName(AppLocalizations l10n) {
    switch (kind) {
      case AppKind.portak:
        return l10n.appName;
      case AppKind.drivers:
        return l10n.appNameDrivers;
      case AppKind.broker:
        return l10n.appNameBroker;
      case AppKind.portal:
        return l10n.appNamePortal;
    }
  }

  @override
  List<Object?> get props => [kind, code, brand, releasable];
}
