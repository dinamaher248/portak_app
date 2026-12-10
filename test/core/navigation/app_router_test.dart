import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/navigation/navigation.dart';

Future<void> _pump(WidgetTester tester, {String? location}) async {
  final router = createAppRouter(
    home: const Text('home-marker', textDirection: TextDirection.ltr),
    initialLocation: location,
  );
  addTearDown(router.dispose);
  await tester.pumpWidget(MaterialApp.router(routerConfig: router));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('the home route shows the home screen', (tester) async {
    await _pump(tester);
    expect(find.text('home-marker'), findsOneWidget);
  });

  testWidgets('an unknown path falls back to the home screen', (tester) async {
    await _pump(tester, location: '/does-not-exist');
    expect(find.text('home-marker'), findsOneWidget);
  });
}
