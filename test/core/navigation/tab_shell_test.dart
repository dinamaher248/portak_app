import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:portak_app/core/navigation/navigation.dart';

void main() {
  const tabs = [
    TabDestination(path: '/', label: 'Home', icon: Icons.home),
    TabDestination(path: '/tracking', label: 'Tracking', icon: Icons.map),
    TabDestination(path: '/account', label: 'Account', icon: Icons.person),
  ];

  test('a path belongs to the tab that owns it', () {
    expect(tabIndexFor('/', tabs), 0);
    expect(tabIndexFor('/tracking', tabs), 1);
    expect(tabIndexFor('/tracking/ship-1', tabs), 1);
    expect(tabIndexFor('/account/settings', tabs), 2);
  });

  test('home matches only itself; other paths fall back to the first tab', () {
    expect(tabIndexFor('/request', tabs), 0);
    expect(tabIndexFor('/trackingx', tabs), 0);
  });
}
