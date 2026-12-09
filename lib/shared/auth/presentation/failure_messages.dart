import '../../../core/l10n/l10n.dart';
import '../domain/auth_failure.dart';

extension AuthFailureMessage on AuthFailure {
  String message(AppLocalizations l10n) {
    switch (this) {
      case AuthFailure.invalidPhone:
        return l10n.authErrInvalidPhone;
      case AuthFailure.invalidEmail:
        return l10n.authErrInvalidEmail;
      case AuthFailure.notRegistered:
        return l10n.authErrNotRegistered;
      case AuthFailure.wrongCode:
        return l10n.authErrWrongCode;
      case AuthFailure.codeExpired:
        return l10n.authErrCodeExpired;
      case AuthFailure.tooManyAttempts:
        return l10n.authErrTooManyAttempts;
      case AuthFailure.offline:
        return l10n.authErrOffline;
      case AuthFailure.serverError:
        return l10n.authErrServer;
      case AuthFailure.unavailable:
        return l10n.authErrUnavailable;
    }
  }
}
