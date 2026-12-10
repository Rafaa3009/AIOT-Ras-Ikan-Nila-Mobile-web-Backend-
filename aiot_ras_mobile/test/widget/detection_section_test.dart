import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:aiot_ras_mobile/core/errors/app_exception.dart';
import 'package:aiot_ras_mobile/core/providers/app_providers.dart';
import 'package:aiot_ras_mobile/core/widgets/status_chip.dart';
import 'package:aiot_ras_mobile/features/pond/data/detection_model.dart';
import 'package:aiot_ras_mobile/features/pond/data/detection_repository.dart';
import 'package:aiot_ras_mobile/features/pond/widgets/detection_section.dart';
import 'package:aiot_ras_mobile/theme/app_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

const String _pngBase64 =
    'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAYAAADED76LAAAACXBIWXMAAA7EAAAOxAGVKw4b'
    'AAAAI0lEQVQYlWNgIAAYGRgYGAJ6TvzHJrmhxIKRiZAJg0EBQQAAaIwEDBdZmv4AAAAASUVORK5CYII=';
final Uint8List _pngBytes = base64Decode(_pngBase64);

class _FakeDetectionRepository implements DetectionRepository {
  _FakeDetectionRepository({required this.onOverview, this.onSnapshot});

  final Future<DetectionOverview> Function(int pondId) onOverview;
  final Future<Uint8List> Function(int pondId, int eventId)? onSnapshot;

  int overviewCalls = 0;
  int snapshotCalls = 0;

  @override
  Future<DetectionOverview> getOverview(int pondId, {int limit = 5}) {
    overviewCalls++;
    return onOverview(pondId);
  }

  @override
  Future<Uint8List> getSnapshot(int pondId, int eventId) {
    snapshotCalls++;
    final handler = onSnapshot;
    if (handler == null) {
      return Future.error(const NotFoundException());
    }
    return handler(pondId, eventId);
  }
}

DetectionEvent _event(
  int id, {
  String label = 'ikan_mati',
  String labelName = 'Ikan Mati',
  String level = DetectionLevels.danger,
  int? count = 3,
  String? detectedAt = '2026-12-09T01:30:00+00:00',
  bool known = true,
  bool hasSnapshot = false,
}) => DetectionEvent(
  id: id,
  pondId: 1,
  label: label,
  labelName: labelName,
  known: known,
  level: level,
  count: count,
  detectedAt: detectedAt,
  hasSnapshot: hasSnapshot,
  snapshotPath: hasSnapshot ? 'ponds/1/detections/$id/snapshot' : null,
);

DetectionOverview _overview({
  List<DetectionEvent>? latest,
  List<DetectionEvent>? recent,
  bool? hasDetections,
}) => DetectionOverview(
  latest: latest ?? [_event(1)],
  recent: recent ?? [_event(1)],
  disclaimer: 'Dugaan awal, bukan diagnosis.',
  hasDetections: hasDetections ?? true,
);

void main() {
  setUpAll(() async {
    await initializeDateFormatting('id_ID', null);
  });

  Future<void> pumpSection(
    WidgetTester tester,
    _FakeDetectionRepository repository, {
    double width = 390,
    double textScale = 1,
  }) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = Size(width, 1400);
    tester.platformDispatcher.textScaleFactorTestValue = textScale;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

    await tester.pumpWidget(
      ProviderScope(
        overrides: [detectionRepositoryProvider.overrideWithValue(repository)],
        child: MaterialApp(
          theme: AppTheme.light(),
          darkTheme: AppTheme.dark(),
          home: Scaffold(
            body: ListView(
              padding: const EdgeInsets.all(16),
              children: const [DetectionSection(pondId: 1)],
            ),
          ),
        ),
      ),
    );
  }

  testWidgets('memuat: kerangka tampil dengan judul dan penafian', (
    tester,
  ) async {
    final completer = Completer<DetectionOverview>();
    final repository = _FakeDetectionRepository(
      onOverview: (_) => completer.future,
    );

    await pumpSection(tester, repository);
    await tester.pump();

    expect(find.byKey(const Key('detection-section')), findsOneWidget);
    expect(find.text('Deteksi kamera'), findsOneWidget);
    expect(find.byKey(const Key('detection-disclaimer')), findsOneWidget);
    expect(
      find.text('Dugaan awal, bukan diagnosis; tindakan oleh petugas.'),
      findsOneWidget,
    );
    expect(find.byKey(const Key('detection-loading')), findsOneWidget);
    expect(tester.takeException(), isNull);

    completer.complete(_overview());
    await tester.pumpAndSettle();
  });

  testWidgets(
    'data: ringkasan terbaru, chip ikon+kata, dan lima deteksi terakhir',
    (tester) async {
      final recent = [
        _event(1),
        _event(
          2,
          label: 'ikan_megap',
          labelName: 'Ikan Megap',
          level: 'warning',
        ),
        _event(3, label: 'bintik_putih', labelName: 'Bintik Putih'),
        _event(4),
        _event(5),
        _event(6),
      ];
      final repository = _FakeDetectionRepository(
        onOverview: (_) async => _overview(latest: [_event(1)], recent: recent),
      );

      await pumpSection(tester, repository);
      await tester.pumpAndSettle();

      expect(find.byKey(const Key('detection-summary')), findsOneWidget);
      expect(find.text('Ikan Mati'), findsWidgets);
      expect(find.text('3 ikan'), findsWidgets);
      expect(
        find.text('Terakhir terlihat 9 Des 2026, 08:30 WIB'),
        findsOneWidget,
      );

      // Chip tingkat: warna + ikon + kata.
      expect(find.byKey(const Key('status-chip-danger')), findsWidgets);
      expect(find.byIcon(Icons.dangerous_outlined), findsWidgets);
      expect(find.text('Bahaya'), findsWidgets);
      expect(find.byKey(const Key('status-chip-warning')), findsWidgets);
      expect(find.text('Waspada'), findsWidgets);

      for (var id = 1; id <= 5; id++) {
        expect(find.byKey(Key('detection-item-$id')), findsOneWidget);
      }
      expect(find.byKey(const Key('detection-item-6')), findsNothing);

      // Angka keyakinan tidak pernah ditampilkan di layar.
      expect(find.textContaining('%'), findsNothing);
      expect(find.textContaining('0,92'), findsNothing);
      expect(find.textContaining('92'), findsNothing);
      expect(find.textContaining('Keyakinan'), findsNothing);

      expect(find.text('Muat ulang'), findsOneWidget);
      expect(tester.takeException(), isNull);

      expect(repository.overviewCalls, 1);
      await tester.tap(find.byKey(const Key('detection-refresh')));
      await tester.pumpAndSettle();
      expect(repository.overviewCalls, 2);
    },
  );

  testWidgets('label tak dikenal tampil tanpa chip tingkat', (tester) async {
    final unknown = _event(
      2,
      label: 'tidak_dikenal',
      labelName: 'Tidak dikenal',
      level: DetectionLevels.info,
      known: false,
      count: null,
    );
    final repository = _FakeDetectionRepository(
      onOverview: (_) async => _overview(latest: [unknown], recent: [unknown]),
    );

    await pumpSection(tester, repository);
    await tester.pumpAndSettle();

    expect(find.text('Tidak dikenal'), findsWidgets);
    expect(
      find.descendant(
        of: find.byKey(const Key('detection-item-2')),
        matching: find.byType(StatusChip),
      ),
      findsNothing,
    );
    expect(
      find.descendant(
        of: find.byKey(const Key('detection-summary')),
        matching: find.byType(StatusChip),
      ),
      findsNothing,
    );
    expect(find.textContaining('ikan'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('kosong: pesan jelas tanpa angka palsu', (tester) async {
    final repository = _FakeDetectionRepository(
      onOverview: (_) async =>
          const DetectionOverview(latest: [], recent: [], hasDetections: false),
    );

    await pumpSection(tester, repository);
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('detection-empty')), findsOneWidget);
    expect(find.text('Belum ada deteksi kamera'), findsOneWidget);
    expect(find.byKey(const Key('detection-summary')), findsNothing);
    expect(find.byKey(const Key('detection-item-1')), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('galat: ErrorState dengan tombol coba lagi yang memuat ulang', (
    tester,
  ) async {
    var attempts = 0;
    final repository = _FakeDetectionRepository(
      onOverview: (_) async {
        attempts++;
        throw const NetworkException();
      },
    );

    await pumpSection(tester, repository);
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('detection-error')), findsOneWidget);
    expect(find.text('Gagal memuat data'), findsOneWidget);
    expect(find.text('Tidak dapat terhubung ke server'), findsOneWidget);

    final beforeRetry = attempts;
    await tester.tap(find.text('Coba lagi'));
    await tester.pumpAndSettle();

    expect(attempts, greaterThan(beforeRetry));
    expect(find.byKey(const Key('detection-error')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('snapshot: thumbnail membuka dialog pratinjau dan bisa ditutup', (
    tester,
  ) async {
    final event = _event(1, hasSnapshot: true);
    final repository = _FakeDetectionRepository(
      onOverview: (_) async => _overview(latest: [event], recent: [event]),
      onSnapshot: (_, _) async => _pngBytes,
    );

    await pumpSection(tester, repository);
    await tester.pumpAndSettle();

    final thumb = find.byKey(const Key('detection-thumb-summary-1'));
    expect(thumb, findsOneWidget);
    expect(tester.getSize(thumb).width, greaterThanOrEqualTo(44));
    expect(tester.getSize(thumb).height, greaterThanOrEqualTo(44));

    await tester.tap(thumb);
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('detection-snapshot-dialog')), findsOneWidget);
    expect(find.text('Snapshot Ikan Mati'), findsOneWidget);
    expect(
      find.descendant(
        of: find.byKey(const Key('detection-snapshot-dialog')),
        matching: find.byType(Image),
      ),
      findsWidgets,
    );

    await tester.tap(find.byKey(const Key('detection-snapshot-close')));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('detection-snapshot-dialog')), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'snapshot gagal dimuat menampilkan placeholder tanpa mematahkan kartu',
    (tester) async {
      final event = _event(1, hasSnapshot: true);
      final repository = _FakeDetectionRepository(
        onOverview: (_) async => _overview(latest: [event], recent: [event]),
        onSnapshot: (_, _) async => throw const NotFoundException(),
      );

      await pumpSection(tester, repository);
      await tester.pumpAndSettle();

      expect(
        find.byKey(const Key('detection-snapshot-placeholder-1')),
        findsOneWidget,
      );
      expect(find.byKey(const Key('detection-thumb-1')), findsNothing);
      expect(find.byKey(const Key('detection-summary')), findsOneWidget);
      expect(find.text('Ikan Mati'), findsWidgets);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('teks tetap utuh pada layar sempit dan font besar', (
    tester,
  ) async {
    final repository = _FakeDetectionRepository(
      onOverview: (_) async => _overview(
        latest: [_event(1)],
        recent: [
          _event(1),
          _event(
            2,
            label: 'perut_membesar',
            labelName: 'Perut Membesar',
            level: 'warning',
          ),
        ],
      ),
    );

    await pumpSection(tester, repository, width: 320, textScale: 2);
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('detection-summary')), findsOneWidget);
    expect(find.text('Ikan Mati'), findsWidgets);
    expect(find.text('Perut Membesar'), findsWidgets);
    expect(tester.takeException(), isNull);
  });
}
