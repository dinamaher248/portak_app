import 'package:flutter/widgets.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Holds the app language. Arabic is the default.
class LocaleCubit extends Cubit<Locale> {
  LocaleCubit(this._preferences) : super(_read(_preferences));

  static const String storageKey = 'app_locale';
  static const Locale arabic = Locale('ar');
  static const Locale english = Locale('en');

  final SharedPreferences _preferences;

  static Locale _read(SharedPreferences preferences) =>
      preferences.getString(storageKey) == english.languageCode
          ? english
          : arabic;

  Future<void> toggle() => setLocale(state == arabic ? english : arabic);

  Future<void> setLocale(Locale locale) async {
    emit(locale);
    await _preferences.setString(storageKey, locale.languageCode);
  }
}
