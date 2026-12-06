import '../../core/app/app.dart';
import '../../core/widgets/role_icon.dart';

/// Identity of the broker / customs build. The client has not named this app,
/// so `broker` is only a code name, the label is neutral and the build is
/// development-only until a public name is approved.
const AppConfig brokerConfig = AppConfig(
  kind: AppKind.broker,
  code: 'broker',
  brand: AppBrand.broker,
  releasable: false,
);
