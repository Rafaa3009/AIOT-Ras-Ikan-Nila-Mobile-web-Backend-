/// Hierarki exception aplikasi dengan pesan Bahasa Indonesia.
library;

sealed class AppException implements Exception {
  const AppException(this.message, {this.code});
  final String message;
  final String? code;

  @override
  String toString() => message;
}

/// 401 — token tidak valid / kedaluwarsa (atau kredensial login salah).
class UnauthorizedException extends AppException {
  const UnauthorizedException([
    super.message = 'Sesi berakhir, silakan masuk lagi',
    String? code,
  ]) : super(code: code ?? 'unauthenticated');
}

/// 403 — tidak punya izin.
class ForbiddenException extends AppException {
  const ForbiddenException([
    super.message = 'Anda tidak punya akses',
    String? code,
  ]) : super(code: code ?? 'forbidden');
}

/// 404 — resource tidak ditemukan.
class NotFoundException extends AppException {
  const NotFoundException([
    super.message = 'Data tidak ditemukan',
    String? code,
  ]) : super(code: code ?? 'not_found');
}

/// 409 — operasi ditolak karena konflik dengan keadaan resource.
class ConflictException extends AppException {
  const ConflictException([
    super.message = 'Operasi tidak dapat dilakukan saat ini.',
  ]);
}

/// 422 — validasi gagal dari server.
class ValidationException extends AppException {
  const ValidationException(
    super.message, {
    this.errors,
    this.serverMessage,
    super.code = 'validation_error',
  });
  final Map<String, List<String>>? errors;
  final String? serverMessage;
}

/// 429 — terlalu banyak permintaan.
class TooManyRequestsException extends AppException {
  const TooManyRequestsException({
    this.retryAfter,
    String message = 'Terlalu banyak percobaan, coba lagi sebentar',
    String? code,
  }) : super(message, code: code ?? 'throttled');

  final Duration? retryAfter;
}

/// Galat jaringan / tidak ada koneksi.
class NetworkException extends AppException {
  const NetworkException([
    super.message = 'Tidak dapat terhubung ke server',
  ]);
}

/// Timeout.
class TimeoutException extends AppException {
  const TimeoutException([
    super.message = 'Tidak dapat terhubung ke server',
  ]);
}

/// Galat server 5xx.
class ServerException extends AppException {
  const ServerException([
    super.message = 'Server bermasalah, coba lagi',
    String? code,
  ]) : super(code: code ?? 'server_error');
}

/// Format respons server tidak sesuai kontrak yang diharapkan.
class InvalidResponseException extends AppException {
  const InvalidResponseException([
    super.message = 'Format data dari server tidak dikenali.',
    String? code,
  ]) : super(code: code ?? 'invalid_response');
}

/// Galat tak terduga lainnya.
class UnknownException extends AppException {
  const UnknownException([
    super.message = 'Terjadi kesalahan yang tidak diketahui.',
    String? code,
  ]) : super(code: code);
}
