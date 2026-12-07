import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/layout/layout.dart';

void main() {
  test('width classes change at 600 and 1024', () {
    expect(Breakpoints.of(360), WindowClass.compact);
    expect(Breakpoints.of(599.9), WindowClass.compact);
    expect(Breakpoints.of(600), WindowClass.medium);
    expect(Breakpoints.of(768), WindowClass.medium);
    expect(Breakpoints.of(1023.9), WindowClass.medium);
    expect(Breakpoints.of(1024), WindowClass.expanded);
    expect(Breakpoints.of(1920), WindowClass.expanded);
  });

  test('content never grows past 1200 px', () {
    expect(Breakpoints.maxContentWidth, 1200);
  });
}
