import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('smoke render', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: Center(child: Text('OK')))));
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('smoke.png'));
  });
}
