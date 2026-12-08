<?php

namespace Database\Factories;

use App\Models\DetectionEvent;
use App\Models\Pond;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DetectionEvent>
 */
class DetectionEventFactory extends Factory
{
    protected $model = DetectionEvent::class;

    public function definition(): array
    {
        $labels = array_keys((array) config('fish_health.labels', []));

        return [
            'pond_id' => Pond::factory(),
            'device_id' => null,
            'detected_at' => now(),
            'label' => $labels === [] ? 'ikan_mati' : $this->faker->randomElement($labels),
            'confidence' => $this->faker->randomFloat(3, 0.6, 0.99),
            'count' => 1,
            'model_name' => 'YOLOv8',
            'model_version' => '1.0.0',
            'snapshot_path' => null,
            'source_mode' => DetectionEvent::SOURCE_KOLAM,
        ];
    }

    public function sample(): static
    {
        return $this->state(fn (): array => [
            'source_mode' => DetectionEvent::SOURCE_SAMPEL,
            'label' => 'sirip_rusak',
        ]);
    }

    public function unknown(): static
    {
        return $this->state(fn (): array => [
            'label' => 'tidak_dikenal',
        ]);
    }
}
