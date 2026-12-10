import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../core/constants/app_constants.dart';
import '../../core/constants/app_strings.dart';
import '../../core/errors/app_exception.dart';

/// HTTP client terpusat untuk API v1 (`/api/v1`). Menangani:
/// - Normalisasi `API_BASE_URL` dan prefiks tunggal `/api/v1`
/// - Header `Accept` + `Authorization: Bearer` via interceptor (tanpa logging token)
/// - Interceptor 401 -> hapus token -> arahkan ke login satu kali (cegah loop)
/// - Parsing format galat seragam `{message, errors, code}` ke pesan Indonesia ramah
class ApiClient {
  static const Duration _maxRetryAfter = Duration(seconds: 240);

  ApiClient({
    FlutterSecureStorage? storage,
    Dio? dio,
    String? baseUrl,
    HttpClientAdapter? httpClientAdapter,
    this._onUnauthorized,
  }) : _storage = storage ?? const FlutterSecureStorage() {
    final resolved = AppConstants.normalizeApiBaseUrl(
      baseUrl ?? AppConstants.apiBaseUrl,
    );
    final resolvedWithSlash = '$resolved/';
    _dio =
        dio ??
        Dio(
          BaseOptions(
            baseUrl: resolvedWithSlash,
            connectTimeout: const Duration(
              seconds: AppConstants.httpTimeoutSeconds,
            ),
            receiveTimeout: const Duration(
              seconds: AppConstants.httpTimeoutSeconds,
            ),
            headers: {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
            },
          ),
        );
    if (dio != null && dio.options.baseUrl.isEmpty) {
      _dio.options.baseUrl = resolvedWithSlash;
    }
    if (httpClientAdapter != null) {
      _dio.httpClientAdapter = httpClientAdapter;
    }
    _installInterceptors();
  }

  static const String _extraRequiresAuth = 'requiresAuth';

  final FlutterSecureStorage _storage;
  final FutureOr<void> Function()? _onUnauthorized;
  late final Dio _dio;

  bool _handlingUnauthorized = false;

  void _installInterceptors() {
    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          final requiresAuth = options.extra[_extraRequiresAuth] == true;
          if (requiresAuth) {
            final token = await _storage.read(key: AppConstants.tokenKey);
            if (token != null && token.isNotEmpty) {
              options.headers['Authorization'] = 'Bearer $token';
            }
          }
          handler.next(options);
        },
        onError: (err, handler) async {
          final status = err.response?.statusCode;
          final requiresAuth =
              err.requestOptions.extra[_extraRequiresAuth] == true;
          if (status == 401 && requiresAuth) {
            // keepGuard: jangan reset penjaga di tengah dua request paralel
            // yang sama-sama 401, agar callback redirect tetap sekali.
            await clearToken(keepGuard: true);
            await _triggerUnauthorizedOnce();
          }
          handler.next(err);
        },
      ),
    );
  }

  Future<void> _triggerUnauthorizedOnce() async {
    if (_handlingUnauthorized) return;
    _handlingUnauthorized = true;
    try {
      await _onUnauthorized?.call();
    } catch (_) {
      // Abaikan galat navigasi agar exception 401 tetap sampai ke pemanggil.
    }
  }

  // ── Helpers ──────────────────────────────────────────────────────────────

  String _normalizePath(String path) {
    var clean = path.trim();
    if (clean.contains('://') || clean.startsWith('//')) {
      throw ArgumentError.value(
        path,
        'path',
        'Path API harus relatif terhadap API_BASE_URL.',
      );
    }
    while (clean.startsWith('/')) {
      clean = clean.substring(1);
    }
    return clean;
  }

  Duration? _parseRetryAfter(String? rawHeader) {
    if (rawHeader == null) return null;
    final trimmed = rawHeader.trim();
    if (trimmed.isEmpty) return null;

    final seconds = int.tryParse(trimmed);
    if (seconds != null) {
      if (seconds <= 0) return null;
      final duration = Duration(seconds: seconds);
      return duration > _maxRetryAfter ? _maxRetryAfter : duration;
    }

    try {
      final date = HttpDate.parse(trimmed).toUtc();
      final diff = date.difference(DateTime.now().toUtc());
      if (diff.isNegative || diff == Duration.zero) return null;
      return diff > _maxRetryAfter ? _maxRetryAfter : diff;
    } catch (_) {
      return null;
    }
  }

  String _sanitizeFieldMessage(String raw) {
    final trimmed = raw.trim();
    if (trimmed.isEmpty) return AppStrings.validationError;
    final lower = trimmed.toLowerCase();
    if (lower.contains('sqlstate') ||
        lower.contains('stack trace') ||
        lower.contains('exception') ||
        trimmed.length > 220) {
      return AppStrings.validationError;
    }
    return trimmed;
  }

  AppException _mapError(Object e, {required bool isLoginRequest}) {
    if (e is AppException) return e;
    if (e is DioException) {
      if (e.type == DioExceptionType.connectionTimeout ||
          e.type == DioExceptionType.receiveTimeout ||
          e.type == DioExceptionType.sendTimeout) {
        return const TimeoutException();
      }
      if (e.type == DioExceptionType.connectionError ||
          (e.type == DioExceptionType.unknown && e.response == null)) {
        return const NetworkException();
      }

      final response = e.response;
      final status = response?.statusCode;
      final data = response?.data;
      final code =
          data is Map && data['code'] is String ? data['code'] as String : null;

      if (status == 401) {
        if (isLoginRequest) {
          return UnauthorizedException(AppStrings.invalidCredentials, code);
        }
        return UnauthorizedException(AppStrings.sessionExpired, code);
      }
      if (status == 403) {
        return ForbiddenException(AppStrings.accessDenied, code);
      }
      if (status == 404) {
        return NotFoundException(AppStrings.notFoundError, code);
      }
      if (status == 409) {
        final message = data is Map && data['message'] is String
            ? data['message'] as String
            : 'Operasi tidak dapat dilakukan saat ini.';
        return ConflictException(message);
      }
      if (status == 422) {
        Map<String, List<String>>? errors;
        if (data is Map && data['errors'] is Map) {
          final raw = data['errors'] as Map;
          errors = raw.map(
            (k, v) {
              final list = v is List
                  ? v.map((x) => _sanitizeFieldMessage(x.toString())).toList()
                  : <String>[_sanitizeFieldMessage(v.toString())];
              return MapEntry(k.toString(), list);
            },
          );
        }
        return ValidationException(
          AppStrings.validationError,
          errors: errors,
          serverMessage: data is Map && data['message'] is String
              ? data['message'] as String
              : null,
          code: code ?? 'validation_error',
        );
      }
      if (status == 429) {
        final retryAfter = _parseRetryAfter(
          response?.headers.value('retry-after'),
        );
        return TooManyRequestsException(retryAfter: retryAfter, code: code);
      }
      if (status != null && status >= 500) {
        return ServerException(AppStrings.serverError, code);
      }
      final contentType =
          response?.headers.value(Headers.contentTypeHeader)?.toLowerCase() ?? '';
      if (response != null &&
          (!contentType.contains('json') || data is String)) {
        return ServerException(AppStrings.serverError, code);
      }
    }
    return const UnknownException();
  }

  /// Simpan token ke secure storage dan reset penjaga 401.
  Future<void> saveToken(String token) async {
    _handlingUnauthorized = false;
    await _storage.write(key: AppConstants.tokenKey, value: token);
  }

  /// Hapus token dan profil pengguna dari secure storage.
  ///
  /// [keepGuard] dipakai interceptor 401 agar penjaga "redirect sekali" tidak
  /// ter-reset saat dua request paralel sama-sama menerima 401.
  Future<void> clearToken({bool keepGuard = false}) async {
    if (!keepGuard) _handlingUnauthorized = false;
    await _storage.delete(key: AppConstants.tokenKey);
    await _storage.delete(key: AppConstants.userKey);
  }

  /// Baca token (untuk cek sesi saat startup).
  Future<String?> readToken() => _storage.read(key: AppConstants.tokenKey);

  // ── HTTP Methods ─────────────────────────────────────────────────────────

  Future<dynamic> get(
    String path, {
    Map<String, dynamic>? queryParameters,
    bool requiresAuth = true,
  }) async {
    final normalized = _normalizePath(path);
    try {
      final response = await _dio.get<dynamic>(
        normalized,
        queryParameters: queryParameters,
        options: Options(extra: {_extraRequiresAuth: requiresAuth}),
      );
      return response.data;
    } catch (e) {
      throw _mapError(e, isLoginRequest: false);
    }
  }

  /// Unduh berkas biner (mis. snapshot deteksi) dengan header autentikasi
  /// otomatis. Hasil hanya di memori; tidak ada berkas yang ditulis ke disk.
  Future<Uint8List> getBytes(String path, {bool requiresAuth = true}) async {
    final normalized = _normalizePath(path);
    try {
      final response = await _dio.get<dynamic>(
        normalized,
        options: Options(
          extra: {_extraRequiresAuth: requiresAuth},
          responseType: ResponseType.bytes,
        ),
      );
      final data = response.data;
      if (data is List<int>) {
        if (data.isEmpty) throw const InvalidResponseException();
        return data is Uint8List ? data : Uint8List.fromList(data);
      }
      throw const InvalidResponseException();
    } catch (e) {
      throw _mapError(e, isLoginRequest: false);
    }
  }

  Future<dynamic> post(
    String path, {
    required Map<String, dynamic> body,
    bool requiresAuth = false,
  }) async {
    final normalized = _normalizePath(path);
    final isLoginRequest = !requiresAuth && normalized == 'login';
    try {
      final response = await _dio.post<dynamic>(
        normalized,
        data: jsonEncode(body),
        options: Options(extra: {_extraRequiresAuth: requiresAuth}),
      );
      return response.data;
    } catch (e) {
      throw _mapError(e, isLoginRequest: isLoginRequest);
    }
  }

  Future<dynamic> patch(
    String path, {
    Map<String, dynamic>? body,
    bool requiresAuth = true,
  }) async {
    final normalized = _normalizePath(path);
    try {
      final response = await _dio.patch<dynamic>(
        normalized,
        data: body != null ? jsonEncode(body) : null,
        options: Options(extra: {_extraRequiresAuth: requiresAuth}),
      );
      return response.data;
    } catch (e) {
      throw _mapError(e, isLoginRequest: false);
    }
  }

  Future<dynamic> delete(
    String path, {
    Map<String, dynamic>? queryParameters,
    bool requiresAuth = true,
  }) async {
    final normalized = _normalizePath(path);
    try {
      final response = await _dio.delete<dynamic>(
        normalized,
        queryParameters: queryParameters,
        options: Options(extra: {_extraRequiresAuth: requiresAuth}),
      );
      return response.data;
    } catch (e) {
      throw _mapError(e, isLoginRequest: false);
    }
  }
}
