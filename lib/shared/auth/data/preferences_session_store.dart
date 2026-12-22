import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/app/app_config.dart';
import '../domain/auth_session.dart';
import '../domain/login_identifier.dart';
import '../domain/login_identifier_parser.dart';
import '../domain/session_store.dart';

/// Saves the session in shared preferences, one entry per build: who is
/// signed in and the API token they carry.
///
/// Shared preferences is plain text on disk. Development only; a release
/// build must keep the token in secure storage instead.
class PreferencesSessionStore implements SessionStore {
  PreferencesSessionStore(this._preferences, this.app);

  final SharedPreferences _preferences;
  final AppKind app;

  String get _key => 'auth_session_${app.name}';

  @override
  Future<AuthSession?> load() async {
    final raw = _preferences.getString(_key);
    if (raw == null) return null;
    try {
      final map = jsonDecode(raw) as Map<String, dynamic>;
      final kind = IdentifierKind.values.byName(map['kind'] as String);
      final identifier = parseIdentifier(map['identifier'] as String, kind);
      if (identifier == null || map['app'] != app.name) {
        await clear();
        return null;
      }
      final expires = map['expiresAt'] as String?;
      return AuthSession(
        userId: map['userId'] as String,
        displayName: map['displayName'] as String,
        identifier: identifier,
        app: app,
        expiresAt: expires == null ? null : DateTime.parse(expires),
        token: map['token'] as String?,
      );
    } catch (_) {
      // A damaged entry must never block signing in again.
      await clear();
      return null;
    }
  }

  @override
  Future<void> save(AuthSession session) async {
    await _preferences.setString(
      _key,
      jsonEncode({
        'userId': session.userId,
        'displayName': session.displayName,
        'kind': session.identifier.kind.name,
        'identifier': session.identifier.value,
        'app': session.app.name,
        'expiresAt': session.expiresAt?.toIso8601String(),
        'token': session.token,
      }),
    );
  }

  @override
  Future<void> clear() async {
    await _preferences.remove(_key);
  }
}
