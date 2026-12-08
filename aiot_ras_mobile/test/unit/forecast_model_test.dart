import 'package:aiot_ras_mobile/features/pond/data/forecast_model.dart';
import 'package:flutter_test/flutter_test.dart';

Map<String, dynamic> _fullResponse() => <String, dynamic>{
  'pond_id': 1,
  'generated_at': '2026-12-08T12:00:00+00:00',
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
      'current': 7.4,
      'status': 'normal',
      'direction': null,
      'points': 48,
      'reason': null,
      'model': 'baseline',
      'predictions': [
        {
          'at': '2026-12-08T12:30:00+00:00',
          'value': 7.38,
          'lower': 7.3,
          'upper': 7.46,
        },
        {
          'at': '2026-12-08T18:00:00+00:00',
          'value': 7.35,
          'lower': 7.2,
          'upper': 7.5,
        },
      ],
      'uncertainty': 0.08,
      'trend': 'stable',
      'trend_per_hour': 0.0,
      'threshold_eta': {
        'normal_min': null,
        'normal_max': null,
        'danger_min': null,
        'danger_max': null,
      },
      'anomaly': {'is_anomaly': false, 'score': 0.2, 'kind': null},
    },
    'temperature': {
      'label': 'Suhu',
      'unit': '°C',
      'current': 28.4,
      'status': 'warning',
      'direction': 'high',
      'points': 48,
      'reason': null,
      'model': 'damped',
      'predictions': [
        {
          'at': '2026-12-08T12:30:00+00:00',
          'value': 28.7,
          'lower': 28.4,
          'upper': 29.0,
        },
      ],
      'uncertainty': 0.2,
      'trend': 'up',
      'trend_per_hour': 0.24,
      'threshold_eta': {
        'normal_min': null,
        'normal_max': {
          'value': 32.0,
          'in_hours': 3.5,
          'at': '2026-12-08T15:30:00+00:00',
          'direction': 'high',
        },
        'danger_min': null,
        'danger_max': {
          'value': 35.0,
          'in_hours': 12.0,
          'at': '2026-12-09T00:00:00+00:00',
          'direction': 'high',
        },
      },
      'anomaly': {'is_anomaly': true, 'score': 0.91, 'kind': 'spike'},
    },
  },
  'recommendations': [
    {
      'level': 'warning',
      'message': 'Periksa naungan dan sirkulasi.',
      'reason': 'Suhu diperkirakan naik.',
      'code': 'forecast.warning.temperature.high',
      'priority': 1,
    },
    {
      'level': 'info',
      'message': 'Pantau pH.',
      'reason': 'pH stabil.',
      'code': 'forecast.info.ph',
      'priority': 2,
    },
  ],
  'disclaimer': 'Ini adalah perkiraan, bukan kepastian.',
};

void main() {
  group('ForecastResponse parsing', () {
    test('membaca respons lengkap sesuai kontrak v2.0', () {
      final forecast = ForecastResponse.fromJson(_fullResponse());

      expect(forecast.pondId, 1);
      expect(forecast.generatedAt, '2026-12-08T12:00:00+00:00');
      expect(forecast.status, ForecastStatuses.ok);
      expect(forecast.model.name, 'Holt Linear');
      expect(forecast.model.version, '2.0');
      expect(forecast.horizonHours, 6);
      expect(forecast.stepMinutes, 30);
      expect(forecast.parameters, hasLength(2));
      expect(forecast.recommendations, hasLength(2));
      expect(forecast.disclaimer, 'Ini adalah perkiraan, bukan kepastian.');
      expect(forecast.isEmpty, isFalse);

      final ph = forecast.parameters['ph']!;
      expect(ph.label, 'pH');
      expect(ph.current, 7.4);
      expect(ph.predictions, hasLength(2));
      expect(ph.lastPrediction?.value, 7.35);
      expect(ph.trend, ForecastTrends.stable);
      expect(ph.thresholdEtas, isEmpty);
      expect(ph.anomaly.isAnomaly, isFalse);

      final temperature = forecast.parameters['temperature']!;
      expect(temperature.status, ForecastStatuses.warning);
      expect(temperature.direction, 'high');
      expect(temperature.trend, ForecastTrends.up);
      expect(temperature.anomaly.isAnomaly, isTrue);
      expect(temperature.anomaly.kind, 'spike');
      // ETA diurutkan dari yang paling cepat.
      expect(temperature.thresholdEtas, hasLength(2));
      expect(temperature.earliestThresholdEta?.bound, 'normal_max');
      expect(temperature.earliestThresholdEta?.inHours, 3.5);
    });

    test('status data_tidak_cukup memakai daftar prediksi kosong', () {
      final forecast = ForecastResponse.fromJson({
        'pond_id': 7,
        'status': 'data_tidak_cukup',
        'status_reason': 'Butuh minimal 12 pembacaan.',
        'parameters': {
          'ph': {
            'label': 'pH',
            'unit': 'pH',
            'status': 'data_tidak_cukup',
            'current': null,
            'predictions': <Object>[],
            'trend': null,
            'threshold_eta': null,
            'anomaly': null,
          },
        },
        'recommendations': <Object>[],
      });

      expect(forecast.status, ForecastStatuses.dataTidakCukup);
      expect(forecast.isEmpty, isTrue);
      expect(forecast.statusReason, 'Butuh minimal 12 pembacaan.');
      expect(forecast.parameters['ph']!.predictions, isEmpty);
      expect(forecast.parameters['ph']!.trend, isNull);
      expect(forecast.parameters['ph']!.thresholdEtas, isEmpty);
    });

    test('ambang_belum_diatur tetap menyimpan prediksi tanpa ETA', () {
      final forecast = ForecastResponse.fromJson({
        'status': 'ambang_belum_diatur',
        'parameters': {
          'ammonia': {
            'label': 'Amonia',
            'unit': 'mg/L',
            'status': 'ambang_belum_diatur',
            'current': 0.02,
            'predictions': [
              {'at': '2026-12-08T13:00:00+00:00', 'value': 0.03},
            ],
            'threshold_eta': null,
            'anomaly': {'is_anomaly': false},
          },
        },
      });

      final ammonia = forecast.parameters['ammonia']!;
      expect(forecast.status, ForecastStatuses.ambangBelumDiatur);
      expect(forecast.isEmpty, isFalse);
      expect(ammonia.status, ForecastStatuses.ambangBelumDiatur);
      expect(ammonia.predictions, hasLength(1));
      expect(ammonia.thresholdEtas, isEmpty);
    });

    test('field hilang atau tipe salah tidak melempar exception', () {
      final forecast = ForecastResponse.fromJson({
        'status': 'status_baru_yang_belum_dikenal',
        'horizon_hours': 'tujuh',
        'parameters': 'bukan-map',
        'recommendations': 'bukan-list',
      });

      expect(forecast.status, ForecastStatuses.tidakDikenal);
      expect(forecast.horizonHours, 0);
      expect(forecast.stepMinutes, 0);
      expect(forecast.parameters, isEmpty);
      expect(forecast.recommendations, isEmpty);
      expect(forecast.model.name, isNull);
      expect(forecast.disclaimer, isNull);
    });

    test('angka berbentuk teks dan koma desimal tetap terbaca', () {
      final forecast = ForecastResponse.fromJson({
        'status': 'ok',
        'horizon_hours': '6',
        'parameters': {
          'turbidity': {
            'label': 'Kekeruhan',
            'unit': 'NTU',
            'status': 'normal',
            'current': '22,5',
            'predictions': [
              {'at': '2026-12-08T13:00:00+00:00', 'value': '24,25'},
            ],
            'anomaly': {'is_anomaly': 'false'},
          },
        },
      });

      final turbidity = forecast.parameters['turbidity']!;
      expect(forecast.horizonHours, 6);
      expect(turbidity.current, 22.5);
      expect(turbidity.predictions.single.value, 24.25);
      expect(turbidity.anomaly.isAnomaly, isFalse);
    });

    test('nilai status dan rekomendasi tak dikenal dinormalkan aman', () {
      final forecast = ForecastResponse.fromJson({
        'status': 'ok',
        'parameters': {
          'ph': {
            'label': 'pH',
            'unit': 'pH',
            'status': 'entah',
            'trend': 'melonjak',
            'predictions': <Object>[],
            'anomaly': {'is_anomaly': false},
          },
        },
        'recommendations': [
          {'level': 'waspada', 'message': 'Pantau.', 'reason': 'Tren naik.'},
          {'level': 'bahaya', 'message': 'Tindak.', 'reason': 'Batas lewat.'},
          {'level': 'entah', 'message': 'Tanpa level.'},
        ],
      });

      expect(forecast.parameters['ph']!.status, ForecastStatuses.tidakDikenal);
      expect(forecast.parameters['ph']!.trend, ForecastTrends.tidakDikenal);
      expect(forecast.recommendations[0].level, ForecastLevels.warning);
      expect(forecast.recommendations[1].level, ForecastLevels.danger);
      expect(forecast.recommendations[2].level, ForecastLevels.tidakDikenal);
    });
  });
}
