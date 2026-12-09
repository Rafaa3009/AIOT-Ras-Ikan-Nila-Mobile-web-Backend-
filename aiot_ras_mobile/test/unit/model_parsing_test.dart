import 'package:aiot_ras_mobile/features/alerts/data/alert_model.dart';
import 'package:aiot_ras_mobile/features/auth/data/user_model.dart';
import 'package:aiot_ras_mobile/features/pond/data/pond_model.dart';
import 'package:aiot_ras_mobile/features/readings/data/reading_model.dart';
import 'package:aiot_ras_mobile/features/readings/data/threshold_model.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('Unit Tests: Parsing Model dari JSON Nyata Backend', () {
    test('PondModel mem-parsing JSON nyata dari GET /api/ponds', () {
      final json = <String, dynamic>{
        'id': 1,
        'name': 'Kolam Simulasi',
        'location': 'Laboratorium IoT',
        'is_active': true,
        'overall_status': 'normal',
        'active_alerts_count': 0,
        'device_offline': false,
        'last_reading_at': '2026-11-15T14:22:40+00:00',
        'created_at': '2026-11-15T12:02:07+00:00',
        'updated_at': '2026-11-15T12:02:07+00:00',
      };

      final pond = PondModel.fromJson(json);

      expect(pond.id, 1);
      expect(pond.name, 'Kolam Simulasi');
      expect(pond.location, 'Laboratorium IoT');
      expect(pond.isActive, isTrue);
      expect(pond.overallStatus, 'normal');
      expect(pond.activeAlertsCount, 0);
      expect(pond.deviceOffline, isFalse);
      expect(pond.lastReadingAt, '2026-11-15T14:22:40+00:00');
      expect(pond.displayStatus, 'normal');
    });

    test(
      'PondModel mem-parsing kolam tanpa data reading (overall_status null)',
      () {
        final json = <String, dynamic>{
          'id': 2,
          'name': 'Kolam Demo RAS 1',
          'location': 'Fasilitas Riset Akuakultur Blok A',
          'is_active': true,
          'overall_status': null,
          'active_alerts_count': 0,
          'device_offline': true,
          'last_reading_at': null,
        };

        final pond = PondModel.fromJson(json);

        expect(pond.overallStatus, isNull);
        expect(pond.lastReadingAt, isNull);
        expect(pond.deviceOffline, isTrue);
        // DESIGN.md 5.1: belum pernah ada pembacaan = "Belum ada data",
        // bukan Offline, karena Offline berarti perangkat sempat mengirim data.
        expect(pond.displayStatus, 'no_data');
      },
    );

    test('UserModel mem-parsing JSON nyata dari POST /api/login', () {
      final json = <String, dynamic>{
        'id': 2,
        'name': 'Petugas RAS',
        'email': 'petugas@ras.local',
        'role': 'petugas',
        'is_active': true,
        'email_verified_at': '2026-11-11T04:54:51.000000Z',
        'created_at': '2026-11-11T04:54:51.000000Z',
        'updated_at': '2026-11-11T04:54:51.000000Z',
      };

      final user = UserModel.fromJson(json);

      expect(user.id, 2);
      expect(user.name, 'Petugas RAS');
      expect(user.email, 'petugas@ras.local');
      expect(user.role, 'petugas');
      expect(user.isActive, isTrue);
      expect(user.roleLabel, 'Petugas');
    });

    test('ThresholdModel mem-parsing JSON nyata dari GET /api/thresholds', () {
      final json = <String, dynamic>{
        'id': 1,
        'parameter': 'ph',
        'label': 'pH',
        'unit': 'pH',
        'decimals': 2,
        'normal_min': 6.5,
        'normal_max': 8.5,
        'danger_min': 6.0,
        'danger_max': 9.0,
        'created_at': '2026-11-15T12:03:19+00:00',
        'updated_at': '2026-11-15T12:03:19+00:00',
      };

      final t = ThresholdModel.fromJson(json);

      expect(t.id, 1);
      expect(t.parameter, 'ph');
      expect(t.label, 'pH');
      expect(t.unit, 'pH');
      expect(t.decimals, 2);
      expect(t.normalMin, 6.5);
      expect(t.normalMax, 8.5);
      expect(t.dangerMin, 6.0);
      expect(t.dangerMax, 9.0);
    });

    test('ThresholdModel membaca decimals aditif dan aman untuk API lama', () {
      final ammonia = ThresholdModel.fromJson(<String, dynamic>{
        'id': 3,
        'parameter': 'ammonia',
        'label': 'Amonia',
        'unit': 'mg/L',
        'decimals': 3,
        'normal_min': null,
        'normal_max': 0.05,
        'danger_min': null,
        'danger_max': 0.20,
      });
      expect(ammonia.decimals, 3);

      final legacy = ThresholdModel.fromJson(<String, dynamic>{
        'id': 1,
        'parameter': 'ph',
        'label': 'pH',
        'unit': 'pH',
        'normal_min': 6.5,
        'normal_max': 8.5,
        'danger_min': 6.0,
        'danger_max': 9.0,
      });
      expect(legacy.decimals, 2);
    });

    test(
      'LatestReadingResponse mem-parsing JSON nyata dari readings/latest',
      () {
        final json = <String, dynamic>{
          'pond_id': 1,
          'pond_name': 'Kolam Simulasi',
          'reading_id': 52,
          'recorded_at': '2026-11-15T14:22:40+00:00',
          'device_offline': false,
          'parameters': <String, dynamic>{
            'ph': <String, dynamic>{
              'value': 7.15,
              'label': 'pH',
              'unit': 'pH',
              'status': 'normal',
              'direction': null,
              'message': null,
            },
            'temperature': <String, dynamic>{
              'value': 28.5,
              'label': 'Suhu',
              'unit': '°C',
              'status': 'normal',
            },
          },
        };

        final resp = LatestReadingResponse.fromJson(json);

        expect(resp.pondId, 1);
        expect(resp.pondName, 'Kolam Simulasi');
        expect(resp.readingId, 52);
        expect(resp.recordedAt, '2026-11-15T14:22:40+00:00');
        expect(resp.deviceOffline, isFalse);
        expect(resp.parameters['ph']?.value, 7.15);
        expect(resp.parameters['ph']?.status, 'normal');
        expect(resp.parameters['temperature']?.value, 28.5);
      },
    );

    test('SeriesResponse mem-parsing JSON nyata dengan format baru', () {
      final json = <String, dynamic>{
        'pond_id': 1,
        'parameter': 'ph',
        'bucket': 'hour',
        'data': [
          <String, dynamic>{
            'bucket_start': '2026-11-13T15:00:00+00:00',
            'avg': 7.17,
            'min': 7.17,
            'max': 7.17,
            'count': 1,
          },
          <String, dynamic>{
            'bucket_start': '2026-11-13T16:00:00+00:00',
            'avg': 7.25,
            'min': 7.10,
            'max': 7.40,
            'count': 3,
          },
        ],
      };

      final series = SeriesResponse.fromJson(json);

      expect(series.pondId, 1);
      expect(series.parameter, 'ph');
      expect(series.bucket, 'hour');
      expect(series.data.length, 2);
      expect(series.data.first.bucketStart, '2026-11-13T15:00:00+00:00');
      expect(series.data.first.avg, 7.17);
      expect(series.data.first.count, 1);
    });

    test('AlertModel mem-parsing JSON nyata dari GET /api/alerts', () {
      final json = <String, dynamic>{
        'id': 5,
        'pond_id': 1,
        'parameter': 'ph',
        'level': 'warning',
        'direction': 'low',
        'value': 6.2,
        'message': 'pH terlalu rendah (6.20)',
        'triggered_at': '2026-11-15T10:00:00+00:00',
        'resolved_at': null,
        'read_at': null,
        'is_active': true,
      };

      final alert = AlertModel.fromJson(json);

      expect(alert.id, 5);
      expect(alert.pondId, 1);
      expect(alert.parameter, 'ph');
      expect(alert.level, 'warning');
      expect(alert.direction, 'low');
      expect(alert.value, 6.2);
      expect(alert.isUnread, isTrue);
      expect(alert.isActive, isTrue);
      expect(alert.type, 'sensor');
      expect(alert.isDetection, isFalse);
      expect(alert.detectionLabel, isNull);
      expect(alert.detectionCount, isNull);
    });

    test('AlertModel membaca field deteksi aditif dari GET /api/alerts', () {
      final json = <String, dynamic>{
        'id': 9,
        'pond_id': 2,
        'type': 'detection',
        'parameter': 'deteksi',
        'detection_label': 'ikan_mati',
        'detection_label_name': 'Ikan Mati',
        'detection_level': 'bahaya',
        'detection_count': 3,
        'detection_last_seen_at': '2026-12-09T01:30:00+00:00',
        'level': 'danger',
        'direction': 'high',
        'value': 0.9,
        'message': 'Terdeteksi Ikan Mati (3 ikan).',
        'triggered_at': '2026-12-09T01:30:00+00:00',
        'resolved_at': null,
        'read_at': null,
        'is_active': true,
      };

      final alert = AlertModel.fromJson(json);

      expect(alert.type, 'detection');
      expect(alert.isDetection, isTrue);
      expect(alert.detectionLabel, 'ikan_mati');
      expect(alert.detectionLabelName, 'Ikan Mati');
      expect(alert.detectionLevel, 'bahaya');
      expect(alert.detectionCount, 3);
      expect(alert.detectionLastSeenAt, '2026-12-09T01:30:00+00:00');
      expect(alert.isUnknownDetection, isFalse);
    });

    test('AlertModel tahan field deteksi null tanpa melempar exception', () {
      final json = <String, dynamic>{
        'id': 10,
        'pond_id': 2,
        'type': 'detection',
        'parameter': 'deteksi',
        'detection_label': 'tidak_dikenal',
        'detection_label_name': 'Tidak dikenal',
        'detection_level': 'info',
        'detection_count': null,
        'detection_last_seen_at': null,
        'level': 'warning',
        'direction': 'high',
        'value': null,
        'message': '',
        'triggered_at': '2026-12-09T02:00:00+00:00',
        'resolved_at': null,
        'read_at': null,
        'is_active': true,
      };

      final alert = AlertModel.fromJson(json);

      expect(alert.isDetection, isTrue);
      expect(alert.isUnknownDetection, isTrue);
      expect(alert.detectionCount, isNull);
      expect(alert.detectionLastSeenAt, isNull);
      expect(alert.value, 0);
    });
  });
}
