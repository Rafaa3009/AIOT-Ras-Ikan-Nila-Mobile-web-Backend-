<?php

namespace App\Http\Resources;

use App\Support\FishHealthCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DetectionEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $descriptor = FishHealthCatalog::describe((string) $this->label);
        $hasSnapshot = $this->snapshot_path !== null;

        return [
            'id' => $this->id,
            'pond_id' => $this->pond_id,
            'device_id' => $this->device_id,
            'detected_at' => $this->detected_at?->toIso8601String(),
            'source_mode' => $this->source_mode,
            'label' => $this->label,
            'label_name' => $descriptor['name'] ?? 'Tidak dikenal',
            'known' => (bool) ($descriptor['known'] ?? false),
            'mode' => $descriptor['mode'] ?? null,
            'level' => $descriptor['level'] ?? 'info',
            'confidence' => (float) $this->confidence,
            'count' => (int) $this->count,
            'model_name' => $this->model_name,
            'model_version' => $this->model_version,
            'snapshot_available' => $hasSnapshot,
            // URL tetap memerlukan token; tidak ada berkas pada disk publik.
            'snapshot_url' => $hasSnapshot
                ? url("/api/v1/ponds/{$this->pond_id}/detections/{$this->id}/snapshot")
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
