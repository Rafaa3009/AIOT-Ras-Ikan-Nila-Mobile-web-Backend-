import 'dart:async';

import 'package:aiot_ras_mobile/core/errors/app_exception.dart';
import 'package:aiot_ras_mobile/core/mock/mock_repositories.dart';
import 'package:aiot_ras_mobile/core/providers/app_providers.dart';
import 'package:aiot_ras_mobile/core/screens/main_nav_screen.dart';
import 'package:aiot_ras_mobile/features/pond/screens/home_screen.dart';
import 'package:aiot_ras_mobile/features/alerts/data/alert_model.dart';
import 'package:aiot_ras_mobile/features/alerts/data/alert_repository.dart';
import 'package:aiot_ras_mobile/features/alerts/data/notification_settings_model.dart';
import 'package:aiot_ras_mobile/features/alerts/notification_settings_provider.dart';
import 'package:aiot_ras_mobile/features/alerts/services/notification_service.dart';
import 'package:aiot_ras_mobile/features/auth/data/auth_repository.dart';
import 'package:aiot_ras_mobile/features/auth/data/user_model.dart';
import 'package:aiot_ras_mobile/features/auth/screens/login_screen.dart';
import 'package:aiot_ras_mobile/theme/app_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

/// Fake NotificationService yang bisa di-trigger manual dari test.
class _FakeNotificationService implements NotificationService {
  final _controller = StreamController<InAppNotificationEvent>.broadcast(
    sync: true,
  );

  @override
  Stream<InAppNotificationEvent> get notificationStream => _controller.stream;

  @override
  NotificationSettings get settings => const NotificationSettings();

  @override
  Future<void> initialize() async {}

  @override
  Future<void> updateSettings(NotificationSettings s) async {}

  @override
  Future<void> muteForOneHour() async {}

  @override
  Future<void> unmute() async {}

  @override
  Future<void> processAlerts({
    required List<AlertModel> activeAlerts,
    List<AlertModel> resolvedAlerts = const [],
  }) async {}

  @override
  Future<void> showSystemNotification({
    required String title,
    required String body,
    required String level,
    int? pondId,
  }) async {}

  void emitAlert(InAppNotificationEvent event) => _controller.add(event);

  @override
  void dispose() {
    _controller.close();
  }
}

class _FakeAlertRepository implements AlertRepository {
  _FakeAlertRepository(this.alerts);

  final List<AlertModel> alerts;

  /// Hanya menghitung polling spanduk (perPage 60), bukan badge (perPage 100).
  int pollCount = 0;
  Object? Function(int attempt)? errorOnPoll;

  @override
  Future<({List<AlertModel> data, int lastPage, int currentPage, int total})>
  listAlerts({
    int? pondId,
    bool? activeOnly,
    int perPage = 15,
    int page = 1,
  }) async {
    if (perPage == 60) {
      pollCount++;
      final err = errorOnPoll?.call(pollCount);
      if (err != null) throw err;
    }
    final filtered = activeOnly == true
        ? alerts.where((a) => a.isActive).toList()
        : alerts;
    return (
      data: filtered,
      lastPage: 1,
      currentPage: 1,
      total: filtered.length,
    );
  }

  @override
  Future<AlertModel> markAsRead(int alertId) async => alerts.first;
}

class _SessionFakeAuthRepo implements AuthRepository {
  @override
  Future<({String token, UserModel user})> login(
    String email,
    String password,
  ) async => throw UnimplementedError();

  @override
  Future<({String token, UserModel user})> loginWithGoogle(
    String idToken,
  ) async => throw UnimplementedError();

  @override
  Future<void> logout() async {}

  @override
  Future<UserModel?> me() async => null;
}

AlertModel _alert(int id, String level) => AlertModel(
  id: id,
  pondId: 1,
  parameter: 'ph',
  level: level,
  direction: 'low',
  value: 6.2,
  message: 'Peringatan $id',
  triggeredAt: DateTime.utc(2026, 11, 19, 8).toIso8601String(),
  isActive: true,
);

AlertModel _detectionAlert(
  int id, {
  int? count = 3,
  String? lastSeen = '2026-12-09T01:30:00Z',
  String labelName = 'Ikan Mati',
  String level = 'danger',
}) => AlertModel(
  id: id,
  pondId: 1,
  type: 'detection',
  parameter: 'deteksi',
  detectionLabel: 'ikan_mati',
  detectionLabelName: labelName,
  detectionLevel: 'bahaya',
  detectionCount: count,
  detectionLastSeenAt: lastSeen,
  level: level,
  direction: 'high',
  value: 0.9,
  message: 'Terdeteksi $labelName',
  triggeredAt: DateTime.utc(2026, 12, 9, 1, 30).toIso8601String(),
  isActive: true,
);

void main() {
  setUpAll(() async {
    await initializeDateFormatting('id_ID', null);
  });

  /// Pompa MainNavScreen dengan fake repo DAN fake notification service.
  /// Mengembalikan (repo, fakeNotifService) agar test bisa trigger event manual.
  Future<(_FakeAlertRepository, _FakeNotificationService)> pumpMain(
    WidgetTester tester,
    List<AlertModel> alerts, {
    double width = 360,
    double height = 2200,
    List<Widget>? tabScreens,
  }) async {
    tester.view.physicalSize = Size(width, height);
    tester.view.devicePixelRatio = 1;
    expect(tester.view.physicalSize, Size(width, height));
    expect(tester.view.devicePixelRatio, 1);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final repo = _FakeAlertRepository(alerts);
    final fakeNotif = _FakeNotificationService();
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          pondRepositoryProvider.overrideWithValue(MockPondRepository()),
          readingRepositoryProvider.overrideWithValue(MockReadingRepository()),
          alertRepositoryProvider.overrideWithValue(repo),
          notificationServiceProvider.overrideWithValue(fakeNotif),
        ],
        child: MaterialApp(
          theme: AppTheme.light(),
          home: MainNavScreen(
            animateLiveIndicators: false,
            testTabScreens: tabScreens,
          ),
        ),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    await tester.pump(const Duration(milliseconds: 400));
    return (repo, fakeNotif);
  }

  Future<void> disposeMain(WidgetTester tester) async {
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump();
  }

  ({
    Size physicalSize,
    double devicePixelRatio,
    Size logicalSize,
    Rect scaffold,
    Rect banner,
    Rect dismissButton,
    Rect navigation,
    Rect tabContent,
  })
  bannerGeometry(WidgetTester tester) {
    final physicalSize = tester.view.physicalSize;
    final devicePixelRatio = tester.view.devicePixelRatio;
    final logicalSize = Size(
      physicalSize.width / devicePixelRatio,
      physicalSize.height / devicePixelRatio,
    );
    final scaffold = find
        .ancestor(
          of: find.byKey(const Key('main-nav-bar')),
          matching: find.byType(Scaffold),
        )
        .first;
    final banner = find.byKey(const Key('alert-banner'));
    final dismissButton = find.byKey(const Key('alert-banner-dismiss'));
    final navigation = find.byKey(const Key('main-nav-bar'));
    final tabContent = find.byType(IndexedStack).first;

    final geometry = (
      physicalSize: physicalSize,
      devicePixelRatio: devicePixelRatio,
      logicalSize: logicalSize,
      scaffold: tester.getRect(scaffold),
      banner: tester.getRect(banner),
      dismissButton: tester.getRect(dismissButton),
      navigation: tester.getRect(navigation),
      tabContent: tester.getRect(tabContent),
    );
    return geometry;
  }

  group('Widget Tests: Spanduk peringatan', () {
    testWidgets(
      'bilah navigasi terapung menampilkan label dan mempertahankan layar',
      (tester) async {
        await pumpMain(tester, [_alert(1, 'warning')]);

        for (final key in [
          'main-nav-home',
          'main-nav-history',
          'main-nav-alerts',
          'main-nav-account',
        ]) {
          expect(find.byKey(Key(key)), findsOneWidget);
        }
        expect(find.text('Beranda'), findsOneWidget);
        expect(find.text('Riwayat'), findsOneWidget);
        expect(find.text('Peringatan'), findsOneWidget);
        expect(find.text('Akun'), findsOneWidget);
        expect(find.byKey(const Key('main-nav-bar')), findsOneWidget);
        expect(find.byKey(const Key('main-nav-alerts-badge')), findsOneWidget);

        await tester.tap(find.byKey(const Key('main-nav-history')));
        await tester.pump(const Duration(milliseconds: 200));
        expect(
          find.byKey(const Key('main-nav-selected-indicator')),
          findsOneWidget,
        );
        expect(find.byType(HomeScreen, skipOffstage: false), findsOneWidget);

        await disposeMain(tester);
      },
    );

    testWidgets('tidak menampilkan spanduk untuk peringatan lama saat dibuka', (
      tester,
    ) async {
      await pumpMain(tester, [_alert(1, 'danger')]);

      expect(find.byKey(const Key('alert-banner')), findsNothing);
      await disposeMain(tester);
    });

    testWidgets('Bahaya baru tampil dan bertahan sampai ditutup', (
      tester,
    ) async {
      final (_, fakeNotif) = await pumpMain(
        tester,
        [_alert(1, 'warning')],
        height: 800,
        tabScreens: List<Widget>.generate(
          4,
          (_) => ListView(children: const [Text('Konten tab uji')]),
        ),
      );

      // Trigger event langsung melalui FakeNotificationService
      fakeNotif.emitAlert(InAppNotificationEvent(alert: _alert(2, 'danger')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 150));
      await tester.pump(const Duration(milliseconds: 150));

      expect(find.byKey(const Key('alert-banner')), findsOneWidget);
      expect(find.text('Peringatan 2'), findsOneWidget);

      // Tidak hilang sendiri setelah 9 detik (Bahaya persisten).
      await tester.pump(const Duration(seconds: 9));
      expect(find.byKey(const Key('alert-banner')), findsOneWidget);

      final geometry = bannerGeometry(tester);
      expect(geometry.physicalSize, const Size(360, 800));
      expect(geometry.devicePixelRatio, 1);
      expect(geometry.logicalSize, const Size(360, 800));
      expect(geometry.scaffold.size, geometry.logicalSize);
      expect(geometry.tabContent.height, greaterThan(0));
      expect(
        geometry.navigation.top,
        greaterThan(geometry.logicalSize.height / 2),
      );
      expect(
        geometry.logicalSize.height - geometry.navigation.bottom,
        lessThanOrEqualTo(24),
      );
      expect(geometry.banner.top, lessThan(geometry.navigation.top));
      expect(geometry.dismissButton.top, greaterThanOrEqualTo(0));
      expect(
        geometry.dismissButton.bottom,
        lessThanOrEqualTo(geometry.logicalSize.height),
      );
      expect(
        geometry.tabContent.bottom,
        lessThanOrEqualTo(geometry.navigation.top),
      );
      final dismissButton = find.byKey(const Key('alert-banner-dismiss'));
      expect(
        geometry.banner.contains(geometry.dismissButton.center),
        isTrue,
        reason:
            'Tombol tutup ${geometry.dismissButton} harus berada di dalam spanduk ${geometry.banner}',
      );
      expect(
        geometry.dismissButton.overlaps(geometry.navigation),
        isFalse,
        reason:
            'Tombol tutup ${geometry.dismissButton} bertabrakan dengan navigasi ${geometry.navigation}',
      );
      expect(geometry.dismissButton.width, greaterThanOrEqualTo(44));
      expect(tester.widget<IconButton>(dismissButton).onPressed, isNotNull);

      await tester.tap(dismissButton);
      await tester.pump(const Duration(milliseconds: 300));
      expect(find.byKey(const Key('alert-banner')), findsNothing);

      await disposeMain(tester);
    });

    testWidgets('tombol tutup spanduk tidak tertutup navigasi pada lebar 507 px', (
      tester,
    ) async {
      final (_, fakeNotif) = await pumpMain(
        tester,
        [_alert(1, 'warning')],
        width: 507,
        height: 900,
        tabScreens: List<Widget>.generate(
          4,
          (_) => ListView(children: const [Text('Konten tab uji')]),
        ),
      );

      fakeNotif.emitAlert(InAppNotificationEvent(alert: _alert(2, 'danger')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 150));
      await tester.pump(const Duration(milliseconds: 150));

      final geometry = bannerGeometry(tester);
      expect(geometry.physicalSize, const Size(507, 900));
      expect(geometry.devicePixelRatio, 1);
      expect(geometry.logicalSize, const Size(507, 900));
      expect(geometry.scaffold.size, geometry.logicalSize);
      expect(geometry.tabContent.height, greaterThan(0));
      expect(
        geometry.navigation.top,
        greaterThan(geometry.logicalSize.height / 2),
      );
      expect(
        geometry.logicalSize.height - geometry.navigation.bottom,
        lessThanOrEqualTo(24),
      );
      expect(geometry.banner.top, lessThan(geometry.navigation.top));
      expect(geometry.dismissButton.top, greaterThanOrEqualTo(0));
      expect(
        geometry.dismissButton.bottom,
        lessThanOrEqualTo(geometry.logicalSize.height),
      );
      expect(
        geometry.tabContent.bottom,
        lessThanOrEqualTo(geometry.navigation.top),
      );
      final dismissButton = find.byKey(const Key('alert-banner-dismiss'));
      expect(
        geometry.banner.contains(geometry.dismissButton.center),
        isTrue,
        reason:
            'Tombol tutup ${geometry.dismissButton} harus berada di dalam spanduk ${geometry.banner}',
      );
      expect(
        geometry.dismissButton.overlaps(geometry.navigation),
        isFalse,
        reason:
            'Tombol tutup ${geometry.dismissButton} bertabrakan dengan navigasi ${geometry.navigation}',
      );
      expect(geometry.dismissButton.width, greaterThanOrEqualTo(44));
      expect(tester.widget<IconButton>(dismissButton).onPressed, isNotNull);

      await tester.tap(dismissButton);
      await tester.pump(const Duration(milliseconds: 300));
      expect(find.byKey(const Key('alert-banner')), findsNothing);
      await disposeMain(tester);
    });

    testWidgets('kapsul tetap di dasar saat tab tidak punya konten', (
      tester,
    ) async {
      final (_, fakeNotif) = await pumpMain(
        tester,
        [_alert(1, 'warning')],
        width: 360,
        height: 800,
        tabScreens: List<Widget>.filled(4, const SizedBox.shrink()),
      );

      fakeNotif.emitAlert(InAppNotificationEvent(alert: _alert(2, 'danger')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 150));
      await tester.pump(const Duration(milliseconds: 150));

      final geometry = bannerGeometry(tester);
      expect(geometry.physicalSize, const Size(360, 800));
      expect(geometry.devicePixelRatio, 1);
      expect(geometry.logicalSize, const Size(360, 800));
      expect(geometry.scaffold.size, geometry.logicalSize);
      expect(geometry.tabContent.height, greaterThan(0));
      expect(
        geometry.navigation.top,
        greaterThan(geometry.logicalSize.height / 2),
      );
      expect(geometry.navigation.bottom, inInclusiveRange(776.0, 800.0));
      expect(
        geometry.tabContent.bottom,
        lessThanOrEqualTo(geometry.navigation.top),
      );
      expect(geometry.dismissButton.top, greaterThanOrEqualTo(0));
      expect(
        geometry.dismissButton.bottom,
        lessThanOrEqualTo(geometry.logicalSize.height),
      );
      expect(geometry.dismissButton.overlaps(geometry.navigation), isFalse);
      expect(geometry.dismissButton.width, greaterThanOrEqualTo(44));
      expect(
        tester
            .widget<IconButton>(find.byKey(const Key('alert-banner-dismiss')))
            .onPressed,
        isNotNull,
      );
      await tester.tap(find.byKey(const Key('alert-banner-dismiss')));
      await tester.pump(const Duration(milliseconds: 300));
      expect(find.byKey(const Key('alert-banner')), findsNothing);
      await disposeMain(tester);
    });

    testWidgets('peringatan yang sama tidak memicu spanduk ganda', (
      tester,
    ) async {
      final (_, fakeNotif) = await pumpMain(tester, [_alert(1, 'warning')]);

      // Emit event pertama
      fakeNotif.emitAlert(InAppNotificationEvent(alert: _alert(2, 'danger')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      expect(find.byKey(const Key('alert-banner')), findsOneWidget);

      // Emit event kedua: peringatan sama, hanya menimpa banner yang sudah ada
      fakeNotif.emitAlert(InAppNotificationEvent(alert: _alert(2, 'danger')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));

      expect(find.byKey(const Key('alert-banner')), findsOneWidget);
      expect(find.byKey(const Key('alert-banner-extra')), findsNothing);

      await disposeMain(tester);
    });

    testWidgets('Waspada hilang sendiri setelah 8 detik', (tester) async {
      final (_, fakeNotif) = await pumpMain(tester, [_alert(1, 'danger')]);

      fakeNotif.emitAlert(InAppNotificationEvent(alert: _alert(2, 'warning')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      expect(find.byKey(const Key('alert-banner')), findsOneWidget);

      await tester.pump(const Duration(seconds: 8));
      await tester.pump(const Duration(milliseconds: 300));
      expect(find.byKey(const Key('alert-banner')), findsNothing);

      await disposeMain(tester);
    });

    testWidgets('polling berhenti saat aplikasi di latar belakang', (
      tester,
    ) async {
      final (repo, _) = await pumpMain(tester, [_alert(1, 'warning')]);
      expect(repo.pollCount, 1);

      await tester.pump(const Duration(seconds: 30));
      expect(repo.pollCount, 2);

      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
      await tester.pump(const Duration(seconds: 35));
      expect(repo.pollCount, 2);

      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pump();
      expect(repo.pollCount, 3);

      await disposeMain(tester);
    });

    testWidgets(
      'polling 429 mundur (Retry-After & batas atas 240 dtk) lalu reset ke 30 dtk saat sukses',
      (tester) async {
        tester.view.physicalSize = const Size(360, 2200);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.resetPhysicalSize);
        addTearDown(tester.view.resetDevicePixelRatio);

        final repo = _FakeAlertRepository([_alert(1, 'warning')]);
        // Poll #1: 429 tanpa Retry-After (backoff 60 dtk)
        // Poll #2: 429 tanpa Retry-After (backoff 120 dtk)
        // Poll #3: 429 dengan Retry-After 500 dtk (dibatasi maks 240 dtk)
        // Poll #4: sukses -> reset kembali ke 30 dtk
        repo.errorOnPoll = (attempt) {
          if (attempt == 1 || attempt == 2) {
            return const TooManyRequestsException();
          }
          if (attempt == 3) {
            return const TooManyRequestsException(
              retryAfter: Duration(seconds: 500),
            );
          }
          return null;
        };

        final fakeNotif = _FakeNotificationService();
        await tester.pumpWidget(
          ProviderScope(
            overrides: [
              pondRepositoryProvider.overrideWithValue(MockPondRepository()),
              readingRepositoryProvider.overrideWithValue(
                MockReadingRepository(),
              ),
              alertRepositoryProvider.overrideWithValue(repo),
              notificationServiceProvider.overrideWithValue(fakeNotif),
            ],
            child: MaterialApp(
              theme: AppTheme.light(),
              home: const MainNavScreen(animateLiveIndicators: false),
            ),
          ),
        );
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 400));
        expect(repo.pollCount, 1);

        // Belum polling di detik ke-30; poll #2 terjadi di detik ke-60
        await tester.pump(const Duration(seconds: 59));
        expect(repo.pollCount, 1);
        await tester.pump(const Duration(seconds: 1));
        await tester.pump(const Duration(milliseconds: 100));
        expect(repo.pollCount, 2);

        // Poll #3 terjadi di detik ke-120
        await tester.pump(const Duration(seconds: 119));
        expect(repo.pollCount, 2);
        await tester.pump(const Duration(seconds: 1));
        await tester.pump(const Duration(milliseconds: 100));
        expect(repo.pollCount, 3);

        // Poll #4 dibatasi maks 240 dtk (meski Retry-After: 500)
        await tester.pump(const Duration(seconds: 239));
        expect(repo.pollCount, 3);
        await tester.pump(const Duration(seconds: 1));
        await tester.pump(const Duration(milliseconds: 100));
        expect(repo.pollCount, 4);

        // Setelah sukses, reset kembali ke 30 dtk
        await tester.pump(const Duration(seconds: 30));
        expect(repo.pollCount, 5);

        await disposeMain(tester);
      },
    );

    testWidgets(
      'polling 401 menghentikan timer dan keluar ke LoginScreen satu kali',
      (tester) async {
        tester.view.physicalSize = const Size(360, 2200);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.resetPhysicalSize);
        addTearDown(tester.view.resetDevicePixelRatio);

        final repo = _FakeAlertRepository([_alert(1, 'warning')]);
        repo.errorOnPoll = (_) => const UnauthorizedException();

        final fakeNotif = _FakeNotificationService();
        await tester.pumpWidget(
          ProviderScope(
            overrides: [
              authRepositoryProvider.overrideWithValue(_SessionFakeAuthRepo()),
              pondRepositoryProvider.overrideWithValue(MockPondRepository()),
              readingRepositoryProvider.overrideWithValue(
                MockReadingRepository(),
              ),
              alertRepositoryProvider.overrideWithValue(repo),
              notificationServiceProvider.overrideWithValue(fakeNotif),
            ],
            child: Consumer(
              builder: (context, ref, _) => MaterialApp(
                navigatorKey: ref.watch(rootNavigatorKeyProvider),
                theme: AppTheme.light(),
                home: const MainNavScreen(animateLiveIndicators: false),
              ),
            ),
          ),
        );

        await tester.pump();
        await tester.pump(const Duration(milliseconds: 400));
        expect(repo.pollCount, 1);
        expect(find.byType(LoginScreen), findsOneWidget);

        // Timer tidak boleh jalan lagi setelah 401
        await tester.pump(const Duration(seconds: 60));
        expect(repo.pollCount, 1);

        await disposeMain(tester);
      },
    );

    testWidgets(
      'spanduk deteksi menampilkan label, jumlah, dan waktu terakhir',
      (tester) async {
        final (_, fakeNotif) = await pumpMain(tester, [_alert(1, 'warning')]);

        fakeNotif.emitAlert(InAppNotificationEvent(alert: _detectionAlert(2)));
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 150));
        await tester.pump(const Duration(milliseconds: 150));

        final banner = find.byKey(const Key('alert-banner'));
        expect(banner, findsOneWidget);
        expect(
          find.descendant(
            of: banner,
            matching: find.text('Deteksi kamera: Ikan Mati (3 ikan)'),
          ),
          findsOneWidget,
        );
        expect(
          find.descendant(
            of: banner,
            matching: find.text('Terakhir terlihat 9 Des 2026, 08:30 WIB'),
          ),
          findsOneWidget,
        );
        expect(find.textContaining('0,9'), findsNothing);

        await disposeMain(tester);
      },
    );

    testWidgets('spanduk deteksi menyembunyikan jumlah dan waktu yang null', (
      tester,
    ) async {
      final (_, fakeNotif) = await pumpMain(tester, [_alert(1, 'warning')]);

      fakeNotif.emitAlert(
        InAppNotificationEvent(
          alert: _detectionAlert(2, count: null, lastSeen: null),
        ),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 150));
      await tester.pump(const Duration(milliseconds: 150));

      final banner = find.byKey(const Key('alert-banner'));
      expect(banner, findsOneWidget);
      expect(
        find.descendant(
          of: banner,
          matching: find.text('Deteksi kamera: Ikan Mati'),
        ),
        findsOneWidget,
      );
      expect(
        find.descendant(of: banner, matching: find.textContaining('ikan')),
        findsNothing,
      );
      expect(
        find.descendant(
          of: banner,
          matching: find.textContaining('Terakhir terlihat'),
        ),
        findsNothing,
      );
      expect(
        find.descendant(of: banner, matching: find.textContaining('null')),
        findsNothing,
      );

      await disposeMain(tester);
    });

    testWidgets('spanduk deteksi memakai WIB untuk offset +07:00', (
      tester,
    ) async {
      final (_, fakeNotif) = await pumpMain(tester, [_alert(1, 'warning')]);

      fakeNotif.emitAlert(
        InAppNotificationEvent(
          alert: _detectionAlert(2, lastSeen: '2026-12-09T08:30:00+07:00'),
        ),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 150));
      await tester.pump(const Duration(milliseconds: 150));

      final banner = find.byKey(const Key('alert-banner'));
      expect(
        find.descendant(
          of: banner,
          matching: find.text('Terakhir terlihat 9 Des 2026, 08:30 WIB'),
        ),
        findsOneWidget,
      );

      await disposeMain(tester);
    });
  });
}
