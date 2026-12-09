import 'package:flutter/material.dart';

import '../../core/constants/app_strings.dart';
import '../../core/utils/date_formatter.dart';
import '../../features/alerts/data/alert_model.dart';
import '../../theme/app_theme.dart';

/// Spanduk dalam aplikasi saat peringatan baru masuk (DESIGN.md 6.9).
/// Bahaya memakai wadah `danger-*`, Waspada `warning-*`; warna + ikon + kata.
class AlertBanner extends StatelessWidget {
  const AlertBanner({
    super.key,
    required this.alert,
    this.isResolved = false,
    this.extraCount = 0,
    required this.onDismiss,
    this.onTap,
  });

  final AlertModel alert;
  final bool isResolved;

  /// Jumlah peringatan baru lain yang digabung ("+N peringatan baru").
  final int extraCount;
  final VoidCallback onDismiss;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);
    final isDanger = alert.level == 'danger';
    final isDetection = alert.isDetection;
    final detectionName = alert.detectionLabelName ?? 'Deteksi kamera';
    final detectionSummary = alert.detectionCount == null
        ? 'Deteksi kamera: $detectionName'
        : 'Deteksi kamera: $detectionName (${alert.detectionCount} ikan)';

    String? timeText;
    if (isResolved) {
      timeText =
          '${DateFormatter.formatDateTime(alert.resolvedAt ?? alert.triggeredAt)} '
          '${DateFormatter.wibLabel}';
    } else if (isDetection) {
      if (alert.detectionLastSeenAt != null) {
        timeText =
            'Terakhir terlihat '
            '${DateFormatter.formatDateTime(alert.detectionLastSeenAt)} '
            '${DateFormatter.wibLabel}';
      }
    } else {
      timeText =
          '${DateFormatter.formatDateTime(alert.triggeredAt)} '
          '${DateFormatter.wibLabel}';
    }

    final Color background;
    final Color accent;
    final Color onColor;
    final IconData icon;
    final String label;

    if (isResolved) {
      background = t.normalContainer;
      accent = t.normalColor;
      onColor = t.normalOn;
      icon = Icons.check_circle_outline;
      label = AppStrings.statusRecovered;
    } else if (isDanger) {
      background = t.dangerContainer;
      accent = t.dangerColor;
      onColor = t.dangerOn;
      icon = Icons.dangerous_outlined;
      label = AppStrings.groupDanger;
    } else {
      background = t.warningContainer;
      accent = t.warningColor;
      onColor = t.warningOn;
      icon = Icons.warning_amber_rounded;
      label = AppStrings.groupWarning;
    }

    // C-3: liveRegion agar TalkBack membacakan spanduk saat muncul
    return Semantics(
      liveRegion: true,
      container: true,
      child: Material(
        key: const Key('alert-banner'),
        color: Colors.transparent,
        child: Container(
          margin: const EdgeInsets.fromLTRB(12, 8, 12, 0),
          decoration: BoxDecoration(
            color: background,
            borderRadius: BorderRadius.circular(AppTheme.radiusCard),
            border: Border.all(color: accent),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 10, 4, 10),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(icon, color: accent, size: 22),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          label,
                          style: theme.textTheme.labelSmall?.copyWith(
                            color: onColor,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 0.4,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          isDetection ? detectionSummary : alert.message,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.bodyMedium?.copyWith(
                            color: onColor,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        const SizedBox(height: 2),
                        // M-4: tampilkan resolvedAt untuk status Pulih
                        if (timeText != null)
                          Text(
                            timeText,
                            style: theme.textTheme.labelSmall?.copyWith(
                              color: onColor.withValues(alpha: 0.85),
                            ),
                          ),
                        if (extraCount > 0)
                          Text(
                            AppStrings.extraAlertsLabel(extraCount),
                            key: const Key('alert-banner-extra'),
                            style: theme.textTheme.labelSmall?.copyWith(
                              color: onColor,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                      ],
                    ),
                  ),
                  IconButton(
                    key: const Key('alert-banner-dismiss'),
                    tooltip: AppStrings.close,
                    onPressed: onDismiss,
                    icon: Icon(Icons.close, size: 20, color: onColor),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
