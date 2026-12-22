import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/api/api.dart';
import '../../../core/app/app_config.dart';
import '../domain/auth_failure.dart';
import '../domain/auth_repository.dart';
import '../domain/auth_session.dart';
import '../domain/login_identifier.dart';
import '../domain/second_factor.dart';
import '../domain/session_store.dart';
import 'api_connection.dart';
import 'preferences_session_store.dart';

/// Sign-in against the Laravel API: `POST /auth/otp/request`, then
/// `POST /auth/otp/verify`, which answers with the bearer token the rest of
/// the app uses.
///
/// One token belongs to one audience, so the audience is decided by the build
/// ([apiAudienceFor]). The token goes into the [ApiConnection], which every
/// other API repository shares; a 401 from any call clears it.
class ApiAuthRepository implements AuthRepository {
  ApiAuthRepository({
    required this.kind,
    ApiConnection? connection,
    ApiClient? client,
    SessionStore? store,
    String? deviceName,
  })  : connection = connection ?? ApiConnection(),
        _client = client,
        _store = store,
        _deviceName = deviceName ?? 'portak-${kind.name}';

  /// Which build this is; decides the audience and where the session is kept.
  final AppKind kind;
  final ApiConnection connection;
  final String _deviceName;

  final ApiClient? _client;
  final SessionStore? _store;
  SessionStore? _createdStore;
  bool _loadedToken = false;

  ApiClient get client => _client ?? connection.client;

  /// The bearer token of the signed-in person, or null.
  ///
  /// Reads the saved session the first time, so a session restored on start
  /// keeps working without signing in again.
  Future<String?> token() async {
    if (_loadedToken) return connection.token;
    _loadedToken = true;
    final saved = connection.token;
    if (saved != null) return saved;
    final session = await (await _sessionStore()).load();
    connection.token = session?.token;
    return connection.token;
  }

  @override
  Future<void> requestCode({
    required LoginIdentifier identifier,
    required AppKind app,
  }) async {
    try {
      await client.send(
        'POST',
        '/auth/otp/request',
        body: <String, Object?>{
          _fieldFor(identifier.kind): identifier.value,
          'audience': apiAudienceFor(app),
        },
      );
    } on ApiException catch (error) {
      throw AuthException(_failureFor(error));
    } on ApiTransportException catch (error) {
      throw AuthException(_failureForTransport(error));
    }
  }

  @override
  Future<AuthSession> verifyCode({
    required LoginIdentifier identifier,
    required String code,
    required AppKind app,
  }) async {
    final Map<String, Object?> data;
    try {
      data = asJsonMap(
        await client.send(
          'POST',
          '/auth/otp/verify',
          body: <String, Object?>{
            _fieldFor(identifier.kind): identifier.value,
            'code': code,
            'audience': apiAudienceFor(app),
            'device_name': _deviceName,
          },
        ),
      );
    } on ApiException catch (error) {
      throw AuthException(_failureFor(error));
    } on ApiTransportException catch (error) {
      throw AuthException(_failureForTransport(error));
    }
    return _sessionFrom(data, identifier, app);
  }

  /// The staff second step. The app has no screen for it yet; this is the
  /// call that screen will make.
  Future<AuthSession> verifySecondFactor({
    required String challengeId,
    required String proof,
    required LoginIdentifier identifier,
    required AppKind app,
  }) async {
    final Map<String, Object?> data;
    try {
      data = asJsonMap(
        await client.send(
          'POST',
          '/auth/second-factor/verify',
          body: <String, Object?>{
            'auth_challenge_id': challengeId,
            'proof': proof,
          },
        ),
      );
    } on ApiException catch (error) {
      throw AuthException(_failureFor(error));
    } on ApiTransportException catch (error) {
      throw AuthException(_failureForTransport(error));
    }
    return _sessionFrom(data, identifier, app);
  }

  @override
  Future<void> signOut() async {
    try {
      await client.send('POST', '/auth/logout');
    } catch (_) {
      // Signing out on this device must work with no connection too.
    }
    connection.token = null;
    _loadedToken = true;
  }

  AuthSession _sessionFrom(
    Map<String, Object?> data,
    LoginIdentifier identifier,
    AppKind app,
  ) {
    final token = asString(data['token']);
    if (token == null) {
      // Staff sign-in answers with a challenge and no token.
      final challenge = asJsonMap(data['auth_challenge']);
      throw SecondFactorRequiredException(
        SecondFactorChallenge(
          id: asString(challenge['id']) ?? '',
          method: asString(challenge['method']) ?? 'unknown',
          expiresAt: asDate(challenge['expires_at']),
          hint: asString(asJsonMap(challenge['payload'])['hint']),
        ),
      );
    }
    final user = asJsonMap(data['user']);
    connection.token = token;
    _loadedToken = true;
    return AuthSession(
      userId: asString(user['id']) ?? asInt(user['id'])?.toString() ?? '',
      displayName: asStringOr(user['name'], identifier.display),
      identifier: identifier,
      app: app,
      expiresAt: asDate(data['expires_at']),
      token: token,
    );
  }

  Future<SessionStore> _sessionStore() async {
    final injected = _store;
    if (injected != null) return injected;
    final created = _createdStore;
    if (created != null) return created;
    final preferences = await SharedPreferences.getInstance();
    final store = PreferencesSessionStore(preferences, kind);
    _createdStore = store;
    return store;
  }

  String _fieldFor(IdentifierKind kind) =>
      kind == IdentifierKind.phone ? 'phone' : 'email';

  AuthFailure _failureFor(ApiException error) {
    if (error.hasCode('otp_invalid')) return AuthFailure.wrongCode;
    if (error.hasCode('otp_expired')) return AuthFailure.codeExpired;
    if (error.hasCode('too_many_attempts') ||
        error.hasCode('too_many_requests') ||
        error.hasCode('resend_too_soon') ||
        error.hasCode('resend_limit_reached') ||
        error.isThrottled) {
      return AuthFailure.tooManyAttempts;
    }
    if (error.hasCode('audience_not_eligible') ||
        error.hasCode('audience_not_available_yet')) {
      return AuthFailure.notRegistered;
    }
    return AuthFailure.serverError;
  }

  AuthFailure _failureForTransport(ApiTransportException error) =>
      error.failure == ApiTransportFailure.offline
          ? AuthFailure.offline
          : AuthFailure.serverError;
}
