import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../core/constants/app_constants.dart';
import '../../core/constants/app_strings.dart';
import '../../core/errors/app_exception.dart';
import '../../core/mock/mock_repositories.dart';
import '../../core/network/api_client.dart';
import '../../features/alerts/data/alert_repository.dart';
import '../../features/auth/data/auth_repository.dart';
import '../../features/auth/data/google_id_token_provider.dart';
import '../../features/auth/data/google_sign_in_id_token_provider.dart';
import '../../features/auth/data/user_model.dart';
import '../../features/auth/screens/login_screen.dart';
import '../../features/pond/data/detection_repository.dart';
import '../../features/pond/data/forecast_repository.dart';
import '../../features/pond/data/pond_repository.dart';
import '../../features/readings/data/reading_repository.dart';

// ── Core providers ────────────────────────────────────────────────────────────

final rootNavigatorKeyProvider = Provider<GlobalKey<NavigatorState>>(
  (_) => GlobalKey<NavigatorState>(),
);

final secureStorageProvider = Provider<FlutterSecureStorage>((_) {
  if (kIsWeb) {
    return const FlutterSecureStorage(
      webOptions: WebOptions(dbName: 'aiot_ras', publicKey: 'aiot_ras_key'),
    );
  }
  return const FlutterSecureStorage();
});

final apiClientProvider = Provider<ApiClient>((ref) {
  final storage = ref.watch(secureStorageProvider);
  return ApiClient(
    storage: storage,
    onUnauthorized: () => ref.read(authProvider.notifier).handleUnauthorized(),
  );
});

// ── Repository providers ──────────────────────────────────────────────────────

final authRepositoryProvider = Provider<AuthRepository>((ref) {
  if (AppConstants.useMock) return MockAuthRepository();
  return AuthRepositoryImpl(ref.watch(apiClientProvider));
});

final googleIdTokenProviderProvider = Provider<GoogleIdTokenProvider>(
  (_) => GoogleSignInIdTokenProvider(),
);

final pondRepositoryProvider = Provider<PondRepository>((ref) {
  if (AppConstants.useMock) return MockPondRepository();
  return PondRepositoryImpl(ref.watch(apiClientProvider));
});

final readingRepositoryProvider = Provider<ReadingRepository>((ref) {
  if (AppConstants.useMock) return MockReadingRepository();
  return ReadingRepositoryImpl(ref.watch(apiClientProvider));
});

final forecastRepositoryProvider = Provider<ForecastRepository>((ref) {
  if (AppConstants.useMock) return MockForecastRepository();
  return ForecastRepositoryImpl(ref.watch(apiClientProvider));
});

final detectionRepositoryProvider = Provider<DetectionRepository>((ref) {
  if (AppConstants.useMock) return MockDetectionRepository();
  return DetectionRepositoryImpl(ref.watch(apiClientProvider));
});

final alertRepositoryProvider = Provider<AlertRepository>((ref) {
  if (AppConstants.useMock) return MockAlertRepository();
  return AlertRepositoryImpl(ref.watch(apiClientProvider));
});

// ── Auth state ────────────────────────────────────────────────────────────────

enum SessionStatus {
  authenticated,
  unauthenticated,
  expired,
  serverUnreachable,
}

class AuthState {
  const AuthState({
    this.user,
    this.token,
    this.isLoading = false,
    this.error,
    this.fieldErrors,
  });

  final UserModel? user;
  final String? token;
  final bool isLoading;
  final String? error;
  final Map<String, List<String>>? fieldErrors;

  bool get isAuthenticated => token != null && token!.isNotEmpty;

  AuthState copyWith({
    UserModel? user,
    String? token,
    bool? isLoading,
    String? error,
    Map<String, List<String>>? fieldErrors,
    bool clearUser = false,
    bool clearToken = false,
    bool clearError = false,
    bool clearFieldErrors = false,
  }) =>
      AuthState(
        user: clearUser ? null : (user ?? this.user),
        token: clearToken ? null : (token ?? this.token),
        isLoading: isLoading ?? this.isLoading,
        error: clearError ? null : (error ?? this.error),
        fieldErrors:
            clearFieldErrors ? null : (fieldErrors ?? this.fieldErrors),
      );
}

class AuthNotifier extends Notifier<AuthState> {
  bool _isCheckingSession = false;
  bool _unauthorizedNavigated = false;

  @override
  AuthState build() => const AuthState();

  Future<void> init() async {
    final client = ref.read(apiClientProvider);
    final token = await client.readToken();
    if (token != null && token.isNotEmpty) {
      final storage = ref.read(secureStorageProvider);
      final userJson = await storage.read(key: AppConstants.userKey);
      UserModel? user;
      if (userJson != null) {
        try {
          user = UserModel.fromJson(
            jsonDecode(userJson) as Map<String, dynamic>,
          );
        } catch (_) {}
      }
      state = AuthState(token: token, user: user);
    }
  }

  /// Memeriksa keabsahan sesi ke backend saat layar pembuka (splash).
  /// Sesuai DESIGN.md 6.11: batas waktu maksimal 8 detik.
  Future<SessionStatus> checkSession() async {
    _isCheckingSession = true;
    try {
      final client = ref.read(apiClientProvider);
      final token = await client.readToken();
      if (token == null || token.isEmpty) {
        state = const AuthState();
        return SessionStatus.unauthenticated;
      }

      final repo = ref.read(authRepositoryProvider);
      // Validasi token ke endpoint /api/v1/me.
      final user = await repo.me();
      if (user != null) {
        final storage = ref.read(secureStorageProvider);
        await storage.write(
          key: AppConstants.userKey,
          value: jsonEncode(user.toJson()),
        );
        _unauthorizedNavigated = false;
        state = AuthState(token: token, user: user);
        return SessionStatus.authenticated;
      }
      state = const AuthState();
      return SessionStatus.unauthenticated;
    } on UnauthorizedException {
      await logout();
      state = const AuthState(error: AppStrings.sessionExpiredSplash);
      return SessionStatus.expired;
    } on NetworkException {
      state = state.copyWith(error: AppStrings.serverUnreachableSplash);
      return SessionStatus.serverUnreachable;
    } on TimeoutException {
      state = state.copyWith(error: AppStrings.serverUnreachableSplash);
      return SessionStatus.serverUnreachable;
    } catch (_) {
      state = state.copyWith(error: AppStrings.serverUnreachableSplash);
      return SessionStatus.serverUnreachable;
    } finally {
      _isCheckingSession = false;
    }
  }

  Future<bool> login(String email, String password) async {
    return _authenticate((repo) => repo.login(email, password));
  }

  Future<bool> loginWithGoogle(String idToken) async {
    return _authenticate((repo) => repo.loginWithGoogle(idToken));
  }

  Future<bool> _authenticate(
    Future<({String token, UserModel user})> Function(AuthRepository repo)
        authenticate,
  ) async {
    state = state.copyWith(
      isLoading: true,
      clearError: true,
      clearFieldErrors: true,
    );
    try {
      final repo = ref.read(authRepositoryProvider);
      final result = await authenticate(repo);
      final storage = ref.read(secureStorageProvider);
      await storage.write(
        key: AppConstants.userKey,
        value: jsonEncode(result.user.toJson()),
      );
      _unauthorizedNavigated = false;
      state = AuthState(token: result.token, user: result.user);
      return true;
    } on ValidationException catch (e) {
      state = state.copyWith(
        isLoading: false,
        error: e.message,
        fieldErrors: e.errors,
      );
      return false;
    } on AppException catch (e) {
      state = state.copyWith(
        isLoading: false,
        error: e.message,
        clearFieldErrors: true,
      );
      return false;
    } catch (_) {
      state = state.copyWith(
        isLoading: false,
        error: AppStrings.unknownError,
        clearFieldErrors: true,
      );
      return false;
    }
  }

  /// Menangani 401 pada sesi aktif satu kali saja (mencegah loop redirect).
  void handleUnauthorized() {
    if (_unauthorizedNavigated) return;
    if (_isCheckingSession && !state.isAuthenticated) return;

    final nav = ref.read(rootNavigatorKeyProvider).currentState;
    if (nav == null) return;

    _unauthorizedNavigated = true;
    state = const AuthState(error: AppStrings.sessionExpired);
    nav.pushAndRemoveUntil(
      MaterialPageRoute<void>(
        builder: (_) => const LoginScreen(
          initialMessage: AppStrings.sessionExpired,
        ),
      ),
      (_) => false,
    );
  }

  Future<void> logout() async {
    try {
      await ref.read(googleIdTokenProviderProvider).signOut();
    } catch (_) {}
    try {
      await ref.read(authRepositoryProvider).logout();
    } catch (_) {}
    state = const AuthState();
  }
}

final authProvider = NotifierProvider<AuthNotifier, AuthState>(AuthNotifier.new);

// ── Theme preference ──────────────────────────────────────────────────────────

class ThemeNotifier extends Notifier<ThemeMode> {
  @override
  ThemeMode build() => ThemeMode.system;

  void setTheme(ThemeMode mode) => state = mode;
}

final themeProvider = NotifierProvider<ThemeNotifier, ThemeMode>(
  ThemeNotifier.new,
);
