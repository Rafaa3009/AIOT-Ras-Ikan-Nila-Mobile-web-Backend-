<?php

namespace App\Http\Resources;

use App\Support\SensorParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PondResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $showControlMode = $request->is('api/admin/*') || $request->user()?->role === 'admin';

        return [
            'id' => $this->id,
            'name' => $this->name,
            'location' => $this->location,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'is_active' => (bool) $this->is_active,
            'overall_status' => $this->computed_overall_status,
            'active_alerts_count' => (int) ($this->active_alerts_count ?? ($this->relationLoaded('activeAlerts') ? $this->activeAlerts->count() : 0)),
            'device_offline' => (bool) ($this->computed_device_offline ?? true),
            'last_reading_at' => $this->computed_last_reading_at,
            // Ringkasan bacaan terbaru agar Beranda mobile tidak perlu
            // memanggil satu endpoint per kolam (tetap data dari service).
            'latest_reading' => $this->when(
                $this->relationLoaded('latestReading'),
                function (): ?array {
                    $reading = $this->latestReading;

                    if ($reading === null) {
                        return null;
                    }

                    $statuses = $this->computed_parameter_statuses ?? [];
                    $parameters = [];

                    foreach (SensorParameter::all() as $parameter) {
                        $value = $reading->{$parameter};

                        $parameters[$parameter] = [
                            'value' => $value !== null ? (float) $value : null,
                            'unit' => SensorParameter::unit($parameter),
                            'status' => $value !== null ? ($statuses[$parameter] ?? null) : null,
                        ];
                    }

                    return [
                        'recorded_at' => $reading->recorded_at?->toIso8601String(),
                        'parameters' => $parameters,
                    ];
                },
            ),
            'control_mode' => $this->when($showControlMode, $this->control_mode),
            'devices_count' => $this->whenCounted('devices'),
            'devices' => DeviceResource::collection($this->whenLoaded('devices')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
