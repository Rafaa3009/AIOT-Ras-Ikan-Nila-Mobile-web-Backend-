// ── Repository: Deteksi kamera ───────────────────────────────────────────────
library;

import 'dart:typed_data';

import '../../../core/errors/app_exception.dart';
import '../../../core/network/api_client.dart';
import 'detection_model.dart';

abstract class DetectionRepository {
  /// Ringkasan terbaru per label + daftar [limit] deteksi terakhir.
  Future<DetectionOverview> getOverview(int pondId, {int limit = 5});

  /// Bytes snapshot terautentikasi. Tidak disimpan ke disk.
  Future<Uint8List> getSnapshot(int pondId, int eventId);
}

class DetectionRepositoryImpl implements DetectionRepository {
  const DetectionRepositoryImpl(this._client);

  final ApiClient _client;

  @override
  Future<DetectionOverview> getOverview(int pondId, {int limit = 5}) async {
    // GET /api/v1/ponds/{pond}/detections?per_page=5&page=1
    // GET /api/v1/ponds/{pond}/detections/latest
    // Galat 401/403/404/5xx, timeout, dan jaringan sudah dipetakan ApiClient.
    final responses = await Future.wait<Object?>([
      _client.get(
        'ponds/$pondId/detections',
        queryParameters: {'per_page': limit, 'page': 1},
      ),
      _client.get('ponds/$pondId/detections/latest'),
    ]);

    final recent = responses[0];
    final latest = responses[1];

    if (recent is! Map || recent['data'] is! List) {
      throw const InvalidResponseException();
    }
    // Payload tanpa penanda kontrak sama sekali dianggap bukan respons deteksi
    // (mis. halaman HTML yang terbaca sebagai JSON).
    if (latest is! Map ||
        (!latest.containsKey('labels') &&
            !latest.containsKey('has_detections'))) {
      throw const InvalidResponseException();
    }

    return DetectionOverview.fromParts(
      pondId: pondId,
      recentBody: recent,
      latestBody: latest,
    );
  }

  @override
  Future<Uint8List> getSnapshot(int pondId, int eventId) {
    // GET /api/v1/ponds/{pond}/detections/{event}/snapshot
    return _client.getBytes('ponds/$pondId/detections/$eventId/snapshot');
  }
}
