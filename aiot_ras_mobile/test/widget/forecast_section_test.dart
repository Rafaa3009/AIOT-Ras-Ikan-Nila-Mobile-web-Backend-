import 'dart:async';

import 'package:aiot_ras_mobile/core/errors/app_exception.dart';
import 'package:aiot_ras_mobile/core/providers/app_providers.dart';
import 'package:aiot_ras_mobile/features/auth/data/user_model.dart';
import 'package:aiot_ras_mobile/features/pond/data/forecast_model.dart';
import 'package:aiot_ras_mobile/features/pond/forecast_providers.dart';
import 'package:aiot_ras_mobile/features/pond/widgets/forecast_section.dart';
import 'package:aiot_ras_mobile/theme/app_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

class _RoleAuthNotifier extends AuthNotifier {
  _RoleAuthNotifier(this.role);

  final String role;

  @override
  AuthState build() => AuthState(
    user: UserModel(
      id: 1,
      name: 'Pengguna Uji',
      email: 'uji@ras.local',
      role: role,
      isActive: true,
    ),
  );
}

ForecastResponse _okResponse() => ForecastResponse.fromJson({
  'pond_id': 1,
  'generated_at': '2026-12-08T12:00:00+00:00',
  'status': 'ok',
  'model': {'name': 'Holt Linear', 'version': '2.0'},
  'horizon_hours': 6,
  'step_minutes': 30,
  'parameters': {
    'ph': {
      'label': 'pH',
      'unit': 'pH',
      'current': 7.4,
      'status': 'normal',
      'predictions': [
        {'at': '2026-12-08T13:00:00+00:00', 'value': 7.38, 'lower': 7.3, 'upper': 7.46},
        {'at': '2026-12-08T18:00:00+00:00', 'value': 7.35, 'lower': 7.2, 'upper': 7.5},
      ],
      'trend': 'stable',
      'threshold_eta': <String, dynamic>{},
      'anomaly': {'is_anomaly': false},
    },
    'temperature': {
      'label': 'Suhu',
      'unit': '°C',
      'current': 28.4,
      'status': 'warning',
      'predictions': [
        {'at': '2026-12-08T13:00:00+00:00', 'value': 28.7, 'lower': 28.4, 'upper': 29.0},
        {'at': '2026-12-08T18:00:00+00:00', 'value': 31.9, 'lower': 31.0, 'upper': 32.8},
      ],
      'trend': 'up',
      'trend_per_hour': 0.24,
      'threshold_eta': {
        'normal_max': {
          'value': 32.0,
          'in_hours': 3.5,
          'at': '2026-12-08T15:30:00+00:00',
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
      'reason': 'Suhu diperkirakan naik di atas 32 °C.',
      'code': 'forecast.warning.temperature.high',
    },
  ],
  'disclaimer':
      'Ini adalah perkiraan, bukan kepastian. Konfirmasi kondisi kolam secara '
      'langsung sebelum bertindak.',
});

ForecastResponse _insufficientResponse() => const ForecastResponse(
  status: ForecastStatuses.dataTidakCukup,
  statusReason: 'Butuh minimal 12 pembacaan sensor.',
);

ForecastResponse _missingThresholdResponse() => ForecastResponse.fromJson({
  'status': 'ambang_belum_diatur',
  'status_reason': 'Ambang batas pH belum diatur.',
  'model': {'name': 'Holt Linear', 'version': '2.0'},
  'horizon_hours': 6,
  'parameters': {
    'ph': {
      'label': 'pH',
      'unit': 'pH',
      'current': 7.4,
      'status': 'ambang_belum_diatur',
      'predictions': [
        {'at': '2026-12-08T13:00:00+00:00', 'value': 7.38},
      ],
      'trend': 'stable',
      'anomaly': {'is_anomaly': false},
    },
  },
  'recommendations': [
    {
      'level': 'info',
      'message': 'Atur ambang batas agar prediksi lebih berguna.',
      'code': 'forecast.threshold_missing',
    },
  ],
});

void main() {
  setUpAll(() async {
    await initializeDateFormatting('id_ID', null);
  });

  Future<void> pumpSection(
    WidgetTester tester, {
    required Future<ForecastResponse> Function() load,
    String role = 'petugas',
    double textScale = 1,
    double width = 390,
  }) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = Size(width, 1200);
    tester.platformDispatcher.textScaleFactorTestValue = textScale;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          authProvider.overrideWith(() => _RoleAuthNotifier(role)),
          forecastProvider(1).overrideWith((ref) => load()),
        ],
        child: MaterialApp(
          theme: AppTheme.light(),
          darkTheme: AppTheme.dark(),
          home: Scaffold(
            body: ListView(
              padding: const EdgeInsets.all(16),
              children: const [ForecastSection(pondId: 1)],
            ),
          ),
        ),
      ),
    );
  }

  testWidgets('memuat: kerangka tampil dan disclaimer tetap terbaca', (
    tester,
  ) async {
    final completer = Completer<ForecastResponse>();
    await pumpSection(tester, load: () => completer.future);
    await tester.pump();

    expect(find.byKey(const Key('forecast-section')), findsOneWidget);
    expect(find.byKey(const Key('forecast-loading')), findsOneWidget);
    expect(find.byKey(const Key('forecast-disclaimer')), findsOneWidget);
    expect(
      find.text('Ini adalah perkiraan, bukan kepastian. Konfirmasi kondisi '
          'kolam secara langsung sebelum bertindak.'),
      findsOneWidget,
    );
    expect(tester.takeException(), isNull);

    completer.complete(_okResponse());
    await tester.pumpAndSettle();
  });

  testWidgets('konten: ringkasan, parameter, ETA, anomali, rekomendasi', (
    tester,
  ) async {
    await pumpSection(tester, load: () async => _okResponse());
    await tester.pumpAndSettle();

    // Ringkasan: status berupa ikon + kata, waktu WIB, dan model.
    expect(find.text('Prediksi tersedia'), findsOneWidget);
    expect(find.byIcon(Icons.check_circle_outline), findsWidgets);
    expect(find.textContaining('Dibuat 8 Des 2026, 19:00'), findsOneWidget);
    expect(find.text('Model Holt Linear v2.0'), findsOneWidget);

    // Parameter: nilai sekarang, akhir horizon, arah, ETA, anomali.
    expect(find.byKey(const Key('forecast-parameter-ph')), findsOneWidget);
    expect(
      find.byKey(const Key('forecast-parameter-temperature')),
      findsOneWidget,
    );
    expect(find.text('Sekarang'), findsNWidgets(2));
    expect(find.text('Perkiraan 6 jam'), findsNWidgets(2));
    expect(find.text('Arah: Stabil'), findsOneWidget);
    expect(find.text('Arah: Naik'), findsOneWidget);
    expect(find.byIcon(Icons.trending_flat), findsOneWidget);
    expect(find.byIcon(Icons.trending_up), findsOneWidget);
    expect(
      find.text('Sekitar 3,5 jam lagi melewati batas normal atas (32 °C).'),
      findsOneWidget,
    );
    expect(
      find.text('Tidak diperkirakan melewati ambang dalam 6 jam.'),
      findsOneWidget,
    );
    expect(find.text('Anomali: lonjakan mendadak'), findsOneWidget);

    // Rekomendasi maksimal tiga dengan chip tingkat.
    expect(find.text('Rekomendasi Tindakan'), findsOneWidget);
    expect(find.text('Periksa naungan dan sirkulasi.'), findsOneWidget);
    expect(find.byKey(const Key('forecast-recommendation-0')), findsOneWidget);
    expect(find.text('Waspada'), findsNWidgets(2));

    // Grafik mini dan disclaimer selalu ada.
    expect(find.byKey(const Key('forecast-chart-ph')), findsOneWidget);
    expect(find.byKey(const Key('forecast-chart-temperature')), findsOneWidget);
    expect(find.byKey(const Key('forecast-disclaimer')), findsOneWidget);
    expect(find.text('Segarkan'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('data_tidak_cukup: pesan jelas tanpa angka palsu', (
    tester,
  ) async {
    await pumpSection(tester, load: () async => _insufficientResponse());
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('forecast-empty')), findsOneWidget);
    expect(find.text('Data belum cukup'), findsWidgets);
    expect(find.text('Butuh minimal 12 pembacaan sensor.'), findsOneWidget);
    expect(find.byKey(const Key('forecast-parameter-ph')), findsNothing);
    expect(find.byKey(const Key('forecast-chart-ph')), findsNothing);
    expect(find.byKey(const Key('forecast-disclaimer')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('ambang_belum_diatur: admin melihat tautan, petugas tidak', (
    tester,
  ) async {
    await pumpSection(
      tester,
      load: () async => _missingThresholdResponse(),
      role: 'admin',
    );
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('forecast-threshold-note')), findsOneWidget);
    expect(
      find.text('Ambang batas pH belum diatur.'),
      findsOneWidget,
    );
    expect(find.byKey(const Key('forecast-threshold-link')), findsOneWidget);
    expect(find.text('Atur ambang batas'), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    await pumpSection(
      tester,
      load: () async => _missingThresholdResponse(),
      role: 'petugas',
    );
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('forecast-threshold-note')), findsOneWidget);
    expect(find.byKey(const Key('forecast-threshold-link')), findsNothing);
    expect(find.text('Atur ambang batas'), findsNothing);
  });

  testWidgets('galat: pesan, tombol coba lagi, dan disclaimer tetap tampil', (
    tester,
  ) async {
    await pumpSection(
      tester,
      load: () async => throw const NetworkException(),
    );
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('forecast-error')), findsOneWidget);
    expect(find.text('Prediksi tidak dapat dimuat'), findsOneWidget);
    expect(find.text('Tidak dapat terhubung ke server'), findsOneWidget);
    expect(find.byKey(const Key('forecast-retry')), findsOneWidget);
    expect(find.byKey(const Key('forecast-disclaimer')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('status tak dikenal: catatan aman, bukan angka karangan', (
    tester,
  ) async {
    await pumpSection(
      tester,
      load: () async => const ForecastResponse(
        status: ForecastStatuses.tidakDikenal,
      ),
    );
    await tester.pumpAndSettle();

    expect(
      find.textContaining('Status prediksi tidak dikenali.'),
      findsOneWidget,
    );
    expect(find.text('Status tidak dikenali'), findsOneWidget);
    expect(find.byKey(const Key('forecast-disclaimer')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('teks besar pada layar sempit tidak overflow', (tester) async {
    await pumpSection(
      tester,
      load: () async => _okResponse(),
      textScale: 1.6,
      width: 320,
    );
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('forecast-section')), findsOneWidget);
    expect(find.byKey(const Key('forecast-parameter-temperature')), findsOneWidget);
    expect(find.byTooltip('Segarkan prediksi'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('mode gelap memakai token tema tanpa warna baru', (tester) async {
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);

    await pumpSection(tester, load: () async => _okResponse());
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('forecast-section')), findsOneWidget);
    expect(find.byKey(const Key('forecast-disclaimer')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
