/// Demo mode is off unless the app is started with
/// `--dart-define=PORTAK_DEMO=true`. Production builds never enable it.
class DemoMode {
  DemoMode._();

  static const bool enabled = bool.fromEnvironment('PORTAK_DEMO');
}
