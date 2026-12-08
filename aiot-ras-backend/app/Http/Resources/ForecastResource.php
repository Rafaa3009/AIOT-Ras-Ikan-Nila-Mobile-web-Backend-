<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ForecastResource extends JsonResource
{
    /**
     * Respons prediksi tidak dibungkus "data" agar kontraknya datar.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'pond_id' => (int) $data['pond_id'],
            'generated_at' => $data['generated_at'],
            'status' => $data['status'],
            'status_reason' => $data['status_reason'],
            'model' => $data['model'],
            'horizon_hours' => (int) $data['horizon_hours'],
            'step_minutes' => (int) $data['step_minutes'],
            'parameters' => $data['parameters'],
            'recommendations' => $data['recommendations'],
            'disclaimer' => $data['disclaimer'],
        ];
    }
}
