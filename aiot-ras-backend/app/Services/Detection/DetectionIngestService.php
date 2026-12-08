<?php

namespace App\Services\Detection;

use App\Http\Resources\DetectionEventResource;
use App\Models\DetectionEvent;
use App\Models\Device;
use App\Models\SensorReading;
use App\Models\Threshold;
use App\Support\FishHealthCatalog;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DetectionIngestService
{
    public function __construct(
        private readonly DetectionAlertManager $alertManager
    ) {}

    /**
     * Simpan hasil deteksi kamera. Satu request dapat memuat beberapa label.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function ingest(Device $device, array $data, ?UploadedFile $snapshot = null): array
    {
        return DB::transaction(function () use ($device, $data, $snapshot): array {
            $now = now();
            $device->update(['last_seen_at' => $now]);

            $detectedAt = Carbon::parse((string) $data['detected_at'])->utc();
            $sourceMode = (string) ($data['source_mode'] ?? DetectionEvent::SOURCE_KOLAM);
            $snapshotPath = $snapshot !== null ? $this->storeSnapshot($snapshot, (int) $device->pond_id) : null;

            // Peringatan yang sudah melewati batas waktu diselesaikan lebih dulu.
            $this->alertManager->resolveStale((int) $device->pond_id);

            $minimumConfidence = (float) config('fish_health.alerts.min_confidence', 0.6);
            $latestDissolvedOxygen = $this->latestDissolvedOxygen((int) $device->pond_id);
            $thresholds = Threshold::all()->keyBy('parameter');
            $dissolvedOxygenThreshold = $thresholds->get('dissolved_oxygen');
            $normalMin = $dissolvedOxygenThreshold?->normal_min;

            $events = [];
            $alertsCreated = 0;
            $alertsMerged = 0;
            $detections = (array) ($data['detections'] ?? []);

            foreach ($detections as $detection) {
                $rawLabel = trim((string) ($detection['label'] ?? ''));
                $label = FishHealthCatalog::storedLabel($rawLabel);
                $descriptor = FishHealthCatalog::describe($label);
                $known = (bool) ($descriptor['known'] ?? false);
                $confidence = (float) ($detection['confidence'] ?? 0);
                $count = (int) ($detection['count'] ?? 1);

                $event = DetectionEvent::create([
                    'pond_id' => $device->pond_id,
                    'device_id' => $device->id,
                    'detected_at' => $detectedAt,
                    'label' => $label,
                    'confidence' => $confidence,
                    'count' => $count,
                    'model_name' => (string) ($data['model']['name'] ?? ''),
                    'model_version' => (string) ($data['model']['version'] ?? ''),
                    'snapshot_path' => $snapshotPath,
                    'source_mode' => $sourceMode,
                ]);

                $effectiveLevel = FishHealthCatalog::effectiveLevel(
                    $label,
                    $latestDissolvedOxygen,
                    $normalMin !== null ? (float) $normalMin : null
                );

                $alert = null;
                $action = null;

                if ($known && $confidence >= $minimumConfidence && FishHealthCatalog::createsAlert($label)) {
                    $recorded = $this->alertManager->record($event, $effectiveLevel);
                    $alert = $recorded['alert'];
                    $action = $recorded['action'];

                    if ($action === 'created') {
                        $alertsCreated++;
                    } else {
                        $alertsMerged++;
                    }
                }

                $events[] = array_merge(
                    (new DetectionEventResource($event))->resolve(),
                    [
                        'alert_action' => $action,
                        'alert_id' => $alert?->id,
                    ]
                );
            }

            return [
                'pond_id' => $device->pond_id,
                'device_id' => $device->id,
                'detected_at' => $detectedAt->toIso8601String(),
                'received' => count($events),
                'alerts_created' => $alertsCreated,
                'alerts_merged' => $alertsMerged,
                'snapshot_stored' => $snapshotPath !== null,
                'events' => $events,
            ];
        });
    }

    /**
     * Simpan snapshot pada disk privat. Tidak pernah memakai disk publik.
     */
    private function storeSnapshot(UploadedFile $file, int $pondId): string
    {
        $extension = strtolower($file->extension() ?: 'jpg');
        $directory = sprintf('detections/%d/%s', $pondId, now()->format('Y/m'));
        $name = Str::uuid()->toString().'.'.$extension;
        $path = $file->storeAs($directory, $name, 'local');

        if (! is_string($path) || ! Storage::disk('local')->exists($path)) {
            throw new RuntimeException('Snapshot deteksi gagal disimpan.');
        }

        return $path;
    }

    private function latestDissolvedOxygen(int $pondId): ?float
    {
        $value = SensorReading::query()
            ->where('pond_id', $pondId)
            ->whereNotNull('dissolved_oxygen')
            ->orderByDesc('recorded_at')
            ->value('dissolved_oxygen');

        return $value === null ? null : (float) $value;
    }
}
