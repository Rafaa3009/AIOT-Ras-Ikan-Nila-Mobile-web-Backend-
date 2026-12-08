import 'package:aiot_ras_mobile/features/pond/data/pond_model.dart';
import 'package:aiot_ras_mobile/features/pond/data/forecast_model.dart';
import 'package:aiot_ras_mobile/features/pond/forecast_providers.dart';
import 'package:aiot_ras_mobile/features/pond/screens/pond_detail_screen.dart';
import 'package:aiot_ras_mobile/features/readings/data/reading_model.dart';
import 'package:aiot_ras_mobile/features/readings/data/threshold_model.dart';
import 'package:aiot_ras_mobile/features/readings/reading_providers.dart';
import 'package:aiot_ras_mobile/theme/app_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

const _pond = PondModel(
  id: 1,
  name: 'Kolam Simulasi',
  location: 'Laboratorium IoT',
  isActive: true,
  overallStatus: 'normal',
  activeAlertsCount: 0,
  deviceOffline: false,
  lastReadingAt: '2026-11-15T14:22:40+00:00',
);

void main() {
  setUpAll(() async {
    await initializeDateFormatting('id_ID', null);
  });

  testWidgets('detail kolam memakai dua kolom mulai lebar layar 360 px', (
    tester,
  ) async {
    tester.view.devicePixelRatio = 1;
    tester.platformDispatcher.textScaleFactorTestValue = 1.3;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

    for (final width in [360.0, 375.0, 390.0, 412.0, 480.0]) {
      tester.view.physicalSize = Size(width, 900);
      await tester.pumpWidget(
        ProviderScope(
          overrides: [
            latestReadingProvider(_pond.id).overrideWith(
              (ref) => Future.value(
                const LatestReadingResponse(
                  pondId: 1,
                  pondName: 'Kolam Simulasi',
                  deviceOffline: false,
                  parameters: {},
                ),
              ),
            ),
            thresholdsProvider.overrideWith(
              (ref) => Future.value(const <ThresholdModel>[]),
            ),
            forecastProvider(_pond.id).overrideWith(
              (ref) => Future.value(
                const ForecastResponse(
                  status: ForecastStatuses.dataTidakCukup,
                  statusReason: 'Belum cukup data untuk pengujian tata letak.',
                ),
              ),
            ),
          ],
          child: MaterialApp(
            theme: AppTheme.light(),
            darkTheme: AppTheme.dark(),
            home: const PondDetailScreen(pond: _pond),
          ),
        ),
      );
      await tester.pumpAndSettle();

      final phCard = find.byKey(const Key('parameter-card-ph'));
      final temperatureCard = find.byKey(
        const Key('parameter-card-temperature'),
      );
      expect(phCard, findsOneWidget);
      expect(temperatureCard, findsOneWidget);
      expect(find.byKey(const Key('detail-range-6h')), findsOneWidget);
      expect(find.byKey(const Key('detail-range-24h')), findsOneWidget);
      expect(find.byKey(const Key('detail-range-7d')), findsOneWidget);
      expect(
        tester.getTopLeft(phCard).dy,
        tester.getTopLeft(temperatureCard).dy,
        reason: 'parameter card harus dua kolom pada lebar $width px',
      );
      expect(tester.takeException(), isNull);
      await tester.tap(find.byKey(const Key('detail-range-6h')));
      await tester.pumpAndSettle();
      expect(
        tester.widget<ChoiceChip>(find.byKey(const Key('detail-range-6h'))).selected,
        isTrue,
      );
      await tester.pumpWidget(const SizedBox.shrink());
    }
  });
}
