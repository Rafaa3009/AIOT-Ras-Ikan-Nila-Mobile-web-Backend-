// ── Model: Deteksi kamera (GET /api/v1/ponds/{pond}/detections) ──────────────
//
// Parsing dibuat defensif: seluruh field opsional dan nilai yang tidak dapat
// dikonversi dianggap null/aman, bukan melempar exception. Angka keyakinan
// (confidence) sengaja tidak dipakai di UI; nilainya tidak disimpan.
library;

/// Tingkat deteksi yang sudah dinormalisasi ke istilah chip aplikasi.
///
/// Backend memakai `info|waspada|bahaya`; nilai Inggris tetap diterima agar
/// kontrak lama aman.
class DetectionLevels {
  DetectionLevels._();

  static const String info = 'info';
  static const String warning = 'warning';
  static const String danger = 'danger';

  static String normalize(Object? raw) {
    final value = raw is String ? raw.trim().toLowerCase() : '';
    return switch (value) {
      'bahaya' || danger => danger,
      'waspada' || warning => warning,
      _ => info,
    };
  }
}

Map<String, dynamic> _detectionMap(Object? value) {
  final result = <String, dynamic>{};
  if (value is Map) {
    for (final entry in value.entries) {
      result[entry.key.toString()] = entry.value;
    }
  }
  return result;
}

String? _detectionString(Object? value) {
  if (value is String) {
    final trimmed = value.trim();
    return trimmed.isEmpty ? null : trimmed;
  }
  return null;
}

int? _detectionInt(Object? value) {
  if (value is num) {
    final result = value.toInt();
    return result.isFinite ? result : null;
  }
  if (value is String) return int.tryParse(value.trim());
  return null;
}

bool _detectionBool(Object? value) {
  if (value is bool) return value;
  if (value is num) return value != 0;
  if (value is String) {
    final normalized = value.trim().toLowerCase();
    return normalized == 'true' || normalized == '1';
  }
  return false;
}

/// Satu kejadian deteksi kamera, dipakai untuk daftar maupun ringkasan
/// "terbaru per label" (yang memakai `event_id` dan `latest_detected_at`).
class DetectionEvent {
  const DetectionEvent({
    required this.id,
    this.pondId,
    required this.label,
    required this.labelName,
    required this.known,
    required this.level,
    this.mode,
    this.sourceMode,
    this.count,
    this.detectedAt,
    this.hasSnapshot = false,
    this.snapshotPath,
    this.snapshotUrl,
  });

  final int id;
  final int? pondId;

  /// Kunci katalog dari backend, mis. `ikan_mati` atau `tidak_dikenal`.
  final String label;

  /// Nama tampilan dari backend, mis. `Ikan Mati`.
  final String labelName;
  final bool known;

  /// Sudah dinormalisasi ke [DetectionLevels].
  final String level;

  /// Mode deteksi katalog (`kolam`/`sampel`), boleh null.
  final String? mode;
  final String? sourceMode;
  final int? count;
  final String? detectedAt;

  final bool hasSnapshot;

  /// Path relatif untuk [ApiClient]; null bila tidak ada snapshot.
  final String? snapshotPath;

  /// URL absolut dari backend. Snapshot tetap memerlukan token.
  final String? snapshotUrl;

  /// Label di luar katalog tampil sebagai "Tidak dikenal" tanpa tingkat.
  bool get isUnknown => label == 'tidak_dikenal' || !known;

  bool get hasCount => count != null;

  factory DetectionEvent.fromJson(Object? raw, {int? pondId}) {
    final json = _detectionMap(raw);
    final id = _detectionInt(json['event_id'] ?? json['id']) ?? 0;
    final resolvedPondId = _detectionInt(json['pond_id']) ?? pondId;
    final label = _detectionString(json['label']) ?? 'tidak_dikenal';
    final known = _detectionBool(json['known']) && label != 'tidak_dikenal';
    final hasSnapshot = _detectionBool(json['snapshot_available']);
    final snapshotPath = hasSnapshot && resolvedPondId != null && id > 0
        ? 'ponds/$resolvedPondId/detections/$id/snapshot'
        : null;

    return DetectionEvent(
      id: id,
      pondId: resolvedPondId,
      label: label,
      labelName: _detectionString(json['label_name']) ?? 'Tidak dikenal',
      known: known,
      level: DetectionLevels.normalize(json['level']),
      mode: _detectionString(json['mode']),
      sourceMode: _detectionString(json['source_mode']),
      count: _detectionInt(json['count']),
      detectedAt: _detectionString(
        json['latest_detected_at'] ?? json['detected_at'],
      ),
      hasSnapshot: hasSnapshot && snapshotPath != null,
      snapshotPath: snapshotPath,
      snapshotUrl: _detectionString(json['snapshot_url']),
    );
  }
}

/// Gabungan daftar deteksi terakhir dan ringkasan terbaru per label.
class DetectionOverview {
  const DetectionOverview({
    required this.latest,
    required this.recent,
    this.disclaimer,
    this.hasDetections = false,
  });

  /// Banyak entri daftar yang ditampilkan di kartu.
  static const int recentLimit = 5;

  /// Ringkasan terbaru per label, urut dari yang paling baru.
  final List<DetectionEvent> latest;

  /// Kejadian terbaru (maksimal [recentLimit] yang ditampilkan).
  final List<DetectionEvent> recent;
  final String? disclaimer;
  final bool hasDetections;

  bool get isEmpty => !hasDetections || (latest.isEmpty && recent.isEmpty);

  /// Deteksi paling baru untuk ringkasan; null bila tidak ada.
  DetectionEvent? get newest => latest.isNotEmpty ? latest.first : null;

  /// Lima deteksi terakhir untuk daftar kartu.
  List<DetectionEvent> get visibleRecent =>
      recent.length > recentLimit ? recent.sublist(0, recentLimit) : recent;

  /// Parsing longgar dari dua respons mentah. Pemanggil (repository) tetap
  /// memvalidasi bentuk respons sebelum memakai hasilnya.
  factory DetectionOverview.fromParts({
    required int pondId,
    required Object? recentBody,
    required Object? latestBody,
  }) {
    final recentJson = _detectionMap(recentBody);
    final latestJson = _detectionMap(latestBody);

    final rawRecent = recentJson['data'];
    final recent = rawRecent is List
        ? rawRecent
              .map((item) => DetectionEvent.fromJson(item, pondId: pondId))
              .toList()
        : <DetectionEvent>[];

    final rawLabels = latestJson['labels'];
    final latest = rawLabels is List
        ? rawLabels
              .map((item) => DetectionEvent.fromJson(item, pondId: pondId))
              .toList()
        : <DetectionEvent>[];

    return DetectionOverview(
      latest: latest,
      recent: recent,
      disclaimer: _detectionString(latestJson['disclaimer']),
      hasDetections:
          _detectionBool(latestJson['has_detections']) || latest.isNotEmpty,
    );
  }
}
