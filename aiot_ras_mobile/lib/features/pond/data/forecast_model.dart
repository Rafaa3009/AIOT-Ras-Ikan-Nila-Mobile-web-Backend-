// ── Model: Prediksi AI (GET /api/v1/ponds/{pond}/forecast) ────────────────────
//
// Parsing dibuat defensif: seluruh field opsional dan status tak dikenal tidak
// boleh membuat aplikasi berhenti. Nilai yang tidak dapat dikonversi menjadi
// angka dianggap null, bukan melempar exception.
library;

/// Status tingkat atas dan status parameter yang khusus prediksi.
class ForecastStatuses {
  ForecastStatuses._();

  static const String ok = 'ok';
  static const String dataTidakCukup = 'data_tidak_cukup';
  static const String ambangBelumDiatur = 'ambang_belum_diatur';
  static const String normal = 'normal';
  static const String warning = 'warning';
  static const String danger = 'danger';
  static const String tidakDikenal = 'tidak_dikenal';

  static String normalize(Object? raw) {
    final value = raw is String ? raw.trim().toLowerCase() : '';
    return switch (value) {
      ok => ok,
      dataTidakCukup => dataTidakCukup,
      ambangBelumDiatur => ambangBelumDiatur,
      normal => normal,
      warning => warning,
      danger => danger,
      _ => tidakDikenal,
    };
  }
}

/// Arah tren nilai per parameter.
class ForecastTrends {
  ForecastTrends._();

  static const String up = 'up';
  static const String down = 'down';
  static const String stable = 'stable';
  static const String tidakDikenal = 'tidak_dikenal';

  static String normalize(Object? raw) {
    final value = raw is String ? raw.trim().toLowerCase() : '';
    return switch (value) {
      up || 'naik' => up,
      down || 'turun' => down,
      stable || 'stabil' => stable,
      _ => tidakDikenal,
    };
  }
}

/// Tingkat rekomendasi. API memakai `info|warning|danger`, tetapi nilai
/// Indonesia (`waspada`, `bahaya`) tetap diterima agar kontrak lama aman.
class ForecastLevels {
  ForecastLevels._();

  static const String info = 'info';
  static const String warning = 'warning';
  static const String danger = 'danger';
  static const String tidakDikenal = 'tidak_dikenal';

  static String normalize(Object? raw) {
    final value = raw is String ? raw.trim().toLowerCase() : '';
    return switch (value) {
      info => info,
      warning || 'waspada' => warning,
      danger || 'bahaya' => danger,
      _ => tidakDikenal,
    };
  }
}

Map<String, dynamic> forecastStringMap(Object? value) {
  final result = <String, dynamic>{};
  if (value is Map) {
    for (final entry in value.entries) {
      result[entry.key.toString()] = entry.value;
    }
  }
  return result;
}

double? forecastDouble(Object? value) {
  if (value is num) {
    final result = value.toDouble();
    return result.isFinite ? result : null;
  }
  if (value is String) {
    final result = double.tryParse(value.trim().replaceAll(',', '.'));
    return result != null && result.isFinite ? result : null;
  }
  return null;
}

int? forecastInt(Object? value) {
  if (value is num) {
    final result = value.toInt();
    return result.isFinite ? result : null;
  }
  if (value is String) return int.tryParse(value.trim());
  return null;
}

String? forecastString(Object? value) {
  if (value is String) {
    final trimmed = value.trim();
    return trimmed.isEmpty ? null : trimmed;
  }
  return null;
}

bool forecastBool(Object? value) {
  if (value is bool) return value;
  if (value is num) return value != 0;
  if (value is String) {
    final normalized = value.trim().toLowerCase();
    return normalized == 'true' || normalized == '1';
  }
  return false;
}

class ForecastModelInfo {
  const ForecastModelInfo({this.name, this.version, this.method});

  final String? name;
  final String? version;
  final String? method;

  factory ForecastModelInfo.fromJson(Object? raw) {
    final json = forecastStringMap(raw);
    return ForecastModelInfo(
      name: forecastString(json['name']),
      version: forecastString(json['version']),
      method: forecastString(json['method']),
    );
  }
}

class ForecastPrediction {
  const ForecastPrediction({
    this.at,
    this.value,
    this.lower,
    this.upper,
  });

  final String? at;
  final double? value;
  final double? lower;
  final double? upper;

  bool get hasValue => value != null;

  factory ForecastPrediction.fromJson(Object? raw) {
    final json = forecastStringMap(raw);
    return ForecastPrediction(
      at: forecastString(json['at']),
      value: forecastDouble(json['value']),
      lower: forecastDouble(json['lower']),
      upper: forecastDouble(json['upper']),
    );
  }
}

class ForecastThresholdEta {
  const ForecastThresholdEta({
    required this.bound,
    this.value,
    this.inHours,
    this.at,
    this.direction,
  });

  /// Salah satu dari `normal_min`, `normal_max`, `danger_min`, `danger_max`.
  final String bound;
  final double? value;
  final double? inHours;
  final String? at;
  final String? direction;

  factory ForecastThresholdEta.fromJson(String bound, Object? raw) {
    final json = forecastStringMap(raw);
    return ForecastThresholdEta(
      bound: bound,
      value: forecastDouble(json['value']),
      inHours: forecastDouble(json['in_hours']),
      at: forecastString(json['at']),
      direction: forecastString(json['direction']),
    );
  }

  static List<ForecastThresholdEta> listFrom(Object? raw) {
    final map = forecastStringMap(raw);
    final list = <ForecastThresholdEta>[];
    for (final entry in map.entries) {
      final item = ForecastThresholdEta.fromJson(entry.key, entry.value);
      // Hanya ambang yang benar-benar diperkirakan terlewati yang disimpan.
      if (item.inHours != null) list.add(item);
    }
    list.sort((a, b) => a.inHours!.compareTo(b.inHours!));
    return list;
  }
}

class ForecastAnomaly {
  const ForecastAnomaly({
    this.isAnomaly = false,
    this.score,
    this.kind,
  });

  final bool isAnomaly;
  final double? score;
  final String? kind;

  factory ForecastAnomaly.fromJson(Object? raw) {
    final json = forecastStringMap(raw);
    return ForecastAnomaly(
      isAnomaly: forecastBool(json['is_anomaly']),
      score: forecastDouble(json['score']),
      kind: forecastString(json['kind']),
    );
  }
}

class ForecastParameter {
  const ForecastParameter({
    required this.key,
    required this.label,
    required this.unit,
    required this.status,
    this.current,
    this.direction,
    this.points,
    this.reason,
    this.model,
    this.predictions = const [],
    this.uncertainty,
    this.trend,
    this.trendPerHour,
    this.thresholdEtas = const [],
    this.anomaly = const ForecastAnomaly(),
  });

  /// Kunci parameter dari backend (mis. `ph`, `water_level`).
  final String key;
  final String label;
  final String unit;
  final String status;
  final double? current;

  /// Arah pelanggaran ambang dari backend (`low`/`high`), bukan arah tren.
  final String? direction;
  final int? points;
  final String? reason;
  final String? model;
  final List<ForecastPrediction> predictions;
  final double? uncertainty;
  final String? trend;
  final double? trendPerHour;
  final List<ForecastThresholdEta> thresholdEtas;
  final ForecastAnomaly anomaly;

  bool get hasPredictions => predictions.any((point) => point.hasValue);

  ForecastPrediction? get lastPrediction {
    for (var i = predictions.length - 1; i >= 0; i--) {
      if (predictions[i].hasValue) return predictions[i];
    }
    return null;
  }

  ForecastThresholdEta? get earliestThresholdEta =>
      thresholdEtas.isEmpty ? null : thresholdEtas.first;

  factory ForecastParameter.fromJson(String key, Object? raw) {
    final json = forecastStringMap(raw);
    final rawPredictions = json['predictions'];
    final predictions = rawPredictions is List
        ? rawPredictions
              .whereType<Object>()
              .map(ForecastPrediction.fromJson)
              .toList()
        : <ForecastPrediction>[];

    return ForecastParameter(
      key: key,
      label: forecastString(json['label']) ?? '',
      unit: forecastString(json['unit']) ?? '',
      status: ForecastStatuses.normalize(json['status']),
      current: forecastDouble(json['current']),
      direction: forecastString(json['direction']),
      points: forecastInt(json['points']),
      reason: forecastString(json['reason']),
      model: forecastString(json['model']),
      predictions: predictions,
      uncertainty: forecastDouble(json['uncertainty']),
      trend: forecastString(json['trend']) == null
          ? null
          : ForecastTrends.normalize(json['trend']),
      trendPerHour: forecastDouble(json['trend_per_hour']),
      thresholdEtas: ForecastThresholdEta.listFrom(json['threshold_eta']),
      anomaly: ForecastAnomaly.fromJson(json['anomaly']),
    );
  }
}

class ForecastRecommendation {
  const ForecastRecommendation({
    this.code,
    required this.level,
    this.message,
    this.reason,
  });

  final String? code;
  final String level;
  final String? message;
  final String? reason;

  factory ForecastRecommendation.fromJson(Object? raw) {
    final json = forecastStringMap(raw);
    return ForecastRecommendation(
      code: forecastString(json['code']),
      level: ForecastLevels.normalize(json['level']),
      message: forecastString(json['message']),
      reason: forecastString(json['reason']),
    );
  }
}

class ForecastResponse {
  const ForecastResponse({
    this.pondId,
    this.generatedAt,
    required this.status,
    this.statusReason,
    this.model = const ForecastModelInfo(),
    this.horizonHours = 0,
    this.stepMinutes = 0,
    this.parameters = const {},
    this.recommendations = const [],
    this.disclaimer,
  });

  final int? pondId;
  final String? generatedAt;

  /// Sudah dinormalisasi. Nilai tak dikenal menjadi
  /// [ForecastStatuses.tidakDikenal] dan tetap ditampilkan dengan aman.
  final String status;
  final String? statusReason;
  final ForecastModelInfo model;
  final int horizonHours;
  final int stepMinutes;
  final Map<String, ForecastParameter> parameters;
  final List<ForecastRecommendation> recommendations;
  final String? disclaimer;

  /// Hanya `data_tidak_cukup` yang menyembunyikan angka parameter.
  bool get isEmpty => status == ForecastStatuses.dataTidakCukup;

  factory ForecastResponse.fromJson(Map<String, dynamic> json) {
    final rawParameters = json['parameters'];
    final parameters = <String, ForecastParameter>{};
    if (rawParameters is Map) {
      for (final entry in rawParameters.entries) {
        final key = entry.key.toString();
        parameters[key] = ForecastParameter.fromJson(key, entry.value);
      }
    }

    final rawRecommendations = json['recommendations'];
    final recommendations = rawRecommendations is List
        ? rawRecommendations
              .map(ForecastRecommendation.fromJson)
              .toList()
        : <ForecastRecommendation>[];

    return ForecastResponse(
      pondId: forecastInt(json['pond_id']),
      generatedAt: forecastString(json['generated_at']),
      status: ForecastStatuses.normalize(json['status']),
      statusReason: forecastString(json['status_reason']),
      model: ForecastModelInfo.fromJson(json['model']),
      horizonHours: forecastInt(json['horizon_hours']) ?? 0,
      stepMinutes: forecastInt(json['step_minutes']) ?? 0,
      parameters: parameters,
      recommendations: recommendations,
      disclaimer: forecastString(json['disclaimer']),
    );
  }
}
