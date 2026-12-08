// ── Repository: Prediksi AI ───────────────────────────────────────────────────
library;

import '../../../core/errors/app_exception.dart';
import '../../../core/network/api_client.dart';
import 'forecast_model.dart';

abstract class ForecastRepository {
  Future<ForecastResponse> getForecast(int pondId);
}

class ForecastRepositoryImpl implements ForecastRepository {
  const ForecastRepositoryImpl(this._client);

  final ApiClient _client;

  @override
  Future<ForecastResponse> getForecast(int pondId) async {
    // GET /api/v1/ponds/{pond}/forecast
    // Galat 401/403/404/5xx, timeout, dan jaringan sudah dipetakan ApiClient.
    final data = await _client.get('ponds/$pondId/forecast');

    if (data is! Map) {
      throw const InvalidResponseException();
    }

    final json = forecastStringMap(data);
    // Payload tanpa penanda kontrak sama sekali dianggap bukan respons prediksi
    // (mis. halaman HTML yang terbaca sebagai JSON).
    if (!json.containsKey('status') && !json.containsKey('parameters')) {
      throw const InvalidResponseException();
    }

    return ForecastResponse.fromJson(json);
  }
}
