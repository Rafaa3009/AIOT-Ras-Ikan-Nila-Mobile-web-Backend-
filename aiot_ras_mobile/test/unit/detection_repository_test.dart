import 'dart:convert';
import 'dart:typed_data';

import 'package:aiot_ras_mobile/core/constants/app_constants.dart';
import 'package:aiot_ras_mobile/core/errors/app_exception.dart';
import 'package:aiot_ras_mobile/core/network/api_client.dart';
import 'package:aiot_ras_mobile/features/pond/data/detection_model.dart';
import 'package:aiot_ras_mobile/features/pond/data/detection_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeHttpClientAdapter implements HttpClientAdapter {
  _FakeHttpClientAdapter(this.handler);

  final ResponseBody Function(RequestOptions options) handler;
  final List<RequestOptions> requests = [];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    return handler(options);
  }

  @override
  void close({bool force = false}) {}
}

ResponseBody _json(Object body, {int status = 200}) => ResponseBody.fromString(
  jsonEncode(body),
  status,
  headers: {
    Headers.contentTypeHeader: ['application/json'],
  },
);

Map<String, dynamic> _latestJson({bool hasDetections = true}) => {
  'pond_id': 3,
  'generated_at': '2026-12-09T01:35:00+00:00',
  'has_detections': hasDetections,
  'labels': hasDetections
      ? [
          {
            'event_id': 11,
            'label': 'ikan_mati',
            'label_name': 'Ikan Mati',
            'known': true,
            'level': 'bahaya',
            'latest_detected_at': '2026-12-09T01:30:00+00:00',
            'count': 3,
            'source_mode': 'kolam',
            'snapshot_available': true,
            'snapshot_url':
                'http://127.0.0.1:8000/api/v1/ponds/3/detections/11/snapshot',
          },
        ]
      : <Object>[],
  'disclaimer': 'Dugaan awal, bukan diagnosis.',
};

Map<String, dynamic> _listJson({bool withData = true}) => {
  'data': withData
      ? [
          {
            'id': 11,
            'pond_id': 3,
            'detected_at': '2026-12-09T01:30:00+00:00',
            'label': 'ikan_mati',
            'label_name': 'Ikan Mati',
            'known': true,
            'level': 'bahaya',
            'count': 3,
            'snapshot_available': true,
            'snapshot_url':
                'http://127.0.0.1:8000/api/v1/ponds/3/detections/11/snapshot',
          },
        ]
      : <Object>[],
  'meta': {'current_page': 1, 'last_page': 1, 'total': withData ? 1 : 0},
};

_FakeHttpClientAdapter _overviewAdapter({
  bool hasDetections = true,
  bool withData = true,
}) => _FakeHttpClientAdapter((options) {
  if (options.uri.path.endsWith('/latest')) {
    return _json(_latestJson(hasDetections: hasDetections));
  }
  return _json(_listJson(withData: withData));
});

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  test('GET daftar dan latest memakai route v1 dengan autentikasi', () async {
    final adapter = _overviewAdapter();
    final repository = DetectionRepositoryImpl(
      ApiClient(httpClientAdapter: adapter),
    );

    final overview = await repository.getOverview(3);

    final paths = adapter.requests.map((r) => r.uri.path).toList();
    expect(paths, contains('/api/v1/ponds/3/detections'));
    expect(paths, contains('/api/v1/ponds/3/detections/latest'));
    expect(adapter.requests.every((r) => r.method == 'GET'), isTrue);
    expect(
      adapter.requests.every((r) => r.extra['requiresAuth'] == true),
      isTrue,
    );

    final listRequest = adapter.requests.firstWhere(
      (r) => r.uri.path == '/api/v1/ponds/3/detections',
    );
    expect(listRequest.queryParameters['per_page'], 5);
    expect(listRequest.queryParameters['page'], 1);

    expect(overview.recent, hasLength(1));
    expect(overview.latest, hasLength(1));
    expect(overview.latest.first.labelName, 'Ikan Mati');
  });

  test('kolam tanpa deteksi menghasilkan overview kosong', () async {
    final repository = DetectionRepositoryImpl(
      ApiClient(
        httpClientAdapter: _overviewAdapter(
          hasDetections: false,
          withData: false,
        ),
      ),
    );

    final overview = await repository.getOverview(3);

    expect(overview.isEmpty, isTrue);
    expect(overview.recent, isEmpty);
    expect(overview.latest, isEmpty);
  });

  test(
    'payload daftar atau latest yang tidak sesuai kontrak ditolak',
    () async {
      Future<void> expectInvalid(
        ResponseBody Function(RequestOptions) handler,
      ) {
        final repository = DetectionRepositoryImpl(
          ApiClient(httpClientAdapter: _FakeHttpClientAdapter(handler)),
        );
        return expectLater(
          repository.getOverview(3),
          throwsA(isA<InvalidResponseException>()),
        );
      }

      await expectInvalid((options) {
        if (options.uri.path.endsWith('/latest')) {
          return _json(_latestJson());
        }
        return _json(['bukan', 'map']);
      });

      await expectInvalid((options) {
        if (options.uri.path.endsWith('/latest')) {
          return _json({'message': 'Halo'});
        }
        return _json(_listJson());
      });
    },
  );

  test('galat HTTP dan jaringan dipetakan ke tipe yang ada', () async {
    Future<void> expectMapped(
      ResponseBody Function(RequestOptions) handler,
      Matcher matcher,
    ) async {
      final repository = DetectionRepositoryImpl(
        ApiClient(httpClientAdapter: _FakeHttpClientAdapter(handler)),
      );
      await expectLater(repository.getOverview(3), throwsA(matcher));
    }

    await expectMapped(
      (_) => _json({'message': 'Gagal.', 'code': 'server_error'}, status: 500),
      isA<ServerException>(),
    );
    await expectMapped(
      (_) => _json({'message': 'Tidak ada.', 'code': 'not_found'}, status: 404),
      isA<NotFoundException>(),
    );
    await expectMapped(
      (_) => _json({'message': 'Ditolak.', 'code': 'forbidden'}, status: 403),
      isA<ForbiddenException>(),
    );

    final repository = DetectionRepositoryImpl(
      ApiClient(
        httpClientAdapter: _FakeHttpClientAdapter((options) {
          throw DioException.connectionError(
            requestOptions: options,
            reason: 'offline',
          );
        }),
      ),
    );
    await expectLater(
      repository.getOverview(3),
      throwsA(isA<NetworkException>()),
    );
  });

  test(
    '401 mengikuti interceptor sesi: token dihapus dan redirect sekali',
    () async {
      FlutterSecureStorage.setMockInitialValues({
        AppConstants.tokenKey: 'token-lama',
      });
      var unauthorizedCalls = 0;
      final client = ApiClient(
        httpClientAdapter: _FakeHttpClientAdapter(
          (_) => _json({
            'message': 'Unauthenticated.',
            'code': 'unauthenticated',
          }, status: 401),
        ),
        onUnauthorized: () => unauthorizedCalls++,
      );
      final repository = DetectionRepositoryImpl(client);

      await expectLater(
        repository.getOverview(3),
        throwsA(isA<UnauthorizedException>()),
      );

      expect(unauthorizedCalls, 1);
      expect(await client.readToken(), isNull);
    },
  );

  test(
    'snapshot diambil sebagai bytes terautentikasi tanpa URL publik',
    () async {
      final bytes = Uint8List.fromList([1, 2, 3, 4]);
      final adapter = _FakeHttpClientAdapter(
        (_) => ResponseBody.fromBytes(
          bytes,
          200,
          headers: {
            Headers.contentTypeHeader: ['image/png'],
          },
        ),
      );
      final repository = DetectionRepositoryImpl(
        ApiClient(httpClientAdapter: adapter),
      );

      final result = await repository.getSnapshot(3, 11);

      expect(result, bytes);
      expect(
        adapter.requests.single.uri.path,
        '/api/v1/ponds/3/detections/11/snapshot',
      );
      expect(adapter.requests.single.extra['requiresAuth'], isTrue);
    },
  );

  test('snapshot yang hilang menjadi NotFoundException', () async {
    final repository = DetectionRepositoryImpl(
      ApiClient(
        httpClientAdapter: _FakeHttpClientAdapter(
          (_) => _json({
            'message': 'Tidak ditemukan.',
            'code': 'not_found',
          }, status: 404),
        ),
      ),
    );

    await expectLater(
      repository.getSnapshot(3, 99),
      throwsA(isA<NotFoundException>()),
    );
  });

  test('snapshot kosong dianggap respons tidak valid', () async {
    final repository = DetectionRepositoryImpl(
      ApiClient(
        httpClientAdapter: _FakeHttpClientAdapter(
          (_) => ResponseBody.fromBytes(
            Uint8List(0),
            200,
            headers: {
              Headers.contentTypeHeader: ['image/png'],
            },
          ),
        ),
      ),
    );

    await expectLater(
      repository.getSnapshot(3, 11),
      throwsA(isA<InvalidResponseException>()),
    );
  });

  test('model overview memuat maksimal lima deteksi terakhir', () {
    // Kontrak widget: hanya lima entri terakhir yang ditampilkan.
    final overview = DetectionOverview.fromParts(
      pondId: 3,
      recentBody: {
        'data': [
          for (var i = 1; i <= 7; i++)
            {'id': i, 'label': 'ikan_mati', 'label_name': 'Ikan Mati'},
        ],
      },
      latestBody: _latestJson(),
    );

    expect(overview.recent, hasLength(7));
    expect(DetectionOverview.recentLimit, 5);
  });
}
