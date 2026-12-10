import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/errors/app_exception.dart';
import '../../../core/utils/date_formatter.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../shared/widgets/skeleton_box.dart';
import '../../../shared/widgets/status_banner.dart';
import '../../../theme/app_theme.dart';
import '../data/detection_model.dart';
import '../detection_providers.dart';

/// Penafian tetap kartu deteksi. Hasil kamera adalah dugaan awal.
const String detectionDisclaimer =
    'Dugaan awal, bukan diagnosis; tindakan oleh petugas.';

/// Kartu "Deteksi kamera" di Detail Kolam.
///
/// Kerangka kartu selalu tampil; data diambil dari endpoint deteksi memakai
/// sesi yang sama dengan layar lain. Angka keyakinan (confidence) tidak pernah
/// ditampilkan dan snapshot hanya dimuat di memori.
class DetectionSection extends ConsumerStatefulWidget {
  const DetectionSection({super.key, required this.pondId});

  final int pondId;

  @override
  ConsumerState<DetectionSection> createState() => _DetectionSectionState();
}

class _DetectionSectionState extends ConsumerState<DetectionSection> {
  bool _reloading = false;

  Future<void> _reload() async {
    if (_reloading) return;
    if (ref.read(detectionProvider(widget.pondId)).isLoading) return;

    setState(() => _reloading = true);
    ref.invalidate(detectionProvider(widget.pondId));
    try {
      await ref.read(detectionProvider(widget.pondId).future);
    } catch (_) {
      // Galat sudah ditampilkan oleh keadaan error di bawah.
    } finally {
      if (mounted) setState(() => _reloading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final overview = ref.watch(detectionProvider(widget.pondId));
    final busy = _reloading || overview.isLoading;

    return Container(
      key: const Key('detection-section'),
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
                  Icons.photo_camera_outlined,
                  size: 20,
                  color: t.primary,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Semantics(
                  header: true,
                  child: Text(
                    'Deteksi kamera',
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ),
              ),
              _DetectionRefreshButton(busy: busy, onPressed: _reload),
            ],
          ),
          const SizedBox(height: 2),
          Text(
            detectionDisclaimer,
            key: const Key('detection-disclaimer'),
            style: Theme.of(context).textTheme.labelSmall
                ?.copyWith(color: t.muted),
          ),
          const SizedBox(height: 12),
          overview.when(
            loading: () => const _DetectionLoading(),
            error: (error, _) => _DetectionError(
              message: error is AppException
                  ? error.message
                  : 'Tidak dapat memuat deteksi kamera.',
              onRetry: _reload,
            ),
            data: (data) => _DetectionBody(pondId: widget.pondId, data: data),
          ),
        ],
      ),
    );
  }
}

/// Tombol "Muat ulang": teks pada skala normal, ikon bertooltip pada skala
/// teks besar agar kepala kartu tidak meluber.
class _DetectionRefreshButton extends StatelessWidget {
  const _DetectionRefreshButton({required this.busy, required this.onPressed});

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
        key: const Key('detection-refresh'),
        onPressed: busy ? null : onPressed,
        tooltip: 'Muat ulang deteksi',
        style: IconButton.styleFrom(minimumSize: const Size(44, 44)),
        icon: icon,
      );
    }

    return TextButton.icon(
      key: const Key('detection-refresh'),
      onPressed: busy ? null : onPressed,
      style: TextButton.styleFrom(
        minimumSize: const Size(44, 44),
        padding: const EdgeInsets.symmetric(horizontal: 8),
      ),
      icon: icon,
      label: const Text('Muat ulang'),
    );
  }
}

class _DetectionLoading extends StatelessWidget {
  const _DetectionLoading();

  @override
  Widget build(BuildContext context) {
    return const Column(
      key: Key('detection-loading'),
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SkeletonBox(height: 96, radius: 12),
        SizedBox(height: 10),
        SkeletonBox(width: 160, height: 12),
        SizedBox(height: 12),
        SkeletonBox(height: 56, radius: 12),
        SizedBox(height: 8),
        SkeletonBox(height: 56, radius: 12),
        SizedBox(height: 8),
        SkeletonBox(height: 56, radius: 12),
      ],
    );
  }
}

class _DetectionError extends StatelessWidget {
  const _DetectionError({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      liveRegion: true,
      child: Container(
        key: const Key('detection-error'),
        width: double.infinity,
        decoration: BoxDecoration(
          color: context.tokens.surfaceAlt,
          borderRadius: BorderRadius.circular(AppTheme.radiusTile),
          border: Border.all(color: context.tokens.border),
        ),
        child: ErrorState(onRetry: onRetry, detail: message),
      ),
    );
  }
}

class _DetectionBody extends StatelessWidget {
  const _DetectionBody({required this.pondId, required this.data});

  final int pondId;
  final DetectionOverview data;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);
    final newest = data.newest;
    final recent = data.visibleRecent;

    if (newest == null && recent.isEmpty) {
      return const _DetectionEmpty();
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (newest != null)
          _DetectionSummary(
            pondId: pondId,
            event: newest,
            keySuffix: 'summary-${newest.id}',
          ),
        if (recent.isNotEmpty) ...[
          const SizedBox(height: 12),
          Divider(color: t.border),
          const SizedBox(height: 8),
          Semantics(
            header: true,
            child: Text('Deteksi terakhir', style: theme.textTheme.titleSmall),
          ),
          const SizedBox(height: 8),
          for (final event in recent)
            _DetectionRow(pondId: pondId, event: event),
        ],
      ],
    );
  }
}

class _DetectionSummary extends StatelessWidget {
  const _DetectionSummary({
    required this.pondId,
    required this.event,
    required this.keySuffix,
  });

  final int pondId;
  final DetectionEvent event;
  final String keySuffix;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);

    return Container(
      key: const Key('detection-summary'),
      width: double.infinity,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: t.surfaceAlt,
        borderRadius: BorderRadius.circular(AppTheme.radiusTile),
        border: Border.all(color: t.border),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  event.labelName,
                  style: theme.textTheme.titleSmall,
                  maxLines: 2,
                ),
                const SizedBox(height: 4),
                _DetectionMeta(event: event),
                if (event.detectedAt != null) ...[
                  const SizedBox(height: 6),
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(Icons.schedule, size: 14, color: t.muted),
                      const SizedBox(width: 4),
                      Expanded(
                        child: Text(
                          'Terakhir terlihat '
                          '${DateFormatter.formatDateTime(event.detectedAt)} '
                          '${DateFormatter.wibLabel}',
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: t.muted,
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
              ],
            ),
          ),
          if (event.hasSnapshot) ...[
            const SizedBox(width: 8),
            _SnapshotThumb(
              pondId: pondId,
              eventId: event.id,
              labelName: event.labelName,
              keySuffix: keySuffix,
            ),
          ],
        ],
      ),
    );
  }
}

class _DetectionRow extends StatelessWidget {
  const _DetectionRow({required this.pondId, required this.event});

  final int pondId;
  final DetectionEvent event;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);

    return Container(
      key: Key('detection-item-${event.id}'),
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: t.surfaceAlt,
        borderRadius: BorderRadius.circular(AppTheme.radiusTile),
        border: Border.all(color: t.border),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  event.labelName,
                  style: theme.textTheme.bodyMedium?.copyWith(
                    fontWeight: FontWeight.w600,
                  ),
                  maxLines: 2,
                ),
                const SizedBox(height: 4),
                _DetectionMeta(event: event),
                if (event.detectedAt != null) ...[
                  const SizedBox(height: 4),
                  Text(
                    '${DateFormatter.formatDateTime(event.detectedAt)} '
                    '${DateFormatter.wibLabel}',
                    style: theme.textTheme.labelSmall?.copyWith(color: t.muted),
                  ),
                ],
              ],
            ),
          ),
          if (event.hasSnapshot) ...[
            const SizedBox(width: 8),
            _SnapshotThumb(
              pondId: pondId,
              eventId: event.id,
              labelName: event.labelName,
              keySuffix: '${event.id}',
            ),
          ],
        ],
      ),
    );
  }
}

/// Chip tingkat + jumlah ikan. Label tak dikenal tidak diberi chip tingkat.
class _DetectionMeta extends StatelessWidget {
  const _DetectionMeta({required this.event});

  final DetectionEvent event;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final showChip = !event.isUnknown;
    if (!showChip && !event.hasCount) return const SizedBox.shrink();

    return Wrap(
      spacing: 8,
      runSpacing: 4,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        if (showChip) StatusChip(level: event.level),
        if (event.hasCount)
          Text('${event.count} ikan', style: theme.textTheme.bodySmall),
      ],
    );
  }
}

class _SnapshotThumb extends ConsumerWidget {
  const _SnapshotThumb({
    required this.pondId,
    required this.eventId,
    required this.labelName,
    required this.keySuffix,
  });

  final int pondId;
  final int eventId;
  final String labelName;
  final String keySuffix;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final bytes = ref.watch(
      detectionSnapshotProvider((pondId: pondId, eventId: eventId)),
    );

    return bytes.when(
      loading: () => const SkeletonBox(width: 56, height: 56, radius: 12),
      error: (_, _) => _SnapshotPlaceholder(keySuffix: keySuffix),
      data: (data) => Semantics(
        button: true,
        label: 'Lihat snapshot $labelName',
        child: InkWell(
          key: Key('detection-thumb-$keySuffix'),
          onTap: () => _openPreview(context, data),
          borderRadius: BorderRadius.circular(AppTheme.radiusTile),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(AppTheme.radiusTile),
            child: Image.memory(
              data,
              width: 56,
              height: 56,
              fit: BoxFit.cover,
              gaplessPlayback: true,
              errorBuilder: (_, _, _) =>
                  _SnapshotPlaceholder(keySuffix: keySuffix),
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _openPreview(BuildContext context, Uint8List bytes) {
    return showDialog<void>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        key: const Key('detection-snapshot-dialog'),
        title: Text('Snapshot $labelName'),
        content: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 480, maxHeight: 420),
          child: Image.memory(
            bytes,
            fit: BoxFit.contain,
            errorBuilder: (_, _, _) => Text(
              'Snapshot tidak dapat ditampilkan.',
              style: Theme.of(dialogContext).textTheme.bodyMedium,
            ),
          ),
        ),
        actions: [
          TextButton(
            key: const Key('detection-snapshot-close'),
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('Tutup'),
          ),
        ],
      ),
    );
  }
}

class _SnapshotPlaceholder extends StatelessWidget {
  const _SnapshotPlaceholder({required this.keySuffix});

  final String keySuffix;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Semantics(
      label: 'Snapshot tidak tersedia',
      child: Container(
        key: Key('detection-snapshot-placeholder-$keySuffix'),
        width: 56,
        height: 56,
        decoration: BoxDecoration(
          color: t.surface,
          borderRadius: BorderRadius.circular(AppTheme.radiusTile),
          border: Border.all(color: t.border),
        ),
        child: Icon(Icons.broken_image_outlined, size: 20, color: t.muted),
      ),
    );
  }
}

class _DetectionEmpty extends StatelessWidget {
  const _DetectionEmpty();

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final theme = Theme.of(context);

    return Semantics(
      liveRegion: true,
      child: Container(
        key: const Key('detection-empty'),
        width: double.infinity,
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: t.surfaceAlt,
          borderRadius: BorderRadius.circular(AppTheme.radiusTile),
          border: Border.all(color: t.border),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(Icons.photo_camera_outlined, size: 18, color: t.muted),
            const SizedBox(width: 8),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Belum ada deteksi kamera',
                    style: theme.textTheme.titleSmall,
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'Kamera kolam belum mengirim dugaan deteksi. '
                    'Data akan muncul setelah perangkat mengirim hasil.',
                    style: theme.textTheme.bodySmall?.copyWith(color: t.muted),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
