import 'dart:async';

import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/app/app_config.dart';
import '../domain/auth_failure.dart';
import '../domain/auth_repository.dart';
import '../domain/login_identifier.dart';
import '../domain/login_identifier_parser.dart';
import '../domain/session_store.dart';
import 'auth_state.dart';

/// Sign-in for one build: phone or email, then the code, then signed in. A
/// saved session is restored on start and kept until sign-out or expiry.
class AuthCubit extends Cubit<AuthState> {
  AuthCubit(
    this._repository, {
    required this.app,
    SessionStore? store,
    this.resendCooldown = defaultResendCooldown,
    DateTime Function()? clock,
  })  : _store = store,
        _clock = clock ?? DateTime.now,
        super(
          AuthState(
            status: store == null ? AuthStatus.signedOut : AuthStatus.restoring,
          ),
        );

  final AuthRepository _repository;
  final AppKind app;
  final SessionStore? _store;
  final DateTime Function() _clock;

  /// How long before the code can be sent again. Zero allows an immediate
  /// resend and starts no timer.
  final Duration resendCooldown;

  Timer? _timer;

  /// Loads the saved session, if any and not expired.
  Future<void> restore() async {
    final store = _store;
    if (store == null) return;
    final session = await store.load();
    if (isClosed) return;
    if (session == null) {
      emit(const AuthState());
      return;
    }
    if (session.isExpired(_clock())) {
      await store.clear();
      if (isClosed) return;
      emit(const AuthState());
      return;
    }
    emit(
      AuthState(
        status: AuthStatus.signedIn,
        identifier: session.identifier,
        session: session,
      ),
    );
  }

  Future<void> submitIdentifier(String input, IdentifierKind kind) async {
    final identifier = parseIdentifier(input, kind);
    if (identifier == null) {
      emit(
        AuthState(
          failure: kind == IdentifierKind.phone
              ? AuthFailure.invalidPhone
              : AuthFailure.invalidEmail,
        ),
      );
      return;
    }
    emit(AuthState(status: AuthStatus.sendingCode, identifier: identifier));
    try {
      await _repository.requestCode(identifier: identifier, app: app);
      if (isClosed) return;
      _startCooldown(identifier);
    } on AuthException catch (e) {
      if (isClosed) return;
      emit(AuthState(identifier: identifier, failure: e.failure));
    }
  }

  Future<void> submitCode(String input) async {
    final identifier = state.identifier;
    if (identifier == null || state.status != AuthStatus.awaitingCode) return;
    final code = input.trim();
    if (code.length != otpLength) {
      emit(
        AuthState(
          status: AuthStatus.awaitingCode,
          identifier: identifier,
          failure: AuthFailure.wrongCode,
          resendSeconds: state.resendSeconds,
        ),
      );
      return;
    }
    emit(
      AuthState(
        status: AuthStatus.verifying,
        identifier: identifier,
        resendSeconds: state.resendSeconds,
      ),
    );
    try {
      final session = await _repository.verifyCode(
        identifier: identifier,
        code: code,
        app: app,
      );
      if (isClosed) return;
      _timer?.cancel();
      await _store?.save(session);
      if (isClosed) return;
      emit(
        AuthState(
          status: AuthStatus.signedIn,
          identifier: identifier,
          session: session,
        ),
      );
    } on AuthException catch (e) {
      if (isClosed) return;
      emit(
        AuthState(
          status: AuthStatus.awaitingCode,
          identifier: identifier,
          failure: e.failure,
          resendSeconds: state.resendSeconds,
        ),
      );
    }
  }

  Future<void> resendCode() async {
    final identifier = state.identifier;
    if (identifier == null ||
        state.status != AuthStatus.awaitingCode ||
        state.resendSeconds > 0) {
      return;
    }
    try {
      await _repository.requestCode(identifier: identifier, app: app);
      if (isClosed) return;
      _startCooldown(identifier);
    } on AuthException catch (e) {
      if (isClosed) return;
      emit(
        AuthState(
          status: AuthStatus.awaitingCode,
          identifier: identifier,
          failure: e.failure,
        ),
      );
    }
  }

  /// Back to the first step.
  void changeIdentifier() {
    _timer?.cancel();
    emit(const AuthState());
  }

  Future<void> signOut() async {
    _timer?.cancel();
    await _repository.signOut();
    await _store?.clear();
    if (isClosed) return;
    emit(const AuthState());
  }

  void _startCooldown(LoginIdentifier identifier) {
    _timer?.cancel();
    final seconds = resendCooldown.inSeconds;
    emit(
      AuthState(
        status: AuthStatus.awaitingCode,
        identifier: identifier,
        resendSeconds: seconds,
      ),
    );
    if (seconds <= 0) return;
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (state.status != AuthStatus.awaitingCode &&
          state.status != AuthStatus.verifying) {
        timer.cancel();
        return;
      }
      final left = state.resendSeconds - 1;
      emit(
        AuthState(
          status: state.status,
          identifier: state.identifier,
          failure: state.failure,
          resendSeconds: left < 0 ? 0 : left,
        ),
      );
      if (left <= 0) timer.cancel();
    });
  }

  @override
  Future<void> close() {
    _timer?.cancel();
    return super.close();
  }
}
