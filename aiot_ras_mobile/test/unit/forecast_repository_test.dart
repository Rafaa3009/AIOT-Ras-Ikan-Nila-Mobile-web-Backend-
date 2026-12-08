import 'dart:convert';
import 'dart:typed_data';

import 'package:aiot_ras_mobile/core/errors/app_exception.dart';
import 'package:aiot_ras_mobile/core/network/api_client.dart';
import 'package:aiot_ras_mobile/features/pond/data/forecast_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeHttpClientAdapter implements HttpClientAdapter {
  _FakeHttpClientAdapter(this.handler);

  final ResponseBody Function(RequestOptions options) handler;
  RequestOptions? request;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    request = options;
    return handler(options);
  }

  @override
  void close({bool force = false}) {}
}

ResponseBody _json(Object body, {int status = 200}) =>
    ResponseBody.fromString(
      jsonEncode(body),
      status,
      headers: {Headers.contentTypeHeader: ['application/json']},
    );

Map<String, dynamic> _response() => {
  'pond_id': 5,
  'status': 'ok',
  'generated_at': '2026-12-08T12:00:00+00:00',
  'model': {'name': 'Holt Linear', 'version': '2.0'},
  'horizon_hours': 6,
  'step_minutes': 30,
  'parameters': {
    'ph': {
      'label': 'pH',
      'unit': 'pH',
      'current': 7.1,
      'status': 'normal',
      'predictions': <Object>[],
      'anomaly': {'is_anomaly': false},
    },
  },
  'recommendations': <Object>[],
  'disclaimer': 'Ini adalah perkiraan, bukan kepastian.',
};

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  test('GET forecast memakai route ponds/{id}/forecast dengan autentikasi', () async {
    final adapter = _FakeHttpClientAdapter((_) => _json(_response()));
    final repository = ForecastRepositoryImpl(
      ApiClient(httpClientAdapter: adapter),
    );

    final forecast = await repository.getForecast(5);

    expect(adapter.request?.method, 'GET');
    expect(adapter.request?.uri.path, '/api/v1/ponds/5/forecast');
    expect(adapter.request?.extra['requiresAuth'], isTrue);
    expect(forecast.pondId, 5);
    expect(forecast.parameters['ph']?.current, 7.1);
  });

  test('payload bukan map atau tanpa penanda kontrak menjadi InvalidResponseException', () async {
    final notMap = ForecastRepositoryImpl(
      ApiClient(
        httpClientAdapter: _FakeHttpClientAdapter((_) => _json(['bukan', 'map'])),
      ),
    );
    await expectLater(
      notMap.getForecast(1),
      throwsA(isA<InvalidResponseException>()),
    );

    final wrongShape = ForecastRepositoryImpl(
      ApiClient(
        httpClientAdapter: _FakeHttpClientAdapter(
          (_) => _json({'message': 'Halo'}),
        ),
      ),
    );
    await expectLater(
      wrongShape.getForecast(1),
      throwsA(isA<InvalidResponseException>()),
    );
  });

  test('galat 401, 403, 404, 5xx, dan jaringan dipetakan ke tipe yang ada', () async {
    Future<void> expectMapped(int status, Matcher matcher) async {
      final repository = ForecastRepositoryImpl(
        ApiClient(
          httpClientAdapter: _FakeHttpClientAdapter(
            (_) => _json({'message': 'Ditolak.', 'code': 'error'}, status: status),
          ),
        ),
      );
      await expectLater(repository.getForecast(1), throwsA(matcher));
    }

    await expectMapped(401, isA<UnauthorizedException>());
    await expectMapped(403, isA<ForbiddenException>());
    await expectMapped(404, isA<NotFoundException>());
    await expectMapped(500, isA<ServerException>());

    final network = ForecastRepositoryImpl(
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
      network.getForecast(1),
      throwsA(isA<NetworkException>()),
    );
  });
}
