import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/widgets/widgets.dart';

import 'test_app.dart';

void main() {
  testWidgets('Arabic is right to left while codes stay left to right',
      (tester) async {
    await tester.pumpWidget(testApp(const LtrCode('PTK-0000-0001')));
    await tester.pumpAndSettle();
    final element = tester.element(find.byType(LtrCode));
    expect(Directionality.of(element), TextDirection.rtl);
    final text = tester.widget<Text>(find.text('PTK-0000-0001'));
    expect(text.textDirection, TextDirection.ltr);
  });

  testWidgets('step progress shows the localized step', (tester) async {
    await tester.pumpWidget(testApp(const StepProgress(current: 2)));
    await tester.pumpAndSettle();
    expect(find.text('الخطوة 2 من 6'), findsOneWidget);
  });

  testWidgets('selection card reports taps', (tester) async {
    var taps = 0;
    await tester.pumpWidget(testApp(
      SelectionCard(
        icon: Icons.inbox,
        title: 'A',
        description: 'B',
        selected: false,
        onTap: () => taps++,
      ),
      language: 'en',
    ));
    await tester.pumpAndSettle();
    await tester.tap(find.text('A'));
    expect(taps, 1);
  });

  testWidgets('rejected document shows the reason and re-upload',
      (tester) async {
    await tester.pumpWidget(testApp(
      DocumentTile(
        title: 'Doc',
        status: DocumentStatus.rejected,
        rejectionReason: 'blurry',
        onUpload: () {},
      ),
      language: 'en',
    ));
    await tester.pumpAndSettle();
    expect(find.text('Rejection reason: blurry'), findsOneWidget);
    expect(find.text('Upload again'), findsOneWidget);
  });

  testWidgets('countdown expires once', (tester) async {
    var now = DateTime(2026, 1, 1, 10);
    var expired = 0;
    await tester.pumpWidget(testApp(
      DeadlineCountdown(
        deadline: DateTime(2026, 1, 1, 10, 0, 2),
        now: () => now,
        onExpired: () => expired++,
      ),
      language: 'en',
    ));
    await tester.pump();
    expect(find.text('00:02'), findsOneWidget);
    now = DateTime(2026, 1, 1, 10, 0, 3);
    await tester.pump(const Duration(seconds: 1));
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('Deadline expired'), findsOneWidget);
    expect(expired, 1);
  });

  testWidgets('error state offers retry', (tester) async {
    var retries = 0;
    await tester.pumpWidget(testApp(
      ViewStateBuilder<int>(
        state: const ViewError<int>(),
        onRefresh: () async => retries++,
        builder: (_, value) => Text('$value'),
      ),
      language: 'en',
    ));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Try again'));
    expect(retries, 1);
  });
}
