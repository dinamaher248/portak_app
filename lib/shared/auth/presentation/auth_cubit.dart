import 'dart:async';

import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/app/app_config.dart';
import '../domain/auth_failure.dart';
import '../domain/auth_repository.dart';
import '../domain/phone_number.dart';
import 'auth_state.dart';

/// Sign-in for one build: phone number, then code, then signed in.
class AuthCubit extends Cubit<AuthState> {
  AuthCubit(
    this._repository, {
    required this.app,
    this.resendCooldown = const Duration(seconds: 30),
  }) : super(const AuthState());

  final AuthRepository _repository;
  final AppKind app;

  /// How long before the code can be sent again. A sample value: the real
  /// rule is not decided. Zero allows an immediate resend and starts no timer.
  final Duration resendCooldown;

  Timer? _timer;

  Future<void> submitPhone(String input) async {
    final phone = PhoneNumber.tryParse(input);
    if (phone == null) {
      emit(const AuthState(failure: AuthFailure.invalidPhone));
      return;
    }
    emit(AuthState(status: AuthStatus.sendingCode, phone: phone));
    try {
      await _repository.requestCode(phone: phone, app: app);
      if (isClosed) return;
      _startCooldown(phone);
    } on AuthException catch (e) {
      if (isClosed) return;
      emit(AuthState(phone: phone, failure: e.failure));
    }
  }

  Future<void> submitCode(String input) async {
    final phone = state.phone;
    if (phone == null || state.status != AuthStatus.awaitingCode) return;
    final code = input.trim();
    if (code.length != otpLength) {
      emit(
        AuthState(
          status: AuthStatus.awaitingCode,
          phone: phone,
          failure: AuthFailure.wrongCode,
          resendSeconds: state.resendSeconds,
        ),
      );
      return;
    }
    emit(
      AuthState(
        status: AuthStatus.verifying,
        phone: phone,
        resendSeconds: state.resendSeconds,
      ),
    );
    try {
      final session =
          await _repository.verifyCode(phone: phone, code: code, app: app);
      if (isClosed) return;
      _timer?.cancel();
      emit(
        AuthState(
          status: AuthStatus.signedIn,
          phone: phone,
          session: session,
        ),
      );
    } on AuthException catch (e) {
      if (isClosed) return;
      emit(
        AuthState(
          status: AuthStatus.awaitingCode,
          phone: phone,
          failure: e.failure,
          resendSeconds: _secondsLeft,
        ),
      );
    }
  }

  Future<void> resendCode() async {
    final phone = state.phone;
    if (phone == null ||
        state.status != AuthStatus.awaitingCode ||
        state.resendSeconds > 0) {
      return;
    }
    try {
      await _repository.requestCode(phone: phone, app: app);
      if (isClosed) return;
      _startCooldown(phone);
    } on AuthException catch (e) {
      if (isClosed) return;
      emit(
        AuthState(
          status: AuthStatus.awaitingCode,
          phone: phone,
          failure: e.failure,
        ),
      );
    }
  }

  /// Back to the phone number step.
  void changeNumber() {
    _timer?.cancel();
    emit(const AuthState());
  }

  Future<void> signOut() async {
    _timer?.cancel();
    await _repository.signOut();
    if (isClosed) return;
    emit(const AuthState());
  }

  int get _secondsLeft => state.resendSeconds;

  void _startCooldown(PhoneNumber phone) {
    _timer?.cancel();
    final seconds = resendCooldown.inSeconds;
    emit(
      AuthState(
        status: AuthStatus.awaitingCode,
        phone: phone,
        resendSeconds: seconds,
      ),
    );
    if (seconds <= 0) return;
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      final left = state.resendSeconds - 1;
      if (state.status != AuthStatus.awaitingCode &&
          state.status != AuthStatus.verifying) {
        timer.cancel();
        return;
      }
      emit(
        AuthState(
          status: state.status,
          phone: state.phone,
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
