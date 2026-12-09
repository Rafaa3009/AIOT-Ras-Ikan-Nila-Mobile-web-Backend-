// ── Model: Alert ─────────────────────────────────────────────────────────────
library;

class AlertModel {
  const AlertModel({
    required this.id,
    required this.pondId,
    this.type,
    required this.parameter,
    this.detectionLabel,
    this.detectionLabelName,
    this.detectionLevel,
    this.detectionCount,
    this.detectionLastSeenAt,
    required this.level,
    required this.direction,
    required this.value,
    required this.message,
    required this.triggeredAt,
    this.resolvedAt,
    this.readAt,
    required this.isActive,
  });

  final int id;
  final int pondId;

  /// `sensor` atau `detection`. Null untuk payload lama tanpa field ini.
  final String? type;
  final String parameter;

  /// Field aditif peringatan deteksi; semuanya boleh null.
  final String? detectionLabel;
  final String? detectionLabelName;
  final String? detectionLevel;
  final int? detectionCount;
  final String? detectionLastSeenAt;

  final String level; // warning | danger
  final String direction; // low | high
  final double value;
  final String message;
  final String triggeredAt;
  final String? resolvedAt;
  final String? readAt;
  final bool isActive;

  bool get isUnread => readAt == null;

  bool get isDetection => type == 'detection' || detectionLabel != null;

  bool get isUnknownDetection => detectionLabel == 'tidak_dikenal';

  factory AlertModel.fromJson(Map<String, dynamic> json) => AlertModel(
    id: (json['id'] as num).toInt(),
    pondId: (json['pond_id'] as num).toInt(),
    type: json['type'] as String? ?? 'sensor',
    parameter: json['parameter'] as String? ?? '',
    detectionLabel: json['detection_label'] as String?,
    detectionLabelName: json['detection_label_name'] as String?,
    detectionLevel: json['detection_level'] as String?,
    detectionCount: (json['detection_count'] as num?)?.toInt(),
    detectionLastSeenAt: json['detection_last_seen_at'] as String?,
    level: json['level'] as String? ?? 'warning',
    direction: json['direction'] as String? ?? 'high',
    value: (json['value'] as num?)?.toDouble() ?? 0,
    message: json['message'] as String? ?? '',
    triggeredAt: json['triggered_at'] as String? ?? '',
    resolvedAt: json['resolved_at'] as String?,
    readAt: json['read_at'] as String?,
    isActive: json['is_active'] as bool? ?? true,
  );
}
