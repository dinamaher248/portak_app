import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/l10n/l10n.dart';
import 'package:portak_app/core/layout/layout.dart';


const _destinations = [
  ShellDestination(icon: Icons.home_outlined, label: 'One'),
  ShellDestination(icon: Icons.list_alt_outlined, label: 'Two'),
  ShellDestination(icon: Icons.person_outline, label: 'Three'),
];

const _bodyKey = Key('body');

Future<void> _pumpAt(
  WidgetTester tester,
  double width, {
  List<ShellDestination> destinations = _destinations,
  String language = 'ar',
  ValueChanged<int>? onSelected,
}) async {
  tester.view.physicalSize = Size(width, 800);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    MaterialApp(
      locale: Locale(language),
      supportedLocales: AppLocalizations.supportedLocales,
      localizationsDelegates: AppLocalizations.localizationsDelegates,
      home: AdaptiveShell(
        destinations: destinations,
        onSelected: onSelected,
        body: const SizedBox.expand(key: _bodyKey),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('phone width uses a bottom bar and no rail', (tester) async {
    await _pumpAt(tester, 360);
    expect(find.byKey(const Key('shell_bottom_bar')), findsOneWidget);
    expect(find.byKey(const Key('shell_rail')), findsNothing);
  });

  testWidgets('tablet width uses a collapsed rail', (tester) async {
    await _pumpAt(tester, 768);
    expect(find.byKey(const Key('shell_bottom_bar')), findsNothing);
    final rail = tester.widget<NavigationRail>(
      find.byKey(const Key('shell_rail')),
    );
    expect(rail.extended, isFalse);
  });

  testWidgets('wide width uses an extended rail', (tester) async {
    await _pumpAt(tester, 1280);
    final rail = tester.widget<NavigationRail>(
      find.byKey(const Key('shell_rail')),
    );
    expect(rail.extended, isTrue);
  });

  testWidgets('content is capped at 1200 px on a very wide screen',
      (tester) async {
    await _pumpAt(tester, 1920);
    expect(tester.getSize(find.byKey(_bodyKey)).width, 1200);
  });

  testWidgets('without navigation only the capped content shows',
      (tester) async {
    await _pumpAt(tester, 1920, destinations: const []);
    expect(find.byKey(const Key('shell_bottom_bar')), findsNothing);
    expect(find.byKey(const Key('shell_rail')), findsNothing);
    expect(tester.getSize(find.byKey(_bodyKey)).width, 1200);
  });

  testWidgets('a single destination shows no navigation', (tester) async {
    await _pumpAt(tester, 360, destinations: _destinations.sublist(0, 1));
    expect(find.byKey(const Key('shell_bottom_bar')), findsNothing);
  });

  testWidgets('the rail sits on the right in Arabic and left in English',
      (tester) async {
    await _pumpAt(tester, 768, language: 'ar');
    expect(tester.getCenter(find.byKey(const Key('shell_rail'))).dx, greaterThan(384));

    await _pumpAt(tester, 768, language: 'en');
    expect(tester.getCenter(find.byKey(const Key('shell_rail'))).dx, lessThan(384));
  });

  testWidgets('navigation targets are at least 44 px and report taps',
      (tester) async {
    final taps = <int>[];
    await _pumpAt(tester, 360, onSelected: taps.add);
    final first = find.byType(NavigationDestination).first;
    expect(tester.getSize(first).height, greaterThanOrEqualTo(44));
    await tester.tap(find.text('Two'));
    expect(taps, [1]);

    await _pumpAt(tester, 768, onSelected: taps.add);
    final item = find.text('Three');
    await tester.tap(item);
    expect(taps, [1, 2]);
  });

  test('destinations with equal values are equal', () {
    expect(
      const ShellDestination(icon: Icons.home, label: 'A'),
      const ShellDestination(icon: Icons.home, label: 'A'),
    );
  });
}
