// ── Detection providers ──────────────────────────────────────────────────────
library;

import 'dart:typed_data';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers/app_providers.dart';
import 'data/detection_model.dart';

/// Ringkasan dan daftar deteksi kamera untuk satu kolam. Dibatalkan otomatis
/// saat layar ditutup.
final detectionProvider = FutureProvider.autoDispose
    .family<DetectionOverview, int>((ref, pondId) {
      return ref.watch(detectionRepositoryProvider).getOverview(pondId);
    });

/// Kunci snapshot: kolam dan kejadian deteksi.
typedef DetectionSnapshotKey = ({int pondId, int eventId});

/// Bytes snapshot di memori. Tidak disimpan ke disk dan tidak dibuat URL publik.
///
/// Retry otomatis dimatikan: snapshot bersifat opsional, dan kegagalan 404
/// tidak perlu diulang sendiri (pengguna dapat memuat ulang kartu).
final detectionSnapshotProvider = FutureProvider.autoDispose
    .family<Uint8List, DetectionSnapshotKey>((ref, key) {
      return ref
          .watch(detectionRepositoryProvider)
          .getSnapshot(key.pondId, key.eventId);
    }, retry: (retryCount, error) => null);
