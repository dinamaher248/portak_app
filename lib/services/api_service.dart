import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../config/constants.dart';

class ApiService {
  static final ApiService _instance = ApiService._internal();
  factory ApiService() => _instance;
  ApiService._internal();

  late final Dio _dio;

  /// Resolve the correct API base URL at runtime.
  /// On web, auto-detect based on the current page origin.
  /// Supports Replit proxy (slug-PORT.user.replit.dev) and localhost.
  static String resolveApiUrl() {
    if (kIsWeb) {
      final uri = Uri.base;
      final host = uri.host;
      final scheme = uri.scheme;

      // Local development
      if (host == 'localhost' || host == '127.0.0.1' || host == '0.0.0.0') {
        return '$scheme://localhost:3001/api';
      }

      // Replit proxy: subdomain embeds the port as "-PORT."
      // e.g. workspace-5000.username.replit.dev → workspace-3001.username.replit.dev
      final apiHost = host.replaceAllMapped(
        RegExp(r'-(\d+)\.'),
        (_) => '-3001.',
      );
      return '$scheme://$apiHost/api';
    }
    return AppConstants.apiBaseUrl;
  }

  void initialize() {
    _dio = Dio(BaseOptions(
      baseUrl: resolveApiUrl(),
      connectTimeout: const Duration(seconds: 30),
      receiveTimeout: const Duration(seconds: 30),
      headers: {'Content-Type': 'application/json'},
    ));

    _dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) async {
        final prefs = await SharedPreferences.getInstance();
        final token = prefs.getString(AppConstants.accessTokenKey);
        if (token != null) {
          options.headers['Authorization'] = 'Bearer $token';
        }
        return handler.next(options);
      },
      onError: (error, handler) async {
        if (error.response?.statusCode == 401) {
          final refreshed = await _refreshToken();
          if (refreshed) {
            final prefs = await SharedPreferences.getInstance();
            final token = prefs.getString(AppConstants.accessTokenKey);
            error.requestOptions.headers['Authorization'] = 'Bearer $token';
            final retryResponse = await _dio.fetch(error.requestOptions);
            return handler.resolve(retryResponse);
          }
        }
        return handler.next(error);
      },
    ));
  }

  Future<bool> _refreshToken() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final refreshToken = prefs.getString(AppConstants.refreshTokenKey);
      if (refreshToken == null) return false;
      final response = await Dio().post(
        '${resolveApiUrl()}/auth/refresh',
        data: {'refreshToken': refreshToken},
      );
      if (response.data['success'] == true) {
        final tokens = response.data['data'];
        await prefs.setString(AppConstants.accessTokenKey, tokens['accessToken']);
        await prefs.setString(AppConstants.refreshTokenKey, tokens['refreshToken']);
        return true;
      }
      return false;
    } catch (_) {
      return false;
    }
  }

  Future<Response> get(String path, {Map<String, dynamic>? params}) =>
      _dio.get(path, queryParameters: params);

  Future<Response> post(String path, {dynamic data}) =>
      _dio.post(path, data: data);

  Future<Response> patch(String path, {dynamic data}) =>
      _dio.patch(path, data: data);

  Future<Response> put(String path, {dynamic data}) =>
      _dio.put(path, data: data);

  Future<Response> delete(String path) => _dio.delete(path);

  Future<Response> uploadFile(String path, FormData formData,
          {Function(int, int)? onProgress}) =>
      _dio.post(path,
          data: formData,
          onSendProgress: onProgress,
          options: Options(headers: {'Content-Type': 'multipart/form-data'}));

  Dio get dio => _dio;
}
