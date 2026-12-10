import 'package:aiot_ras_mobile/features/pond/data/detection_model.dart';
import 'package:flutter_test/flutter_test.dart';

Map<String, dynamic> _latestJson() => {
  'pond_id': 3,
  'generated_at': '2026-12-09T01:35:00+00:00',
  'has_detections': true,
  'labels': [
    {
      'event_id': 11,
      'label': 'ikan_mati',
      'label_name': 'Ikan Mati',
      'known': true,
      'mode': 'kolam',
      'level': 'bahaya',
      'latest_detected_at': '2026-12-09T01:30:00+00:00',
      'confidence': 0.92,
      'count': 3,
      'total_count': 7,
      'source_mode': 'kolam',
      'snapshot_available': true,
      'snapshot_url':
          'http://127.0.0.1:8000/api/v1/ponds/3/detections/11/snapshot',
    },
    {
      'event_id': 12,
      'label': 'tidak_dikenal',
      'label_name': 'Tidak dikenal',
      'known': false,
      'mode': null,
      'level': 'info',
      'latest_detected_at': '2026-12-09T01:20:00+00:00',
      'confidence': 0.55,
      'count': 1,
      'total_count': 1,
      'source_mode': 'sampel',
      'snapshot_available': false,
      'snapshot_url': null,
    },
  ],
  'recommendations': <Object>[],
  'disclaimer': 'Dugaan awal, bukan diagnosis.',
};

Map<String, dynamic> _listJson() => {
  'data': [
    {
      'id': 11,
      'pond_id': 3,
      'detected_at': '2026-12-09T01:30:00+00:00',
      'source_mode': 'kolam',
      'label': 'ikan_mati',
      'label_name': 'Ikan Mati',
      'known': true,
      'mode': 'kolam',
      'level': 'bahaya',
      'confidence': 0.92,
      'count': 3,
      'snapshot_available': true,
      'snapshot_url':
          'http://127.0.0.1:8000/api/v1/ponds/3/detections/11/snapshot',
    },
  ],
  'meta': {'current_page': 1, 'last_page': 1, 'total': 1},
};

void main() {
  group('DetectionEvent parsing', () {
    test('mem-parsing entri daftar deteksi nyata', () {
      final event = DetectionEvent.fromJson(
        (_listJson()['data'] as List).first,
        pondId: 3,
      );

      expect(event.id, 11);
      expect(event.pondId, 3);
      expect(event.label, 'ikan_mati');
      expect(event.labelName, 'Ikan Mati');
      expect(event.level, DetectionLevels.danger);
      expect(event.count, 3);
      expect(event.detectedAt, '2026-12-09T01:30:00+00:00');
      expect(event.sourceMode, 'kolam');
      expect(event.hasSnapshot, isTrue);
      expect(event.snapshotPath, 'ponds/3/detections/11/snapshot');
      expect(
        event.snapshotUrl,
        'http://127.0.0.1:8000/api/v1/ponds/3/detections/11/snapshot',
      );
      expect(event.isUnknown, isFalse);
    });

    test('mem-parsing ringkasan latest (event_id dan latest_detected_at)', () {
      final label = (_latestJson()['labels'] as List).first;
      final event = DetectionEvent.fromJson(label, pondId: 3);

      expect(event.id, 11);
      expect(event.detectedAt, '2026-12-09T01:30:00+00:00');
      expect(event.labelName, 'Ikan Mati');
      expect(event.level, DetectionLevels.danger);
    });

    test('field null dan tipe aneh tidak melempar exception', () {
      final event = DetectionEvent.fromJson({
        'id': null,
        'label': null,
        'label_name': null,
        'known': null,
        'level': null,
        'count': 'tiga',
        'detected_at': null,
        'snapshot_available': null,
        'snapshot_url': null,
      });

      expect(event.id, 0);
      expect(event.label, 'tidak_dikenal');
      expect(event.labelName, 'Tidak dikenal');
      expect(event.level, DetectionLevels.info);
      expect(event.count, isNull);
      expect(event.detectedAt, isNull);
      expect(event.hasSnapshot, isFalse);
      expect(event.snapshotPath, isNull);
      expect(event.isUnknown, isTrue);
    });

    test('label tak dikenal selalu tanpa tingkat peringatan', () {
      final event = DetectionEvent.fromJson({
        'id': 20,
        'label': 'tidak_dikenal',
        'label_name': 'Tidak dikenal',
        'known': false,
        'level': 'info',
        'count': 1,
      });

      expect(event.isUnknown, isTrue);
      expect(event.level, DetectionLevels.info);
    });

    test('level menerima bahasa Indonesia dan Inggris', () {
      String levelOf(Object? raw) =>
          DetectionEvent.fromJson({'id': 1, 'level': raw}).level;

      expect(levelOf('bahaya'), DetectionLevels.danger);
      expect(levelOf('waspada'), DetectionLevels.warning);
      expect(levelOf('info'), DetectionLevels.info);
      expect(levelOf('danger'), DetectionLevels.danger);
      expect(levelOf('none'), DetectionLevels.info);
      expect(levelOf(null), DetectionLevels.info);
    });
  });

  group('DetectionOverview parsing', () {
    test('menggabungkan daftar, ringkasan, dan penafian', () {
      final overview = DetectionOverview.fromParts(
        pondId: 3,
        recentBody: _listJson(),
        latestBody: _latestJson(),
      );

      expect(overview.hasDetections, isTrue);
      expect(overview.isEmpty, isFalse);
      expect(overview.recent, hasLength(1));
      expect(overview.latest, hasLength(2));
      expect(overview.latest.first.labelName, 'Ikan Mati');
      expect(overview.latest.last.isUnknown, isTrue);
      expect(overview.disclaimer, 'Dugaan awal, bukan diagnosis.');
    });

    test('kolam tanpa deteksi dianggap kosong', () {
      final overview = DetectionOverview.fromParts(
        pondId: 9,
        recentBody: {'data': <Object>[]},
        latestBody: {'has_detections': false, 'labels': <Object>[]},
      );

      expect(overview.isEmpty, isTrue);
      expect(overview.recent, isEmpty);
      expect(overview.latest, isEmpty);
    });

    test('bentuk respons aneh tidak melempar exception', () {
      final overview = DetectionOverview.fromParts(
        pondId: 9,
        recentBody: 'bukan map',
        latestBody: ['bukan', 'map'],
      );

      expect(overview.isEmpty, isTrue);
      expect(overview.disclaimer, isNull);
    });
  });
}
