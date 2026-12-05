import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/l10n/locale_cubit.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  test('starts in Arabic', () async {
    SharedPreferences.setMockInitialValues({});
    final cubit = LocaleCubit(await SharedPreferences.getInstance());
    expect(cubit.state, LocaleCubit.arabic);
    await cubit.close();
  });

  test('toggle switches to English and saves it', () async {
    SharedPreferences.setMockInitialValues({});
    final preferences = await SharedPreferences.getInstance();
    final cubit = LocaleCubit(preferences);
    await cubit.toggle();
    expect(cubit.state, LocaleCubit.english);
    expect(preferences.getString(LocaleCubit.storageKey), 'en');
    await cubit.close();
  });
}
