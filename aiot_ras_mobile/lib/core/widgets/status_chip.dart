import 'package:flutter/material.dart';

import '../../core/utils/status_utils.dart';
import '../../theme/app_theme.dart';

/// Chip status bersama (DESIGN.md 6.1).
/// level: 'normal' | 'warning' | 'danger' | 'offline' | 'no_data' | null
/// Selalu berupa warna + ikon + kata (tidak pernah warna saja).
class StatusChip extends StatelessWidget {
  const StatusChip({super.key, required this.level, this.large = false});

  final String? level;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final resolved = level ?? StatusLevels.noData;
    final (IconData icon, String text) = switch (resolved) {
      StatusLevels.normal => (Icons.check_circle_outline, 'Normal'),
      StatusLevels.warning => (Icons.warning_amber_outlined, 'Waspada'),
      StatusLevels.danger => (Icons.dangerous_outlined, 'Bahaya'),
      StatusLevels.offline => (Icons.wifi_off_outlined, 'Offline'),
      'info' => (Icons.info_outline, 'Info'),
      _ => (Icons.schedule, 'Belum ada data'),
    };

    final color = resolved == 'info' ? t.primary : t.onFor(resolved);
    final background = resolved == 'info' ? t.primaryTint : t.bgFor(resolved);
    final iconSize = large ? 16.0 : 14.0;

    return Semantics(
      label: 'Status $text',
      child: Container(
        key: Key('status-chip-${level ?? StatusLevels.noData}'),
        padding: EdgeInsets.symmetric(
          horizontal: large ? 12 : 8,
          vertical: large ? 6 : 4,
        ),
        decoration: BoxDecoration(
          color: background,
          borderRadius: BorderRadius.circular(AppTheme.radiusChip),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: iconSize, color: color),
            SizedBox(width: large ? 6 : 4),
            Flexible(
              child: Text(
                text,
                style:
                    (large
                            ? Theme.of(context).textTheme.titleSmall
                            : Theme.of(context).textTheme.labelMedium)
                        ?.copyWith(color: color),
                maxLines: 1,
                softWrap: false,
                overflow: TextOverflow.ellipsis,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
