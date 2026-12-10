import 'dart:convert';
import 'dart:typed_data';

import '../../features/alerts/data/alert_model.dart';
import '../../features/alerts/data/alert_repository.dart';
import '../../features/auth/data/auth_repository.dart';
import '../../features/auth/data/user_model.dart';
import '../../features/pond/data/detection_model.dart';
import '../../features/pond/data/detection_repository.dart';
import '../../features/pond/data/forecast_model.dart';
import '../../features/pond/data/forecast_repository.dart';
import '../../features/pond/data/pond_model.dart';
import '../../features/pond/data/pond_repository.dart';
import '../../features/readings/data/reading_model.dart';
import '../../features/readings/data/reading_repository.dart';
import '../../features/readings/data/threshold_model.dart';

class MockAuthRepository implements AuthRepository {
  UserModel _currentUser = const UserModel(
    id: 2,
    name: 'Petugas RAS (Demo)',
    email: 'petugas@ras.local',
    role: 'petugas',
    isActive: true,
  );

  @override
  Future<({String token, UserModel user})> login(String email, String password) async {
    await Future<void>.delayed(const Duration(milliseconds: 300));
    if (email == 'petugas@ras.local' && password == 'password') {
      return (token: 'mock-token-petugas', user: _currentUser);
    }
    if (email == 'admin@ras.local' && password == 'password') {
      _currentUser = const UserModel(
        id: 1,
        name: 'Admin RAS (Demo)',
        email: 'admin@ras.local',
        role: 'admin',
        isActive: true,
      );
      return (token: 'mock-token-admin', user: _currentUser);
    }
    throw Exception('Email atau password salah.');
  }

  @override
  Future<({String token, UserModel user})> loginWithGoogle(String idToken) async {
    throw Exception('Masuk dengan Google tidak tersedia dalam mode simulasi.');
  }

  @override
  Future<void> logout() async {
    await Future<void>.delayed(const Duration(milliseconds: 100));
  }

  @override
  Future<UserModel?> me() async {
    return _currentUser;
  }
}

class MockPondRepository implements PondRepository {
  @override
  Future<List<PondModel>> listPonds() async {
    await Future<void>.delayed(const Duration(milliseconds: 200));
    return [
      const PondModel(
        id: 1,
        name: 'Kolam Simulasi',
        location: 'Laboratorium IoT',
        isActive: true,
        overallStatus: 'normal',
        activeAlertsCount: 0,
        deviceOffline: false,
        lastReadingAt: '2026-11-15T14:22:40+00:00',
        latestReading: PondLatestReading(
          recordedAt: '2026-11-15T14:22:40+00:00',
          parameters: {
            'ph': PondParameterLatest(value: 7.15, unit: 'pH', status: 'normal'),
            'temperature': PondParameterLatest(
              value: 28.4,
              unit: '°C',
              status: 'normal',
            ),
            'ammonia': PondParameterLatest(
              value: 0.025,
              unit: 'mg/L',
              status: 'normal',
            ),
            'turbidity': PondParameterLatest(
              value: 22.5,
              unit: 'NTU',
              status: 'normal',
            ),
            'dissolved_oxygen': PondParameterLatest(
              value: 6.2,
              unit: 'mg/L',
              status: 'normal',
            ),
            'water_level': PondParameterLatest(
              value: 82.0,
              unit: '%',
              status: 'normal',
            ),
          },
        ),
      ),
      const PondModel(
        id: 2,
        name: 'Kolam Demo RAS 1',
        location: 'Fasilitas Riset Akuakultur Blok A',
        isActive: true,
        overallStatus: 'warning',
        activeAlertsCount: 1,
        deviceOffline: true,
        lastReadingAt: '2026-11-15T10:05:00+00:00',
        latestReading: PondLatestReading(
          recordedAt: '2026-11-15T10:05:00+00:00',
          parameters: {
            'ph': PondParameterLatest(value: 6.2, unit: 'pH', status: 'warning'),
            'temperature': PondParameterLatest(
              value: 29.1,
              unit: '°C',
              status: 'normal',
            ),
            'ammonia': PondParameterLatest(
              value: 0.030,
              unit: 'mg/L',
              status: 'normal',
            ),
            'turbidity': PondParameterLatest(
              value: 31.0,
              unit: 'NTU',
              status: 'normal',
            ),
            'dissolved_oxygen': PondParameterLatest(
              value: 5.4,
              unit: 'mg/L',
              status: 'normal',
            ),
            'water_level': PondParameterLatest(
              value: 78.0,
              unit: '%',
              status: 'normal',
            ),
          },
        ),
      ),
    ];
  }
}

class MockReadingRepository implements ReadingRepository {
  @override
  Future<LatestReadingResponse> getLatest(int pondId) async {
    await Future<void>.delayed(const Duration(milliseconds: 200));
    return LatestReadingResponse(
      pondId: pondId,
      pondName: pondId == 1 ? 'Kolam Simulasi' : 'Kolam Demo RAS 1',
      readingId: 52,
      recordedAt: '2026-11-15T14:22:40+00:00',
      deviceOffline: pondId != 1,
      parameters: {
        'ph': const ParameterReading(value: 7.15, label: 'pH', unit: 'pH', status: 'normal'),
        'temperature': const ParameterReading(value: 28.4, label: 'Suhu', unit: '°C', status: 'normal'),
        'ammonia': const ParameterReading(value: 0.025, label: 'Amonia', unit: 'mg/L', status: 'normal'),
        'turbidity': const ParameterReading(value: 22.5, label: 'Kekeruhan', unit: 'NTU', status: 'normal'),
        'water_level': const ParameterReading(value: 82.0, label: 'Level Air', unit: '%', status: 'normal'),
        'dissolved_oxygen': const ParameterReading(value: 6.2, label: 'Oksigen Terlarut (DO)', unit: 'mg/L', status: 'normal'),
      },
    );
  }

  @override
  Future<({List<SensorReadingModel> data, int lastPage, int currentPage})> getReadings(
    int pondId, {
    String? from,
    String? to,
    String? parameter,
    int perPage = 15,
    int page = 1,
  }) async {
    await Future<void>.delayed(const Duration(milliseconds: 200));
    final list = List.generate(
      15,
      (i) => SensorReadingModel(
        id: 100 - i,
        pondId: pondId,
        recordedAt: DateTime.now().subtract(Duration(hours: i)).toIso8601String(),
        ph: 7.0 + (i % 5) * 0.1,
        temperature: 28.0 + (i % 4) * 0.2,
        ammonia: 0.02 + (i % 3) * 0.005,
        turbidity: 20.0 + (i % 6) * 1.5,
        waterLevel: 80.0 + (i % 5) * 2.0,
        dissolvedOxygen: 6.0 + (i % 4) * 0.3,
      ),
    );
    return (data: list, lastPage: 3, currentPage: page);
  }

  @override
  Future<SeriesResponse> getSeries(
    int pondId, {
    required String parameter,
    String? from,
    String? to,
    required String bucket,
  }) async {
    await Future<void>.delayed(const Duration(milliseconds: 200));
    final count = bucket == 'hour' ? 24 : 7;
    final points = List.generate(count, (i) {
      final dt = bucket == 'hour'
          ? DateTime.now().subtract(Duration(hours: count - 1 - i))
          : DateTime.now().subtract(Duration(days: count - 1 - i));
      return SeriesPoint(
        bucketStart: dt.toIso8601String(),
        avg: 7.1 + (i % 5) * 0.05,
        min: 6.8 + (i % 3) * 0.1,
        max: 7.5 + (i % 4) * 0.08,
        count: 1,
      );
    });
    return SeriesResponse(
      pondId: pondId,
      parameter: parameter,
      bucket: bucket,
      data: points,
    );
  }

  @override
  Future<List<ThresholdModel>> getThresholds() async {
    await Future<void>.delayed(const Duration(milliseconds: 150));
    return const [
      ThresholdModel(id: 1, parameter: 'ph', label: 'pH', unit: 'pH', normalMin: 6.5, normalMax: 8.5, dangerMin: 6.0, dangerMax: 9.0),
      ThresholdModel(id: 2, parameter: 'temperature', label: 'Suhu', unit: '°C', normalMin: 25.0, normalMax: 32.0, dangerMin: 22.0, dangerMax: 35.0),
      ThresholdModel(id: 3, parameter: 'ammonia', label: 'Amonia', unit: 'mg/L', normalMin: null, normalMax: 0.05, dangerMin: null, dangerMax: 0.20),
      ThresholdModel(id: 4, parameter: 'turbidity', label: 'Kekeruhan', unit: 'NTU', normalMin: null, normalMax: 50.0, dangerMin: null, dangerMax: 100.0),
      ThresholdModel(id: 5, parameter: 'water_level', label: 'Level Air', unit: '%', normalMin: 70.0, normalMax: null, dangerMin: 50.0, dangerMax: null),
      ThresholdModel(id: 6, parameter: 'dissolved_oxygen', label: 'Oksigen Terlarut (DO)', unit: 'mg/L', normalMin: 5.0, normalMax: null, dangerMin: 3.0, dangerMax: null),
    ];
  }
}

class MockForecastRepository implements ForecastRepository {
  @override
  Future<ForecastResponse> getForecast(int pondId) async {
    await Future<void>.delayed(const Duration(milliseconds: 250));
    final now = DateTime.now().toUtc();

    Map<String, dynamic> prediction(double start, double step, double band) {
      final points = <Map<String, dynamic>>[];
      for (var i = 1; i <= 12; i++) {
        final value = start + step * i;
        points.add({
          'at': now.add(Duration(minutes: 30 * i)).toIso8601String(),
          'value': double.parse(value.toStringAsFixed(2)),
          'lower': double.parse((value - band).toStringAsFixed(2)),
          'upper': double.parse((value + band).toStringAsFixed(2)),
        });
      }
      return {
        'predictions': points,
        'uncertainty': band,
        'threshold_eta': <String, dynamic>{},
        'anomaly': {'is_anomaly': false, 'score': 0.3, 'kind': null},
      };
    }

    final ph = prediction(7.15, 0.01, 0.08);
    final temperature = prediction(28.4, 0.12, 0.2)
      ..['status'] = 'warning'
      ..['trend'] = 'up'
      ..['trend_per_hour'] = 0.24
      ..['threshold_eta'] = {
        'normal_max': {
          'value': 32.0,
          'in_hours': 3.5,
          'at': now.add(const Duration(hours: 3, minutes: 30)).toIso8601String(),
          'direction': 'high',
        },
      };
    final ammonia = prediction(0.025, 0.0, 0.002);
    final turbidity = prediction(22.5, 0.2, 1.2);
    final dissolvedOxygen = prediction(6.2, -0.05, 0.15);
    final waterLevel = prediction(82.0, 0.1, 0.8);

    return ForecastResponse.fromJson({
      'pond_id': pondId,
      'generated_at': now.toIso8601String(),
      'status': 'ok',
      'status_reason': null,
      'model': {
        'name': 'Holt Linear',
        'version': '2.0',
        'method': 'holt_damped_per_parameter',
      },
      'horizon_hours': 6,
      'step_minutes': 30,
      'parameters': {
        'ph': {
          'label': 'pH',
          'unit': 'pH',
          'current': 7.15,
          'status': 'normal',
          'trend': 'stable',
          ...ph,
        },
        'temperature': {
          'label': 'Suhu',
          'unit': '°C',
          'current': 28.4,
          'trend': 'up',
          ...temperature,
        },
        'ammonia': {
          'label': 'Amonia',
          'unit': 'mg/L',
          'current': 0.025,
          'status': 'normal',
          'trend': 'stable',
          ...ammonia,
        },
        'turbidity': {
          'label': 'Kekeruhan',
          'unit': 'NTU',
          'current': 22.5,
          'status': 'normal',
          'trend': 'up',
          ...turbidity,
        },
        'dissolved_oxygen': {
          'label': 'Oksigen Terlarut (DO)',
          'unit': 'mg/L',
          'current': 6.2,
          'status': 'normal',
          'trend': 'down',
          ...dissolvedOxygen,
        },
        'water_level': {
          'label': 'Level Air',
          'unit': '%',
          'current': 82.0,
          'status': 'normal',
          'trend': 'up',
          ...waterLevel,
        },
      },
      'recommendations': [
        {
          'code': 'forecast.warning.temperature.high',
          'level': 'warning',
          'message': 'Periksa naungan dan sirkulasi agar suhu kolam turun.',
          'reason': 'Suhu diperkirakan naik di atas 32 °C dalam ±3,5 jam.',
        },
      ],
      'disclaimer':
          'Ini adalah perkiraan, bukan kepastian. Konfirmasi kondisi kolam secara langsung sebelum mengambil tindakan.',
    });
  }
}

class MockDetectionRepository implements DetectionRepository {
  /// PNG kecil valid agar `Image.memory` tetap dapat menggambar pratinjau.
  static final Uint8List _snapshotBytes = base64Decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAYAAADED76LAAAACXBIWXMAAA7EAAAOxAGVKw4b'
    'AAAAI0lEQVQYlWNgIAAYGRgYGAJ6TvzHJrmhxIKRiZAJg0EBQQAAaIwEDBdZmv4AAAAASUVORK5CYII=',
  );

  @override
  Future<DetectionOverview> getOverview(int pondId, {int limit = 5}) async {
    await Future<void>.delayed(const Duration(milliseconds: 250));
    final now = DateTime.now().toUtc();

    DetectionEvent event(
      int id,
      String label,
      String labelName,
      String level,
      int count, {
      int hoursAgo = 0,
      bool hasSnapshot = false,
      bool known = true,
    }) {
      final detectedAt = now.subtract(Duration(hours: hoursAgo)).toIso8601String();
      return DetectionEvent(
        id: id,
        pondId: pondId,
        label: label,
        labelName: labelName,
        known: known,
        level: level,
        mode: 'kolam',
        sourceMode: 'kolam',
        count: count,
        detectedAt: detectedAt,
        hasSnapshot: hasSnapshot,
        snapshotPath: hasSnapshot ? 'ponds/$pondId/detections/$id/snapshot' : null,
      );
    }

    final latest = [
      event(101, 'ikan_mati', 'Ikan Mati', DetectionLevels.danger, 2, hasSnapshot: true),
      event(102, 'ikan_megap', 'Ikan Megap', DetectionLevels.warning, 3, hoursAgo: 2),
      event(103, 'tidak_dikenal', 'Tidak dikenal', DetectionLevels.info, 1, hoursAgo: 5, known: false),
    ];

    final recent = [
      latest[0],
      latest[1],
      latest[2],
      event(104, 'sirip_rusak', 'Sirip Rusak', DetectionLevels.info, 1, hoursAgo: 8),
      event(105, 'ikan_mati', 'Ikan Mati', DetectionLevels.danger, 1, hoursAgo: 20),
      event(106, 'ikan_megap', 'Ikan Megap', DetectionLevels.warning, 2, hoursAgo: 26),
    ];

    return DetectionOverview(
      latest: latest,
      recent: recent.length > limit ? recent.sublist(0, limit) : recent,
      disclaimer: 'Dugaan awal, bukan diagnosis.',
      hasDetections: true,
    );
  }

  @override
  Future<Uint8List> getSnapshot(int pondId, int eventId) async {
    await Future<void>.delayed(const Duration(milliseconds: 150));
    return _snapshotBytes;
  }
}

class MockAlertRepository implements AlertRepository {
  final List<AlertModel> _alerts = [
    AlertModel(
      id: 1,
      pondId: 1,
      parameter: 'ph',
      level: 'warning',
      direction: 'low',
      value: 6.2,
      message: 'pH terlalu rendah (6.20)',
      triggeredAt: DateTime.now().subtract(const Duration(hours: 2)).toIso8601String(),
      isActive: true,
    ),
    AlertModel(
      id: 2,
      pondId: 1,
      parameter: 'temperature',
      level: 'danger',
      direction: 'high',
      value: 36.5,
      message: 'Suhu terlalu tinggi (36.50)',
      triggeredAt: DateTime.now().subtract(const Duration(hours: 5)).toIso8601String(),
      resolvedAt: DateTime.now().subtract(const Duration(hours: 1)).toIso8601String(),
      readAt: DateTime.now().subtract(const Duration(hours: 3)).toIso8601String(),
      isActive: false,
    ),
  ];

  @override
  Future<({List<AlertModel> data, int lastPage, int currentPage, int total})> listAlerts({
    int? pondId,
    bool? activeOnly,
    int perPage = 15,
    int page = 1,
  }) async {
    await Future<void>.delayed(const Duration(milliseconds: 150));
    var filtered = _alerts;
    if (pondId != null) filtered = filtered.where((a) => a.pondId == pondId).toList();
    if (activeOnly == true) filtered = filtered.where((a) => a.isActive).toList();
    return (data: filtered, lastPage: 1, currentPage: 1, total: filtered.length);
  }

  @override
  Future<AlertModel> markAsRead(int alertId) async {
    final idx = _alerts.indexWhere((a) => a.id == alertId);
    if (idx != -1) {
      final a = _alerts[idx];
      final updated = AlertModel(
        id: a.id,
        pondId: a.pondId,
        parameter: a.parameter,
        level: a.level,
        direction: a.direction,
        value: a.value,
        message: a.message,
        triggeredAt: a.triggeredAt,
        resolvedAt: a.resolvedAt,
        readAt: DateTime.now().toIso8601String(),
        isActive: a.isActive,
      );
      _alerts[idx] = updated;
      return updated;
    }
    throw Exception('Peringatan tidak ditemukan.');
  }
}
