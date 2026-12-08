<?php

namespace App\Services\Detection;

use App\Models\Alert;
use App\Models\DetectionEvent;
use App\Services\AlertService;
use App\Support\FishHealthCatalog;
use Carbon\CarbonInterface;

/**
 * Mengelola peringatan jenis deteksi: membuat, menggabungkan dalam jendela
 * waktu, dan menyelesaikan peringatan yang tidak lagi menerima deteksi baru.
 *
 * Peringatan sensor tidak disentuh karena selalu dibatasi `type = detection`.
 */
class DetectionAlertManager
{
    public function __construct(
        private readonly AlertService $alertService
    ) {}

    /**
     * Catat deteksi yang memenuhi syarat sebagai peringatan.
     *
     * @return array{alert: Alert, action: string}
     */
    public function record(DetectionEvent $event, string $effectiveLevel): array
    {
        $alertLevel = $this->alertLevel($effectiveLevel);
        $windowMinutes = max(1, (int) config('fish_health.alerts.merge_window_minutes', 15));
        $active = Alert::query()
            ->where('pond_id', $event->pond_id)
            ->where('type', Alert::TYPE_DETECTION)
            ->where('detection_label', $event->label)
            ->whereNull('resolved_at')
            ->latest('id')
            ->first();

        if ($active !== null && $this->isInsideWindow($active, $event->detected_at, $windowMinutes)) {
            $total = (int) $active->detection_count + (int) $event->count;
            $lastSeen = $this->latestMoment($active->detection_last_seen_at, $event->detected_at);

            $active->update([
                'level' => $alertLevel,
                'value' => max((float) $active->value, (float) $event->confidence),
                'detection_count' => $total,
                'detection_last_seen_at' => $lastSeen,
                'message' => $this->message($event->label, $total),
            ]);

            return ['alert' => $active->fresh(), 'action' => 'merged'];
        }

        if ($active !== null) {
            // Deteksi baru di luar jendela: tutup peringatan lama sebelum
            // membuka peringatan baru agar hanya satu yang aktif per label.
            $active->update([
                'resolved_at' => $active->detection_last_seen_at ?? $active->triggered_at,
            ]);
        }

        $alert = Alert::create([
            'pond_id' => $event->pond_id,
            'type' => Alert::TYPE_DETECTION,
            'parameter' => 'deteksi',
            'detection_label' => $event->label,
            'detection_count' => (int) $event->count,
            'detection_last_seen_at' => $event->detected_at,
            'level' => $alertLevel,
            // Deteksi tidak punya arah rendah/tinggi. `high` dipakai agar
            // tetap berada pada nilai arah yang sudah dikenal klien.
            'direction' => Alert::DIRECTION_HIGH,
            'value' => (float) $event->confidence,
            'message' => $this->message($event->label, (int) $event->count),
            'triggered_at' => $event->detected_at,
        ]);

        $this->alertService->notifyNewAlert($alert);

        return ['alert' => $alert, 'action' => 'created'];
    }

    /**
     * Selesaikan peringatan deteksi yang tidak menerima deteksi baru selama
     * batas waktu config. Dipanggil saat ingest dan saat data deteksi dibaca.
     */
    public function resolveStale(?int $pondId = null): int
    {
        $minutes = max(1, (int) config('fish_health.alerts.resolve_after_minutes', 30));
        $cutoff = now()->subMinutes($minutes);
        $resolved = 0;

        Alert::query()
            ->where('type', Alert::TYPE_DETECTION)
            ->whereNull('resolved_at')
            ->whereNotNull('detection_last_seen_at')
            ->where('detection_last_seen_at', '<', $cutoff)
            ->when($pondId !== null, fn ($query) => $query->where('pond_id', $pondId))
            ->chunkById(200, function ($alerts) use ($minutes, &$resolved): void {
                foreach ($alerts as $alert) {
                    /** @var Alert $alert */
                    $alert->update([
                        'resolved_at' => $alert->detection_last_seen_at?->copy()->addMinutes($minutes),
                    ]);
                    $resolved++;
                }
            });

        return $resolved;
    }

    /**
     * Tingkat katalog (info/waspada/bahaya) dipetakan ke tingkat Alert
     * (warning/danger). Saran tetap memakai istilah katalog.
     */
    private function alertLevel(string $effectiveLevel): string
    {
        return $effectiveLevel === FishHealthCatalog::LEVEL_BAHAYA
            ? Alert::LEVEL_DANGER
            : Alert::LEVEL_WARNING;
    }

    private function isInsideWindow(Alert $alert, CarbonInterface $detectedAt, int $windowMinutes): bool
    {
        $lastSeen = $alert->detection_last_seen_at ?? $alert->triggered_at;

        if ($lastSeen === null) {
            return false;
        }

        return abs($lastSeen->diffInSeconds($detectedAt, false)) <= $windowMinutes * 60;
    }

    private function latestMoment(?CarbonInterface $a, CarbonInterface $b): CarbonInterface
    {
        if ($a === null) {
            return $b;
        }

        return $a->greaterThan($b) ? $a : $b;
    }

    private function message(string $label, int $count): string
    {
        $name = (string) (FishHealthCatalog::describe($label)['name'] ?? 'Tidak dikenal');

        return (string) __('detection.alert.message', [
            'label' => $name,
            'count' => $count,
        ], 'id');
    }
}
