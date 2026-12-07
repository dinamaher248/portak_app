import 'package:equatable/equatable.dart';

import '../../../core/app/app_config.dart';
import 'phone_number.dart';

/// Who is signed in to one build. Kept in memory only; a real session needs
/// the approved API contract.
class AuthSession extends Equatable {
  const AuthSession({
    required this.userId,
    required this.displayName,
    required this.phone,
    required this.app,
  });

  final String userId;
  final String displayName;
  final PhoneNumber phone;
  final AppKind app;

  @override
  List<Object?> get props => [userId, displayName, phone, app];
}
