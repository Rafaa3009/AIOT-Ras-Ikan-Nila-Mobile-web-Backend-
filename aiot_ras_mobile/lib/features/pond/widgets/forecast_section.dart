import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/constants/sensor_constants.dart';
import '../../../core/errors/app_exception.dart';
import '../../../core/providers/app_providers.dart';
import '../../../core/utils/date_formatter.dart';
import '../../../core/utils/number_formatter.dart';
import '../../../shared/widgets/skeleton_box.dart';
import '../../../theme/app_theme.dart';
import '../../admin/screens/admin_thresholds_screen.dart';
import '../data/forecast_model.dart';
import '../forecast_providers.dart';

const String forecastDisclaimer =
    'Ini adalah perkiraan, bukan kepastian. Konfirmasi kondisi kolam secara '
    'langsung sebelum bertindak.';

/// Kartu "Prediksi AI" di Detail Kolam.
///
/// Kerangka kartu selalu tampil; data diambil dari endpoint forecast memakai
/// sesi yang sama dengan layar lain. Tidak ada klaim akurasi di sini.
class ForecastSection extends ConsumerStatefulWidget {
  const ForecastSection({super.key, required this.pondId});

  final int pondId;

  @override
  ConsumerState<ForecastSection> createState() => _ForecastSectionState();
}

class _ForecastSectionState extends ConsumerState<ForecastSection> {
  bool _requesting = false;

  Future<void> _reload() async {
    if (_requesting) return;
    if (ref.read(forecastProvider(widget.pondId)).isLoading) return;

    setState(() => _requesting = true);
    ref.invalidate(forecastProvider(widget.pondId));
    try {
      await ref.read(forecastProvider(widget.pondId).future);
    } catch (_) {
      // Galat sudah ditampilkan oleh keadaan error di bawah.
    } finally {
      if (mounted) setState(() => _requesting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final forecast = ref.watch(forecastProvider(widget.pondId));
    final isAdmin = ref.watch(authProvider).user?.role == 'admin';
    final busy = _requesting || forecast.isLoading;

    return Container(
      key: const Key('forecast-section'),
      decoration: BoxDecoration(
        color: t.surface,
        borderRadius: BorderRadius.circular(AppTheme.radiusCard),
        border: Border.all(color: t.border),
      ),
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(
                  color: t.primaryTint,
                  shape: BoxShape.circle,
                ),
                child: Icon(
                  Icons.insights_outlined,
                  size: 20,
                  color: t.primary,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Semantics(
                  header: true,
                  child: Text(
                    'Prediksi AI',
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ),
              ),
              _ForecastRefreshButton(busy: busy, onPressed: _reload),
            ],
          ),
          const SizedBox(height: 2),
          Text(
            forecast.value?.disclaimer ?? forecastDisclaimer,
            key: const Key('forecast-disclaimer'),
            style: Theme.of(
              context,
            ).textTheme.labelSmall?.copyWith(color: t.muted),
          ),
          const SizedBox(height: 12),
          forecast.when(
            loading: () => const _ForecastLoading(),
            error: (error, _) => _ForecastError(
              message: error is AppException
                  ? error.message
                  : 'Tidak dapat memuat prediksi.',
              onRetry: _reload,
            ),
            data: (data) => _ForecastBody(
              data: data,
              isAdmin: isAdmin,
              onOpenThresholds: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => const AdminThresholdsScreen(),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Tombol segarkan: teks "Segarkan" pada skala teks normal, ikon bertooltip
/// pada skala teks besar agar kepala kartu tidak meluber.
class _ForecastRefreshButton extends StatelessWidget {
  const _ForecastRefreshButton({required this.busy, required this.onPressed});

  final bool busy;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final showLabel = MediaQuery.textScalerOf(context).scale(14) <= 16.5;
    final icon = busy
        ? const SizedBox(
            width: 16,
            height: 16,
            child: CircularProgressIndicator(strokeWidth: 2),
          )
        : const Icon(Icons.refresh, size: 18);

    if (!showLabel) {
      return IconButton(
        key: const Key('forecast-refresh'),
        onPressed: busy ? null : onPressed,
        tooltip: 'Segarkan prediksi',
        style: IconButton.styleFrom(minimumSize: const Size(44, 44)),
        icon: icon,
      );
    }

    return TextButton.icon(
      key: const Key('forecast-refresh'),
      onPressed: busy ? null : onPressed,
      style: TextButton.styleFrom(
        minimumSize: const Size(44, 44),
        padding: const EdgeInsets.symmetric(horizontal: 8),
      ),
      icon: icon,
      label: const Text('Segarkan'),
    );
  }
}

class _ForecastLoading extends StatelessWidget {
  const _ForecastLoading();

  @override
  Widget build(BuildContext context) {
    return const Column(
      key: Key('forecast-loading'),
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SkeletonBox(width: 180, height: 26, radius: 999),
        SizedBox(height: 10),
        SkeletonBox(width: 220, height: 12),
        SizedBox(height: 12),
        SkeletonBox(height: 74, radius: 12),
        SizedBox(height: 8),
        SkeletonBox(height: 74, radius: 12),
      ],
    );
  }
}

class _ForecastError extends StatelessWidget {
  const _ForecastError({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);

    return Semantics(
      liveRegion: true,
      child: Container(
        key: const Key('forecast-error'),
        width: double.infinity,
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: t.dangerContainer,
          borderRadius: BorderRadius.circular(AppTheme.radiusTile),
          border: Border.all(color: t.dangerColor.withValues(alpha: 0.35)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(Icons.cloud_off_outlined, size: 18, color: t.dangerOn),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    'Prediksi tidak dapat dimuat',
                    style: theme.textTheme.titleSmall?.copyWith(
                      color: t.dangerOn,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              message,
              style: theme.textTheme.bodySmall?.copyWith(color: t.dangerOn),
            ),
            const SizedBox(height: 8),
            TextButton.icon(
              key: const Key('forecast-retry'),
              onPressed: onRetry,
              style: TextButton.styleFrom(
                minimumSize: const Size(44, 44),
                foregroundColor: t.dangerOn,
              ),
              icon: const Icon(Icons.refresh, size: 18),
              label: const Text('Coba lagi'),
            ),
          ],
        ),
      ),
    );
  }
}

class _ForecastBody extends StatelessWidget {
  const _ForecastBody({
    required this.data,
    required this.isAdmin,
    required this.onOpenThresholds,
  });

  final ForecastResponse data;
  final bool isAdmin;
  final VoidCallback onOpenThresholds;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);
    final parameters = _orderedParameters(data.parameters);
    final missingThreshold = parameters
        .where((p) => p.status == ForecastStatuses.ambangBelumDiatur)
        .map((p) => _labelFor(p))
        .toList();

    if (data.status == ForecastStatuses.dataTidakCukup) {
      return _ForecastEmpty(
        message:
            data.statusReason ??
            'Prediksi membutuhkan lebih banyak pembacaan sensor.',
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          container: true,
          label:
              'Status prediksi ${_statusWord(data.status)}. '
              'Dibuat ${_generatedText(data.generatedAt)}. '
              'Model ${_modelText(data.model)}. '
              '${data.disclaimer ?? forecastDisclaimer}',
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Wrap(
                spacing: 8,
                runSpacing: 6,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  _ForecastChip(
                    key: const Key('forecast-status-chip'),
                    kind: data.status,
                  ),
                  Text(
                    'Dibuat ${_generatedText(data.generatedAt)}',
                    style: theme.textTheme.bodySmall?.copyWith(color: t.muted),
                  ),
                  Text(
                    'Model ${_modelText(data.model)}',
                    style: theme.textTheme.bodySmall?.copyWith(color: t.muted),
                  ),
                ],
              ),
            ],
          ),
        ),
        if (data.status == ForecastStatuses.tidakDikenal) ...[
          const SizedBox(height: 10),
          _InfoNote(
            text:
                'Status prediksi tidak dikenali. Menampilkan data yang '
                'tersedia.',
          ),
        ],
        if (data.status == ForecastStatuses.ambangBelumDiatur ||
            missingThreshold.isNotEmpty) ...[
          const SizedBox(height: 10),
          _ThresholdNote(
            data: data,
            missingLabels: missingThreshold,
            isAdmin: isAdmin,
            onOpenThresholds: onOpenThresholds,
          ),
        ],
        if (parameters.isNotEmpty) ...[
          const SizedBox(height: 12),
          for (final parameter in parameters)
            _ForecastParameterTile(parameter: parameter, horizon: data.horizonHours),
        ],
        if (data.recommendations.isNotEmpty) ...[
          const SizedBox(height: 12),
          Divider(color: t.border),
          const SizedBox(height: 8),
          Semantics(
            header: true,
            child: Text(
              'Rekomendasi Tindakan',
              style: theme.textTheme.titleSmall,
            ),
          ),
          const SizedBox(height: 8),
          for (var i = 0; i < math.min(3, data.recommendations.length); i++)
            Padding(
              padding: EdgeInsets.only(
                bottom: i == math.min(3, data.recommendations.length) - 1
                    ? 0
                    : 8,
              ),
              child: _RecommendationTile(
                key: Key('forecast-recommendation-$i'),
                recommendation: data.recommendations[i],
              ),
            ),
        ],
      ],
    );
  }

  static List<ForecastParameter> _orderedParameters(
    Map<String, ForecastParameter> parameters,
  ) {
    final list = <ForecastParameter>[];
    for (final meta in SensorConstants.parameters) {
      final parameter = parameters[meta.key];
      if (parameter != null) list.add(parameter);
    }
    // Parameter tambahan yang tidak dikenal tetap ditampilkan di akhir.
    for (final entry in parameters.entries) {
      if (SensorConstants.findByKey(entry.key) == null) {
        list.add(entry.value);
      }
    }
    return list;
  }
}

class _ForecastEmpty extends StatelessWidget {
  const _ForecastEmpty({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);

    return Semantics(
      liveRegion: true,
      child: Container(
        key: const Key('forecast-empty'),
        width: double.infinity,
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: t.surfaceAlt,
          borderRadius: BorderRadius.circular(AppTheme.radiusTile),
          border: Border.all(color: t.border),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(Icons.schedule, size: 18, color: t.offlineOn),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    'Data belum cukup',
                    style: theme.textTheme.titleSmall?.copyWith(
                      color: t.offlineOn,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 6),
            Text(
              message,
              style: theme.textTheme.bodySmall?.copyWith(color: t.muted),
            ),
            const SizedBox(height: 6),
            Text(
              'Prediksi akan tersedia setelah perangkat mengirim lebih banyak '
              'pembacaan.',
              style: theme.textTheme.bodySmall?.copyWith(color: t.muted),
            ),
          ],
        ),
      ),
    );
  }
}

class _ThresholdNote extends StatelessWidget {
  const _ThresholdNote({
    required this.data,
    required this.missingLabels,
    required this.isAdmin,
    required this.onOpenThresholds,
  });

  final ForecastResponse data;
  final List<String> missingLabels;
  final bool isAdmin;
  final VoidCallback onOpenThresholds;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);
    final message = data.statusReason ??
        (missingLabels.isEmpty
            ? 'Ambang batas belum diatur, waktu melewati ambang belum bisa '
                  'diperkirakan.'
            : 'Ambang batas belum diatur untuk: ${missingLabels.join(', ')}.');

    return Container(
      key: const Key('forecast-threshold-note'),
      width: double.infinity,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: t.warningContainer,
        borderRadius: BorderRadius.circular(AppTheme.radiusTile),
        border: Border.all(color: t.warningColor.withValues(alpha: 0.35)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(Icons.warning_amber_outlined, size: 18, color: t.warningOn),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  message,
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: t.warningOn,
                  ),
                ),
              ),
            ],
          ),
          if (isAdmin) ...[
            const SizedBox(height: 4),
            TextButton.icon(
              key: const Key('forecast-threshold-link'),
              onPressed: onOpenThresholds,
              style: TextButton.styleFrom(
                minimumSize: const Size(44, 44),
                foregroundColor: t.warningOn,
              ),
              icon: const Icon(Icons.tune, size: 18),
              label: const Text('Atur ambang batas'),
            ),
          ],
        ],
      ),
    );
  }
}

class _InfoNote extends StatelessWidget {
  const _InfoNote({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: t.primaryTint,
        borderRadius: BorderRadius.circular(AppTheme.radiusTile),
      ),
      child: Text(
        text,
        style: Theme.of(
          context,
        ).textTheme.bodySmall?.copyWith(color: t.primary),
      ),
    );
  }
}

class _ForecastParameterTile extends StatelessWidget {
  const _ForecastParameterTile({
    required this.parameter,
    required this.horizon,
  });

  final ForecastParameter parameter;
  final int horizon;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);
    final meta = SensorConstants.findByKey(parameter.key);
    final label = _labelFor(parameter, meta);
    final unit = parameter.unit.isNotEmpty
        ? parameter.unit
        : (meta?.unit ?? '');
    final decimals = meta?.decimalPlaces ?? 2;
    final isInsufficient =
        parameter.status == ForecastStatuses.dataTidakCukup;

    return Container(
      key: Key('forecast-parameter-${parameter.key}'),
      width: double.infinity,
      margin: const EdgeInsets.only(top: 8),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: t.surfaceAlt,
        borderRadius: BorderRadius.circular(AppTheme.radiusTile),
        border: Border.all(color: t.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(meta?.icon ?? Icons.analytics_outlined, size: 18, color: t.primary),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  label,
                  style: theme.textTheme.titleSmall,
                  maxLines: 2,
                ),
              ),
              if (parameter.status != ForecastStatuses.normal &&
                  parameter.status != ForecastStatuses.tidakDikenal)
                _ForecastChip(
                  key: Key('forecast-param-chip-${parameter.key}'),
                  kind: parameter.status,
                  compact: true,
                ),
            ],
          ),
          if (isInsufficient) ...[
            const SizedBox(height: 6),
            Text(
              parameter.reason ??
                  'Data belum cukup untuk parameter ini.',
              style: theme.textTheme.bodySmall?.copyWith(color: t.muted),
            ),
          ] else ...[
            const SizedBox(height: 8),
            Wrap(
              spacing: 18,
              runSpacing: 6,
              children: [
                _ValueBlock(
                  label: 'Sekarang',
                  value: _valueText(parameter.current, decimals, unit),
                ),
                _ValueBlock(
                  label: 'Perkiraan ${_horizonText(horizon)}',
                  value: _valueText(
                    parameter.lastPrediction?.value,
                    decimals,
                    unit,
                  ),
                ),
              ],
            ),
            if (parameter.trend != null &&
                parameter.trend != ForecastTrends.tidakDikenal) ...[
              const SizedBox(height: 6),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(
                    _trendIcon(parameter.trend!),
                    size: 16,
                    color: t.muted,
                  ),
                  const SizedBox(width: 4),
                  Expanded(
                    child: Text(
                      'Arah: ${_trendWord(parameter.trend!)}',
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: t.muted,
                      ),
                    ),
                  ),
                ],
              ),
            ],
            const SizedBox(height: 4),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(Icons.schedule, size: 16, color: t.muted),
                const SizedBox(width: 4),
                Expanded(
                  child: Text(
                    _etaText(parameter, horizon, decimals, unit),
                    key: Key('forecast-eta-${parameter.key}'),
                    style: theme.textTheme.bodySmall?.copyWith(color: t.muted),
                  ),
                ),
              ],
            ),
            if (parameter.anomaly.isAnomaly) ...[
              const SizedBox(height: 6),
              _AnomalyBadge(kind: parameter.anomaly.kind),
            ],
            if (parameter.predictions.where((p) => p.hasValue).length >= 2)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: _ForecastChart(
                  parameter: parameter,
                  decimals: decimals,
                  unit: unit,
                ),
              ),
          ],
        ],
      ),
    );
  }

  static String _labelFor(ForecastParameter parameter, SensorMeta? meta) {
    if (parameter.label.isNotEmpty) return parameter.label;
    return meta?.label ?? parameter.key;
  }
}

class _ValueBlock extends StatelessWidget {
  const _ValueBlock({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          label,
          style: theme.textTheme.labelSmall?.copyWith(color: t.muted),
        ),
        const SizedBox(height: 2),
        Text(
          value,
          style: theme.textTheme.titleSmall?.copyWith(
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
      ],
    );
  }
}

class _AnomalyBadge extends StatelessWidget {
  const _AnomalyBadge({this.kind});

  final String? kind;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);
    final kindLabel = switch (kind) {
      'spike' => 'lonjakan mendadak',
      'trend' => 'perubahan bertahap',
      _ => 'pola tidak biasa',
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: t.warningContainer,
        borderRadius: BorderRadius.circular(AppTheme.radiusChip),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            Icons.warning_amber_outlined,
            size: 14,
            color: t.warningOn,
          ),
          const SizedBox(width: 4),
          Flexible(
            child: Text(
              'Anomali: $kindLabel',
              style: theme.textTheme.labelMedium?.copyWith(
                color: t.warningOn,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _RecommendationTile extends StatelessWidget {
  const _RecommendationTile({super.key, required this.recommendation});

  final ForecastRecommendation recommendation;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: t.surfaceAlt,
        borderRadius: BorderRadius.circular(AppTheme.radiusTile),
        border: Border.all(color: t.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _ForecastChip(kind: recommendation.level),
          if (recommendation.message != null) ...[
            const SizedBox(height: 6),
            Text(
              recommendation.message!,
              style: theme.textTheme.bodyMedium?.copyWith(
                fontWeight: FontWeight.w600,
              ),
            ),
          ],
          if (recommendation.reason != null) ...[
            const SizedBox(height: 2),
            Text(
              recommendation.reason!,
              style: theme.textTheme.bodySmall?.copyWith(color: t.muted),
            ),
          ],
        ],
      ),
    );
  }
}

class _ForecastChart extends StatelessWidget {
  const _ForecastChart({
    required this.parameter,
    required this.decimals,
    required this.unit,
  });

  final ForecastParameter parameter;
  final int decimals;
  final String unit;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final last = parameter.lastPrediction;
    final current = parameter.current ?? parameter.predictions.first.value;
    final label = _labelFor(parameter);
    final start = _valueText(current, decimals, unit);
    final end = _valueText(last?.value, decimals, unit);
    final band = (last?.lower != null && last?.upper != null)
        ? ' Pita ketidakpastian ${_valueText(last!.lower, decimals, unit)} '
              'sampai ${_valueText(last.upper, decimals, unit)}.'
        : '';

    return Semantics(
      label: 'Grafik perkiraan $label dari $start menuju $end.$band',
      child: SizedBox(
        height: 76,
        width: double.infinity,
        child: CustomPaint(
          key: Key('forecast-chart-${parameter.key}'),
          painter: _ForecastChartPainter(
            predictions: parameter.predictions,
            current: current,
            lineColor: t.primary,
            bandColor: t.chartNormalBand,
          ),
        ),
      ),
    );
  }

  String _labelFor(ForecastParameter parameter) {
    if (parameter.label.isNotEmpty) return parameter.label;
    return SensorConstants.findByKey(parameter.key)?.label ?? parameter.key;
  }
}

class _ForecastChartPainter extends CustomPainter {
  _ForecastChartPainter({
    required this.predictions,
    required this.current,
    required this.lineColor,
    required this.bandColor,
  });

  final List<ForecastPrediction> predictions;
  final double? current;
  final Color lineColor;
  final Color bandColor;

  @override
  void paint(Canvas canvas, Size size) {
    final points = predictions.where((p) => p.hasValue).toList();
    if (points.length < 2 || size.width <= 0 || size.height <= 0) return;

    final values = <double>[
      ?current,
      ...points.map((p) => p.value!),
    ];
    var minValue = values.reduce(math.min);
    var maxValue = values.reduce(math.max);
    if ((maxValue - minValue).abs() < 0.001) {
      minValue -= 0.5;
      maxValue += 0.5;
    }
    final padding = (maxValue - minValue) * 0.1;
    minValue -= padding;
    maxValue += padding;

    const inset = 4.0;
    final total = points.length + 1;
    double dx(int index) =>
        inset + (size.width - inset * 2) * index / (total - 1);
    double dy(double value) =>
        size.height -
        inset -
        ((value - minValue) / (maxValue - minValue)) *
            (size.height - inset * 2);

    final bandPath = _bandPath(points, dx, dy);
    if (bandPath != null) {
      canvas.drawPath(
        bandPath,
        Paint()
          ..style = PaintingStyle.fill
          ..color = bandColor.withValues(alpha: 0.18),
      );
    }

    final linePath = Path();
    if (current != null) {
      linePath.moveTo(dx(0), dy(current!));
    } else {
      linePath.moveTo(dx(1), dy(points.first.value!));
    }
    for (var i = 0; i < points.length; i++) {
      linePath.lineTo(dx(i + 1), dy(points[i].value!));
    }

    _drawDashedPath(
      canvas,
      linePath,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2
        ..strokeCap = StrokeCap.round
        ..strokeJoin = StrokeJoin.round
        ..color = lineColor,
    );

    if (current != null) {
      canvas.drawCircle(
        Offset(dx(0), dy(current!)),
        3,
        Paint()..color = lineColor,
      );
    }
    canvas.drawCircle(
      Offset(dx(points.length), dy(points.last.value!)),
      3,
      Paint()..color = lineColor,
    );
  }

  Path? _bandPath(
    List<ForecastPrediction> points,
    double Function(int) dx,
    double Function(double) dy,
  ) {
    final withBand = <({int index, double lower, double upper})>[];
    for (var i = 0; i < points.length; i++) {
      final point = points[i];
      if (point.lower != null && point.upper != null) {
        withBand.add((index: i + 1, lower: point.lower!, upper: point.upper!));
      }
    }
    if (withBand.length < 2) return null;

    final path = Path();
    for (var i = 0; i < withBand.length; i++) {
      final item = withBand[i];
      final offset = Offset(dx(item.index), dy(item.upper));
      if (i == 0) {
        path.moveTo(offset.dx, offset.dy);
      } else {
        path.lineTo(offset.dx, offset.dy);
      }
    }
    for (var i = withBand.length - 1; i >= 0; i--) {
      final item = withBand[i];
      path.lineTo(dx(item.index), dy(item.lower));
    }
    path.close();
    return path;
  }

  void _drawDashedPath(Canvas canvas, Path path, Paint paint) {
    const dash = 5.0;
    const gap = 4.0;
    for (final metric in path.computeMetrics()) {
      var distance = 0.0;
      while (distance < metric.length) {
        final end = math.min(distance + dash, metric.length);
        canvas.drawPath(metric.extractPath(distance, end), paint);
        distance += dash + gap;
      }
    }
  }

  @override
  bool shouldRepaint(covariant _ForecastChartPainter oldDelegate) =>
      oldDelegate.current != current ||
      oldDelegate.lineColor != lineColor ||
      oldDelegate.bandColor != bandColor ||
      oldDelegate.predictions != predictions;
}

class _ForecastChip extends StatelessWidget {
  const _ForecastChip({
    super.key,
    required this.kind,
    this.compact = false,
  });

  final String kind;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final spec = _spec(kind, t);
    final iconSize = compact ? 13.0 : 14.0;

    return Semantics(
      label: 'Status ${spec.word}',
      child: Container(
        padding: EdgeInsets.symmetric(
          horizontal: compact ? 7 : 9,
          vertical: compact ? 3 : 4,
        ),
        decoration: BoxDecoration(
          color: spec.background,
          borderRadius: BorderRadius.circular(AppTheme.radiusChip),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(spec.icon, size: iconSize, color: spec.foreground),
            const SizedBox(width: 4),
            Flexible(
              child: Text(
                spec.word,
                maxLines: 1,
                softWrap: false,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.labelMedium?.copyWith(
                  color: spec.foreground,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  _ChipSpec _spec(String kind, StatusColors t) {
    return switch (kind) {
      ForecastStatuses.ok => _ChipSpec(
        icon: Icons.check_circle_outline,
        word: 'Prediksi tersedia',
        background: t.primaryTint,
        foreground: t.primary,
      ),
      ForecastStatuses.dataTidakCukup => _ChipSpec(
        icon: Icons.schedule,
        word: 'Data belum cukup',
        background: t.offlineContainer,
        foreground: t.offlineOn,
      ),
      ForecastStatuses.ambangBelumDiatur => _ChipSpec(
        icon: Icons.warning_amber_outlined,
        word: 'Ambang belum diatur',
        background: t.warningContainer,
        foreground: t.warningOn,
      ),
      ForecastStatuses.normal => _ChipSpec(
        icon: Icons.check_circle_outline,
        word: 'Normal',
        background: t.normalContainer,
        foreground: t.normalOn,
      ),
      ForecastStatuses.warning => _ChipSpec(
        icon: Icons.warning_amber_outlined,
        word: 'Waspada',
        background: t.warningContainer,
        foreground: t.warningOn,
      ),
      ForecastStatuses.danger => _ChipSpec(
        icon: Icons.dangerous_outlined,
        word: 'Bahaya',
        background: t.dangerContainer,
        foreground: t.dangerOn,
      ),
      ForecastLevels.info => _ChipSpec(
        icon: Icons.info_outline,
        word: 'Info',
        background: t.primaryTint,
        foreground: t.primary,
      ),
      _ => _ChipSpec(
        icon: Icons.info_outline,
        word: 'Status tidak dikenali',
        background: t.surfaceAlt,
        foreground: t.muted,
      ),
    };
  }
}

class _ChipSpec {
  const _ChipSpec({
    required this.icon,
    required this.word,
    required this.background,
    required this.foreground,
  });

  final IconData icon;
  final String word;
  final Color background;
  final Color foreground;
}

String _labelFor(ForecastParameter parameter) {
  if (parameter.label.isNotEmpty) return parameter.label;
  return SensorConstants.findByKey(parameter.key)?.label ?? parameter.key;
}

String _valueText(double? value, int decimals, String unit) {
  if (value == null) return NumberFormatter.emptyValue;
  final text = NumberFormatter.trim(value, maxDecimals: decimals);
  if (text == NumberFormatter.emptyValue) return text;
  return unit.isEmpty ? text : '$text $unit';
}

String _horizonText(int horizonHours) =>
    horizonHours > 0 ? '$horizonHours jam' : 'beberapa jam';

String _statusWord(String status) => switch (status) {
  ForecastStatuses.ok => 'Prediksi tersedia',
  ForecastStatuses.dataTidakCukup => 'Data belum cukup',
  ForecastStatuses.ambangBelumDiatur => 'Ambang belum diatur',
  _ => 'Status tidak dikenali',
};

String _modelText(ForecastModelInfo model) {
  final name = model.name ?? 'Tidak diketahui';
  final version = model.version;
  return version == null || version.isEmpty ? name : '$name v$version';
}

String _generatedText(String? generatedAt) {
  if (generatedAt == null || generatedAt.isEmpty) return '-';
  final formatted = DateFormatter.formatDateTime(generatedAt);
  if (formatted == generatedAt) return formatted;
  return '$formatted WIB';
}

String _trendWord(String trend) => switch (trend) {
  ForecastTrends.up => 'Naik',
  ForecastTrends.down => 'Turun',
  _ => 'Stabil',
};

IconData _trendIcon(String trend) => switch (trend) {
  ForecastTrends.up => Icons.trending_up,
  ForecastTrends.down => Icons.trending_down,
  _ => Icons.trending_flat,
};

String _etaText(
  ForecastParameter parameter,
  int horizon,
  int decimals,
  String unit,
) {
  if (parameter.status == ForecastStatuses.ambangBelumDiatur) {
    return 'Ambang batas belum diatur, waktu melewati ambang belum bisa '
        'diperkirakan.';
  }

  final eta = parameter.earliestThresholdEta;
  final horizonText = _horizonText(horizon);
  if (eta == null) {
    return 'Tidak diperkirakan melewati ambang dalam $horizonText.';
  }

  final bound = _boundLabel(eta.bound);
  final value = _valueText(eta.value, decimals, unit);
  final hours = eta.inHours ?? 0;
  if (hours <= 0) {
    return 'Saat ini sudah melewati $bound ($value).';
  }

  final minutes = (hours * 60).round();
  final duration = minutes < 60
      ? '$minutes menit'
      : '${NumberFormatter.trim(hours, maxDecimals: 1)} jam';
  return 'Sekitar $duration lagi melewati $bound ($value).';
}

String _boundLabel(String bound) => switch (bound) {
  'normal_min' => 'batas normal bawah',
  'normal_max' => 'batas normal atas',
  'danger_min' => 'batas bahaya bawah',
  'danger_max' => 'batas bahaya atas',
  _ => 'ambang batas',
};
