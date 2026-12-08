// ── Forecast providers ────────────────────────────────────────────────────────
library;

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers/app_providers.dart';
import 'data/forecast_model.dart';

/// Prediksi AI untuk satu kolam. Dibatalkan otomatis saat layar ditutup.
final forecastProvider = FutureProvider.autoDispose
    .family<ForecastResponse, int>((ref, pondId) {
      return ref.watch(forecastRepositoryProvider).getForecast(pondId);
    });
