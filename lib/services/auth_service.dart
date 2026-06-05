import 'package:shared_preferences/shared_preferences.dart';
import 'api_service.dart';
import '../models/user_model.dart';
import '../config/constants.dart';

class AuthService {
  final ApiService _api = ApiService();

  Future<Map<String, dynamic>> sendOtp(String phone) async {
    final response = await _api.post('/auth/send-otp', data: {'phone': phone});
    return response.data;
  }

  Future<AuthResult> verifyOtp(String phone, String otp) async {
    final response =
        await _api.post('/auth/verify-otp', data: {'phone': phone, 'otp': otp});
    final data = response.data['data'];
    final result = AuthResult.fromJson(data);
    await _saveSession(result);
    return result;
  }

  Future<AuthResult> login(String phone, String password) async {
    final response = await _api
        .post('/auth/login', data: {'phone': phone, 'password': password});
    final data = response.data['data'];
    final result = AuthResult.fromJson(data);
    await _saveSession(result);
    return result;
  }

  Future<AuthResult> register(
      {required String name, required String phone, String? email}) async {
    final response = await _api.post('/auth/register',
        data: {'name': name, 'phone': phone, if (email != null) 'email': email});
    final data = response.data['data'];
    final result = AuthResult.fromJson(data);
    await _saveSession(result);
    return result;
  }

  Future<User> getProfile() async {
    final response = await _api.get('/auth/me');
    return User.fromJson(response.data['data']);
  }

  Future<void> logout() async {
    try {
      await _api.post('/auth/logout');
    } catch (_) {}
    await _clearSession();
  }

  Future<void> _saveSession(AuthResult result) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(AppConstants.accessTokenKey, result.accessToken);
    await prefs.setString(AppConstants.refreshTokenKey, result.refreshToken);
    await prefs.setString(AppConstants.userRoleKey, result.user.roleName ?? '');
    await prefs.setString(AppConstants.userIdKey, result.user.id);
  }

  Future<void> _clearSession() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(AppConstants.accessTokenKey);
    await prefs.remove(AppConstants.refreshTokenKey);
    await prefs.remove(AppConstants.userRoleKey);
    await prefs.remove(AppConstants.userIdKey);
  }

  Future<bool> isLoggedIn() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString(AppConstants.accessTokenKey) != null;
  }

  Future<String?> getSavedRole() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString(AppConstants.userRoleKey);
  }
}

class AuthResult {
  final User user;
  final String accessToken;
  final String refreshToken;

  AuthResult(
      {required this.user,
      required this.accessToken,
      required this.refreshToken});

  factory AuthResult.fromJson(Map<String, dynamic> json) => AuthResult(
        user: User.fromJson(json['user']),
        accessToken: json['accessToken'],
        refreshToken: json['refreshToken'],
      );
}
