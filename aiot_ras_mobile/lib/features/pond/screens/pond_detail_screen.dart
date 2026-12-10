import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/constants/app_strings.dart';
import '../../../core/constants/app_motion.dart';
import '../../../core/constants/sensor_constants.dart';
import '../../../core/errors/app_exception.dart';
import '../../../core/utils/date_formatter.dart';
import '../../../core/utils/number_formatter.dart';
import '../../../core/utils/status_utils.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../shared/widgets/app_page.dart';
import '../../../shared/widgets/parameter_card.dart';
import '../../../shared/widgets/skeleton_box.dart';
import '../../../shared/widgets/status_banner.dart';
import '../../../theme/app_theme.dart';
import '../../readings/data/reading_model.dart';
import '../../readings/reading_providers.dart';
import '../../readings/screens/history_screen.dart';
import '../data/pond_model.dart';
import '../detection_providers.dart';
import '../forecast_providers.dart';
import '../widgets/detection_section.dart';
import '../widgets/forecast_section.dart';

enum _DetailRange { hours6, hours24, days7 }

/// Detail kolam (DESIGN.md 6.4/6.5/7): spanduk status penuh lebar, lalu kartu
/// parameter dua kolom berisi nilai, rentang dari `thresholds`, bilah posisi,
/// sparkline 24 jam, dan waktu pembacaan.
class PondDetailScreen extends ConsumerStatefulWidget {
  const PondDetailScreen({
    super.key,
    required this.pond,
    this.nowProvider,
  });

  final PondModel pond;
  final DateTime Function()? nowProvider;

  @override
  ConsumerState<PondDetailScreen> createState() => _PondDetailScreenState();
}

class _PondDetailScreenState extends ConsumerState<PondDetailScreen> {
  /// Batas awal sparkline 24 jam. Dihitung sekali per muat/segarkan agar
  /// `SeriesParams` stabil dan tidak memicu permintaan berulang.
  late String _sparklineFrom;
  late String _sparklineTo;
  _DetailRange _range = _DetailRange.hours24;

  @override
  void initState() {
    super.initState();
    _sparklineFrom = _computeFrom();
  }

  String _computeFrom() {
    final now = (widget.nowProvider?.call() ?? DateTime.now()).toUtc();
    final span = switch (_range) {
      _DetailRange.hours6 => const Duration(hours: 6),
      _DetailRange.hours24 => const Duration(hours: 24),
      _DetailRange.days7 => const Duration(days: 7),
    };
    final since = now.subtract(span);
    final rounded = DateTime.utc(
      since.year,
      since.month,
      since.day,
      since.hour,
      (since.minute ~/ 5) * 5,
    );
    _sparklineTo = now.toIso8601String();
    return rounded.toIso8601String();
  }

  Future<void> _refresh() async {
    setState(() => _sparklineFrom = _computeFrom());
    ref.invalidate(latestReadingProvider(widget.pond.id));
    ref.invalidate(thresholdsProvider);
    ref.invalidate(forecastProvider(widget.pond.id));
    ref.invalidate(detectionProvider(widget.pond.id));
    await ref.read(latestReadingProvider(widget.pond.id).future);
  }

  void _selectRange(_DetailRange range) {
    if (_range == range) return;
    unawaited(AppHaptics.selectionClick());
    setState(() {
      _range = range;
      _sparklineFrom = _computeFrom();
    });
  }

  String _statusOf(LatestReadingResponse? latest) {
    if (latest == null) return widget.pond.displayStatus;
    if (latest.recordedAt == null) return StatusLevels.noData;
    if (latest.deviceOffline) return StatusLevels.offline;
    return worstStatus(
          latest.parameters.values.map(
            (p) => p.value == null ? null : p.status,
          ),
        ) ??
        StatusLevels.normal;
  }

  List<ParameterReading> _problems(
    LatestReadingResponse? latest,
    String level,
  ) {
    if (latest == null) return const [];
    return latest.parameters.values
        .where((p) => p.value != null && p.status == level)
        .toList();
  }

  @override
  Widget build(BuildContext context) {
    final latestAsync = ref.watch(latestReadingProvider(widget.pond.id));
    final thresholdsAsync = ref.watch(thresholdsProvider);
    final t = context.tokens;
    final theme = Theme.of(context);
    final latest = latestAsync.value;
    final status = _statusOf(latest);

    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(widget.pond.name, maxLines: 1, overflow: TextOverflow.ellipsis),
            if (widget.pond.location.isNotEmpty)
              Text(
                widget.pond.location,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.bodySmall?.copyWith(color: t.muted),
              ),
          ],
        ),
        actions: [
          if (latest != null)
            Padding(
              padding: const EdgeInsets.only(right: 12),
              child: Center(child: StatusChip(level: status)),
            ),
        ],
      ),
      body: SafeArea(
        child: AppPage(
          child: latestAsync.when(
            data: (data) {
              final level = _statusOf(data);
              final offline = level == StatusLevels.offline;
              final thresholds = thresholdsAsync.value ?? const [];
              final recordedAt = data.recordedAt;

              return RefreshIndicator(
                onRefresh: _refresh,
                child: ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
                  children: [
                    StatusBanner(
                      level: level,
                      title: _bannerTitle(level, data),
                      description: _bannerDescription(level, data),
                    ),
                    const SizedBox(height: 12),
                    Wrap(
                      key: const Key('detail-range-controls'),
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        _rangeChip(AppStrings.range6h, '6h', _DetailRange.hours6),
                        _rangeChip(AppStrings.range24h, '24h', _DetailRange.hours24),
                        _rangeChip(AppStrings.range7d, '7d', _DetailRange.days7),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Row(
                      children: [
                        Icon(
                          offline
                              ? Icons.wifi_off_outlined
                              : (data.deviceOffline
                                    ? Icons.wifi_off_outlined
                                    : Icons.wifi),
                          size: 14,
                          color: t.muted,
                        ),
                        const SizedBox(width: 4),
                        Text(
                          data.deviceOffline
                              ? AppStrings.offline
                              : AppStrings.online,
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: t.muted,
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            DateFormatter.updateLine(
                              recordedAt,
                              offline: offline,
                            ),
                            key: const Key('detail-updated-line'),
                            style: theme.textTheme.bodySmall?.copyWith(
                              color: t.muted,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 14),
                    LayoutBuilder(
                      builder: (context, constraints) {
                        final twoColumns = MediaQuery.sizeOf(context).width >= 360;
                        final cardWidth = twoColumns
                            ? (constraints.maxWidth - 12) / 2
                            : constraints.maxWidth;
                        return Wrap(
                          spacing: 12,
                          runSpacing: 12,
                          children: [
                            for (final meta in SensorConstants.parameters)
                              SizedBox(
                                width: cardWidth,
                                child: ParameterCard(
                                  meta: meta,
                                  reading: data.parameters[meta.key],
                                  threshold: thresholds
                                      .where((th) => th.parameter == meta.key)
                                      .firstOrNull,
                                  sparkline: recordedAt == null
                                      ? null
                                      : ref
                                            .watch(
                                              seriesProvider(
                                                SeriesParams(
                                                  pondId: widget.pond.id,
                                                  parameter: meta.key,
                                                  bucket: _range == _DetailRange.days7
                                                      ? 'day'
                                                      : 'hour',
                                                  from: _sparklineFrom,
                                                  to: _sparklineTo,
                                                ),
                                              ),
                                            )
                                            .value
                                            ?.data,
                                  recordedAt: recordedAt,
                                  offline: offline,
                                  onTap: () => Navigator.of(context).push(
                                    MaterialPageRoute<void>(
                                      builder: (_) => HistoryScreen(
                                        initialPondId: widget.pond.id,
                                        initialParameter: meta.key,
                                        nowProvider: widget.nowProvider,
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                          ],
                        );
                      },
                    ),
                    const SizedBox(height: 16),
                    ForecastSection(pondId: widget.pond.id),
                    const SizedBox(height: 16),
                    DetectionSection(pondId: widget.pond.id),
                  ],
                ),
              );
            },
            loading: () => const _DetailSkeleton(),
            error: (err, _) => Center(
              child: ErrorState(
                onRetry: _refresh,
                detail: err is AppException
                    ? err.message
                    : 'Tidak dapat memuat detail kolam.',
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _rangeChip(String label, String key, _DetailRange range) =>
      ChoiceChip(
        key: Key('detail-range-$key'),
        label: Text(label),
        selected: _range == range,
        onSelected: (_) => _selectRange(range),
      );

  String _bannerTitle(String level, LatestReadingResponse data) {
    if (level == StatusLevels.noData) return AppStrings.noData;
    if (level == StatusLevels.offline) return 'Perangkat offline';
    if (level == StatusLevels.danger) {
      final problems = _problems(data, StatusLevels.danger);
      if (problems.isEmpty) return 'Bahaya';
      final first = problems.first;
      return 'Bahaya: ${_messageFor(first)}';
    }
    if (level == StatusLevels.warning) {
      final count = _problems(data, StatusLevels.warning).length;
      return count <= 1
          ? '1 parameter perlu perhatian'
          : '$count parameter perlu perhatian';
    }
    return 'Semua parameter normal';
  }

  String _messageFor(ParameterReading reading) {
    final unit = reading.unit.isEmpty || reading.unit == 'pH'
        ? ''
        : ' ${reading.unit}';
    final meta = SensorConstants.parameters
        .where((item) => item.label == reading.label)
        .firstOrNull;
    final value = NumberFormatter.trim(
      reading.value,
      maxDecimals: meta?.decimalPlaces ?? 2,
    );
    final direction = reading.direction == 'low'
        ? 'terlalu rendah'
        : (reading.direction == 'high' ? 'terlalu tinggi' : 'di luar batas');
    return '${reading.label} $direction ($value$unit)';
  }

  String _bannerDescription(String level, LatestReadingResponse data) {
    if (level == StatusLevels.noData) {
      return 'Data terakhir dari perangkat belum pernah diterima.';
    }
    if (level == StatusLevels.offline) {
      final time = data.recordedAt == null
          ? '-'
          : DateFormatter.formatTime(data.recordedAt);
      return 'Data terakhir $time · ${DateFormatter.relative(data.recordedAt)}. Nilai di bawah adalah bacaan terakhir.';
    }
    if (level == StatusLevels.danger) {
      final extra = _problems(data, StatusLevels.danger).length - 1;
      return extra > 0
          ? 'Nilai di luar batas aman. +$extra masalah lain.'
          : 'Nilai di luar batas aman. Segera periksa kolam.';
    }
    if (level == StatusLevels.warning) {
      return 'Masih dalam batas aman, tetapi perlu dipantau.';
    }
    return 'Enam parameter berada dalam rentang yang disarankan.';
  }
}

class _DetailSkeleton extends StatelessWidget {
  const _DetailSkeleton();

  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
      children: const [
        SkeletonBox(height: 84, radius: 16),
        SizedBox(height: 12),
        SkeletonBox(width: 200, height: 12),
        SizedBox(height: 16),
        Row(
          children: [
            Expanded(child: SkeletonBox(height: 210, radius: 16)),
            SizedBox(width: 12),
            Expanded(child: SkeletonBox(height: 210, radius: 16)),
          ],
        ),
        SizedBox(height: 12),
        Row(
          children: [
            Expanded(child: SkeletonBox(height: 210, radius: 16)),
            SizedBox(width: 12),
            Expanded(child: SkeletonBox(height: 210, radius: 16)),
          ],
        ),
        SizedBox(height: 12),
        Row(
          children: [
            Expanded(child: SkeletonBox(height: 210, radius: 16)),
            SizedBox(width: 12),
            Expanded(child: SkeletonBox(height: 210, radius: 16)),
          ],
        ),
      ],
    );
  }
}
