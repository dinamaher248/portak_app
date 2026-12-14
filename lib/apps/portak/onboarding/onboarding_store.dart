import 'package:shared_preferences/shared_preferences.dart';

/// Remembers that the customer finished (or skipped) the onboarding, so it
/// opens once on a fresh install and never again.
class OnboardingStore {
  const OnboardingStore(this._preferences);

  static const String key = 'onboarding_seen_portak';

  final SharedPreferences _preferences;

  bool get seen => _preferences.getBool(key) ?? false;

  Future<void> markSeen() => _preferences.setBool(key, true);
}
