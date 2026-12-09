import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../core/constants/app_motion.dart';
import '../../../core/constants/app_strings.dart';
import '../../../core/constants/sensor_constants.dart';
import '../../../core/providers/app_providers.dart';
import '../../../core/utils/date_formatter.dart';
import '../../../core/utils/number_formatter.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../core/widgets/staggered_entrance.dart';
import '../../../shared/widgets/app_page.dart';
import '../../../shared/widgets/status_banner.dart';
import '../../../theme/app_theme.dart';
import '../../pond/data/pond_model.dart';
import '../../pond/pond_providers.dart';
import '../../pond/screens/pond_detail_screen.dart';
import '../alert_providers.dart';
import '../data/alert_model.dart';
import '../../../core/errors/app_exception.dart';

/// Pusat notifikasi / daftar peringatan (DESIGN.md 6.9, 6.11).
///
/// Fitur:
/// - Pengelompokan per hari (Hari ini, Kemarin, [tanggal])
/// - Pengurutan tingkat dalam hari: Bahaya → Waspada → Selesai
/// - Tombol "Tandai semua dibaca" di AppBar
/// - Ketuk item membuka Detail Kolam dan menandai dibaca
/// - Peringatan terselesaikan ("Pulih") beraksen hijau
class AlertsScreen extends ConsumerWidget {
  const AlertsScreen({super.key, this.nowProvider});

  /// Sumber waktu untuk label hari ("Hari ini", "Kemarin").
  /// Dapat diganti pada test golden agar hasilnya tidak bergantung tanggal nyata.
  final DateTime Function()? nowProvider;

  static const AlertFilter _filter = AlertFilter();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final alertsAsync = ref.watch(alertsProvider(_filter));

    Future<void> refresh() async {
      ref.invalidate(alertsProvider);
      ref.invalidate(unreadAlertCountProvider);
      await ref.read(alertsProvider(_filter).future);
    }

    Future<void> markAsRead(AlertModel alert) async {
      try {
        await ref.read(alertRepositoryProvider).markAsRead(alert.id);
        unawaited(AppHaptics.selectionClick());
        ref.invalidate(alertsProvider);
        ref.invalidate(unreadAlertCountProvider);
      } catch (e) {
        if (!context.mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Row(
              children: [
                const Icon(Icons.error_outline, size: 18),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    e is AppException
                        ? e.message
                        : 'Gagal menandai peringatan sebagai dibaca.',
                  ),
                ),
              ],
            ),
          ),
        );
      }
    }

    Future<void> markAllAsRead(List<AlertModel> unreadAlerts) async {
      try {
        for (final alert in unreadAlerts) {
          await ref.read(alertRepositoryProvider).markAsRead(alert.id);
        }
        unawaited(AppHaptics.mediumImpact());
        ref.invalidate(alertsProvider);
        ref.invalidate(unreadAlertCountProvider);
      } catch (e) {
        if (!context.mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Row(
              children: [
                const Icon(Icons.error_outline, size: 18),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    e is AppException
                        ? e.message
                        : 'Gagal menandai peringatan sebagai dibaca.',
                  ),
                ),
              ],
            ),
          ),
        );
      }
    }

    void openPondDetail(AlertModel alert) {
      if (alert.isUnread) {
        markAsRead(alert);
      }
      final ponds = ref.read(pondListProvider).value ?? [];
      final pond =
          ponds.where((p) => p.id == alert.pondId).firstOrNull ??
          PondModel(
            id: alert.pondId,
            name: 'Kolam ${alert.pondId}',
            location: '',
            isActive: true,
            activeAlertsCount: 0,
            deviceOffline: false,
          );
      Navigator.of(context).push(
        MaterialPageRoute<void>(builder: (_) => PondDetailScreen(pond: pond)),
      );
    }

    return alertsAsync.when(
      data: (result) {
        final unreadList = result.data.where((a) => a.isUnread).toList();

        return Scaffold(
          appBar: AppBar(
            title: const Text(AppStrings.alertsTitle),
            actions: [
              if (unreadList.isNotEmpty)
                TextButton(
                  key: const Key('alert-mark-all-read'),
                  onPressed: () => markAllAsRead(unreadList),
                  child: const Text(AppStrings.markAllAsRead),
                ),
            ],
          ),
          body: SafeArea(
            child: AppPage(
              child: result.data.isEmpty
                  ? RefreshIndicator(
                      onRefresh: refresh,
                      child: ListView(
                        physics: const AlwaysScrollableScrollPhysics(),
                        children: const [
                          SizedBox(height: 64),
                          StaggeredEntrance(
                            key: Key('alerts-empty-entrance'),
                            index: 0,
                            child: EmptyState(
                              icon: Icons.notifications_off_outlined,
                              title: AppStrings.noAlerts,
                              description:
                                  'Peringatan baru akan muncul di sini saat ambang '
                                  'parameter terlewati.',
                            ),
                          ),
                        ],
                      ),
                    )
                  : RefreshIndicator(
                      onRefresh: refresh,
                      child: ListView(
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                        children: _buildGroupedByDay(
                          context: context,
                          alerts: result.data,
                          nowWib: nowProvider?.call() ?? DateFormatter.nowWib(),
                          onMarkAsRead: markAsRead,
                          onTap: openPondDetail,
                        ),
                      ),
                    ),
            ),
          ),
        );
      },
      loading: () => Scaffold(
        appBar: AppBar(title: const Text(AppStrings.alertsTitle)),
        body: const SafeArea(
          child: AppPage(child: Center(child: CircularProgressIndicator())),
        ),
      ),
      error: (err, _) => Scaffold(
        appBar: AppBar(title: const Text(AppStrings.alertsTitle)),
        body: SafeArea(
          child: AppPage(
            child: ErrorState(
              onRetry: refresh,
              detail: err is AppException ? err.message : 'Gagal memuat data',
            ),
          ),
        ),
      ),
    );
  }

  /// Membangun daftar tampilan yang dikelompokkan per hari dan per tingkat
  static List<Widget> _buildGroupedByDay({
    required BuildContext context,
    required List<AlertModel> alerts,
    required DateTime nowWib,
    required Future<void> Function(AlertModel) onMarkAsRead,
    required void Function(AlertModel) onTap,
  }) {
    // 1. Kelompokkan per tanggal
    final Map<String, List<AlertModel>> byDay = {};
    for (final alert in alerts) {
      final key = _dayKey(alert.triggeredAt);
      byDay.putIfAbsent(key, () => []).add(alert);
    }

    final widgets = <Widget>[];
    int dayIndex = 0;
    var entranceIndex = 0;

    for (final entry in byDay.entries) {
      final dayLabel = _dayLabel(entry.key, nowWib);
      final dayAlerts = entry.value;

      final danger = dayAlerts
          .where((a) => a.isActive && a.level == 'danger')
          .toList();
      final warning = dayAlerts
          .where((a) => a.isActive && a.level == 'warning')
          .toList();
      final resolved = dayAlerts.where((a) => !a.isActive).toList();

      // Judul hari
      widgets.add(
        StaggeredEntrance(
          key: ValueKey<String>('alert-day-entrance-$dayIndex'),
          index: entranceIndex++,
          child: Padding(
            padding: EdgeInsets.fromLTRB(2, dayIndex == 0 ? 4 : 16, 2, 6),
            child: Row(
              children: [
                Icon(
                  Icons.calendar_today_outlined,
                  size: 14,
                  color: context.tokens.muted,
                ),
                const SizedBox(width: 6),
                Text(
                  dayLabel,
                  style: Theme.of(context).textTheme.titleSmall?.copyWith(
                    color: context.tokens.muted,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ),
        ),
      );

      // Grup Bahaya
      if (danger.isNotEmpty) {
        widgets.add(
          StaggeredEntrance(
            key: ValueKey<String>('alert-danger-entrance-$dayIndex'),
            index: entranceIndex++,
            child: _Group(
              key: dayIndex == 0
                  ? const Key('alert-group-danger')
                  : Key('alert-group-danger-$dayIndex'),
              title: AppStrings.groupDanger,
              icon: Icons.dangerous_outlined,
              tone: _GroupTone.danger,
              alerts: danger,
              onMarkAsRead: onMarkAsRead,
              onTap: onTap,
            ),
          ),
        );
      }

      // Grup Waspada
      if (warning.isNotEmpty) {
        widgets.add(
          StaggeredEntrance(
            key: ValueKey<String>('alert-warning-entrance-$dayIndex'),
            index: entranceIndex++,
            child: _Group(
              key: dayIndex == 0
                  ? const Key('alert-group-warning')
                  : Key('alert-group-warning-$dayIndex'),
              title: AppStrings.groupWarning,
              icon: Icons.warning_amber_rounded,
              tone: _GroupTone.warning,
              alerts: warning,
              onMarkAsRead: onMarkAsRead,
              onTap: onTap,
            ),
          ),
        );
      }

      // Grup Selesai (Pulih)
      if (resolved.isNotEmpty) {
        widgets.add(
          StaggeredEntrance(
            key: ValueKey<String>('alert-resolved-entrance-$dayIndex'),
            index: entranceIndex++,
            child: _Group(
              key: dayIndex == 0
                  ? const Key('alert-group-resolved')
                  : Key('alert-group-resolved-$dayIndex'),
              title: AppStrings.groupResolved,
              icon: Icons.check_circle_outline,
              tone: _GroupTone.done,
              alerts: resolved,
              onMarkAsRead: onMarkAsRead,
              onTap: onTap,
            ),
          ),
        );
      }

      dayIndex++;
    }

    return widgets;
  }

  static String _dayKey(String? isoString) {
    if (isoString == null || isoString.isEmpty) return 'other';
    final dt = DateFormatter.parseWib(isoString);
    if (dt == null) return 'other';
    return '${dt.year}-${dt.month.toString().padLeft(2, '0')}-${dt.day.toString().padLeft(2, '0')}';
  }

  static String _dayLabel(String dayKey, DateTime nowWib) {
    if (dayKey == 'other') return 'Lainnya';
    try {
      final parts = dayKey.split('-');
      final alertDay = DateTime(
        int.parse(parts[0]),
        int.parse(parts[1]),
        int.parse(parts[2]),
      );
      final today = DateTime(nowWib.year, nowWib.month, nowWib.day);
      final yesterday = today.subtract(const Duration(days: 1));

      if (alertDay == today) return 'Hari ini';
      if (alertDay == yesterday) return 'Kemarin';
      return DateFormat('d MMM yyyy', 'id_ID').format(alertDay);
    } catch (_) {
      return dayKey;
    }
  }
}

enum _GroupTone { danger, warning, done }

class _Group extends StatelessWidget {
  const _Group({
    super.key,
    required this.title,
    required this.icon,
    required this.tone,
    required this.alerts,
    required this.onMarkAsRead,
    required this.onTap,
  });

  final String title;
  final IconData icon;
  final _GroupTone tone;
  final List<AlertModel> alerts;
  final Future<void> Function(AlertModel) onMarkAsRead;
  final void Function(AlertModel) onTap;

  @override
  Widget build(BuildContext context) {
    if (alerts.isEmpty) return const SizedBox.shrink();
    final t = context.tokens;
    final theme = Theme.of(context);
    final color = switch (tone) {
      _GroupTone.danger => t.dangerColor,
      _GroupTone.warning => t.warningColor,
      _GroupTone.done => t.normalColor,
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(2, 10, 2, 8),
          child: Row(
            children: [
              Icon(icon, size: 18, color: color),
              const SizedBox(width: 6),
              Text(
                '$title · ${alerts.length}',
                style: theme.textTheme.titleSmall?.copyWith(
                  color: t.text,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ),
        ),
        for (final alert in alerts)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: _AlertCard(
              alert: alert,
              onMarkAsRead: () => onMarkAsRead(alert),
              onTap: () => onTap(alert),
            ),
          ),
      ],
    );
  }
}

class _AlertCard extends StatelessWidget {
  const _AlertCard({
    required this.alert,
    required this.onMarkAsRead,
    required this.onTap,
  });

  final AlertModel alert;
  final VoidCallback onMarkAsRead;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);
    final isDetection = alert.isDetection;
    final meta = isDetection
        ? null
        : SensorConstants.findByKey(alert.parameter);
    final isResolved = !alert.isActive;
    final displayTitle = isDetection
        ? (alert.detectionLabelName ?? 'Deteksi kamera')
        : (meta?.label ?? alert.parameter);

    final String? chipLevel;
    if (isDetection) {
      chipLevel = alert.isUnknownDetection
          ? null
          : switch (alert.detectionLevel) {
              'bahaya' => 'danger',
              'waspada' => 'warning',
              'info' => 'info',
              _ => alert.level,
            };
    } else {
      chipLevel = alert.level;
    }

    // Aksen warna: Pulih = normalColor (hijau), selain itu sesuai level
    final accent = isResolved
        ? t.normalColor
        : switch (alert.level) {
            'danger' => t.dangerColor,
            'warning' => t.warningColor,
            _ => t.normalColor,
          };

    return Material(
      color: Colors.transparent,
      child: InkWell(
        key: Key('alert-card-tap-${alert.id}'),
        borderRadius: BorderRadius.circular(AppTheme.radiusCard),
        onTap: onTap,
        child: ClipRRect(
          borderRadius: BorderRadius.circular(AppTheme.radiusCard),
          child: Container(
            key: Key('alert-card-${alert.id}'),
            decoration: BoxDecoration(
              color: isResolved ? t.surfaceAlt : t.surface,
              border: Border(
                left: BorderSide(color: accent, width: 4),
                top: BorderSide(color: t.border),
                right: BorderSide(color: t.border),
                bottom: BorderSide(color: t.border),
              ),
            ),
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Wrap(
                  spacing: 6,
                  runSpacing: 4,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(
                      displayTitle,
                      style: theme.textTheme.titleSmall?.copyWith(
                        color: t.text,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    if (alert.isUnread && !isResolved)
                      Container(
                        key: Key('alert-unread-${alert.id}'),
                        padding: const EdgeInsets.symmetric(
                          horizontal: 7,
                          vertical: 2,
                        ),
                        decoration: BoxDecoration(
                          color: t.primaryTint,
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.circle, size: 7, color: t.primary),
                            const SizedBox(width: 4),
                            Text(
                              AppStrings.unreadOnly,
                              style: theme.textTheme.labelSmall?.copyWith(
                                color: t.primary,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                    if (isResolved)
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 8,
                          vertical: 2,
                        ),
                        decoration: BoxDecoration(
                          color: t.normalContainer,
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(
                              Icons.check_circle,
                              size: 14,
                              color: t.normalColor,
                            ),
                            const SizedBox(width: 4),
                            Text(
                              AppStrings.statusRecovered,
                              style: theme.textTheme.labelSmall?.copyWith(
                                color: t.normalColor,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ],
                        ),
                      )
                    else if (chipLevel != null)
                      StatusChip(level: chipLevel),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  alert.message,
                  style: theme.textTheme.bodyMedium?.copyWith(
                    color: t.text,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                const SizedBox(height: 6),
                Wrap(
                  spacing: 12,
                  runSpacing: 2,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    if (isDetection) ...[
                      if (alert.detectionCount != null)
                        _MetaLine(
                          icon: Icons.set_meal_outlined,
                          text: 'Jumlah: ${alert.detectionCount} ikan',
                        ),
                      if (alert.detectionLastSeenAt != null)
                        _MetaLine(
                          icon: Icons.schedule,
                          text:
                              'Terakhir terlihat '
                              '${DateFormatter.formatDateTime(alert.detectionLastSeenAt)} '
                              '${DateFormatter.wibLabel}',
                        ),
                    ] else ...[
                      _MetaLine(
                        icon: Icons.schedule,
                        text:
                            '${DateFormatter.formatDateTime(alert.triggeredAt)} '
                            '${DateFormatter.wibLabel}',
                      ),
                      _MetaLine(
                        icon: Icons.speed,
                        text: NumberFormatter.withUnit(
                          alert.value,
                          meta?.decimalPlaces ?? 2,
                          meta?.unit ?? '',
                        ),
                      ),
                    ],
                    if (isResolved && alert.resolvedAt != null)
                      _MetaLine(
                        icon: Icons.task_alt,
                        text:
                            'Pulih '
                            '${DateFormatter.formatDateTime(alert.resolvedAt)} '
                            '${DateFormatter.wibLabel}',
                      ),
                  ],
                ),
                if (alert.isUnread && !isResolved) ...[
                  const SizedBox(height: 4),
                  Align(
                    alignment: Alignment.centerRight,
                    child: TextButton.icon(
                      key: Key('alert-mark-read-${alert.id}'),
                      onPressed: onMarkAsRead,
                      icon: const Icon(Icons.done, size: 18),
                      label: const Text(AppStrings.markAsRead),
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _MetaLine extends StatelessWidget {
  const _MetaLine({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 14, color: t.muted),
        const SizedBox(width: 4),
        Flexible(
          child: Text(
            text,
            style: Theme.of(context).textTheme.labelSmall
                ?.copyWith(color: t.muted),
          ),
        ),
      ],
    );
  }
}
