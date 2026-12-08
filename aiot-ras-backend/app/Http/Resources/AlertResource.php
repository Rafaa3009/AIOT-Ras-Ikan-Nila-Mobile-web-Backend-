<?php

namespace App\Http\Resources;

use App\Models\Alert;
use App\Support\FishHealthCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isDetection = $this->type === Alert::TYPE_DETECTION;
        $label = $isDetection && $this->detection_label !== null
            ? FishHealthCatalog::describe((string) $this->detection_label)
            : null;

        return [
            'id' => $this->id,
            'pond_id' => $this->pond_id,
            'type' => $this->type ?? Alert::TYPE_SENSOR,
            'parameter' => $this->parameter,
            'detection_label' => $this->detection_label,
            'detection_label_name' => $label['name'] ?? null,
            'detection_level' => $label['level'] ?? null,
            'detection_count' => $this->detection_count,
            'detection_last_seen_at' => $this->detection_last_seen_at?->toIso8601String(),
            'level' => $this->level,
            'direction' => $this->direction,
            'value' => $this->value,
            'message' => $this->message,
            'triggered_at' => $this->triggered_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'read_at' => $this->read_at?->toIso8601String(),
            'is_active' => $this->resolved_at === null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
