<?php

namespace Tests\Unit;

use App\Services\Detection\DetectionRecommendationBuilder;
use Tests\TestCase;

class DetectionRecommendationBuilderTest extends TestCase
{
    private DetectionRecommendationBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new DetectionRecommendationBuilder;
    }

    public function test_dead_fish_with_high_ammonia_is_prioritized(): void
    {
        $result = $this->builder->build(
            [
                ['label' => 'ikan_mati', 'level' => 'bahaya', 'mode' => 'kolam', 'count' => 2],
            ],
            [
                'ammonia' => $this->parameter('Amonia', 0.8, 'danger', 0.0, 0.1),
                'dissolved_oxygen' => $this->parameter('Oksigen terlarut (DO)', 6.0, 'normal', 4.0, 10.0),
            ]
        );

        $this->assertCount(3, $result);
        $this->assertSame('detection.dead_high_ammonia', $result[0]['code']);
        $this->assertSame('bahaya', $result[0]['level']);
        $this->assertSame('Dugaan awal', $result[0]['label']);
        $this->assertStringContainsString('dugaan awal', $result[0]['reason']);
        $this->assertStringContainsString('bukan diagnosis', $result[0]['disclaimer']);
    }

    public function test_megap_with_low_do_is_prioritized_over_generic_advice(): void
    {
        $result = $this->builder->build(
            [
                ['label' => 'ikan_megap', 'level' => 'waspada', 'mode' => 'kolam', 'count' => 3],
            ],
            [
                'dissolved_oxygen' => $this->parameter('Oksigen terlarut (DO)', 3.1, 'warning', 4.0, 10.0),
            ]
        );

        $this->assertSame('detection.megap_low_do', $result[0]['code']);
        $this->assertContains($result[0]['level'], ['waspada', 'bahaya']);
    }

    public function test_sample_symptom_with_bad_water_is_combined(): void
    {
        $result = $this->builder->build(
            [
                ['label' => 'bintik_putih', 'level' => 'waspada', 'mode' => 'sampel', 'count' => 1],
            ],
            [
                'ph' => $this->parameter('pH', 5.0, 'danger', 6.5, 8.5),
            ]
        );

        $this->assertSame('detection.sample_bad_water', $result[0]['code']);
        $this->assertStringContainsString('pH', $result[0]['reason']);
    }

    public function test_result_is_limited_to_three_recommendations(): void
    {
        $result = $this->builder->build(
            [
                ['label' => 'ikan_mati', 'level' => 'bahaya', 'mode' => 'kolam', 'count' => 1],
                ['label' => 'ikan_megap', 'level' => 'waspada', 'mode' => 'kolam', 'count' => 1],
                ['label' => 'jamur_kapas', 'level' => 'waspada', 'mode' => 'sampel', 'count' => 1],
            ],
            [
                'ammonia' => $this->parameter('Amonia', 0.8, 'danger', 0.0, 0.1),
                'dissolved_oxygen' => $this->parameter('Oksigen terlarut (DO)', 3.1, 'warning', 4.0, 10.0),
                'ph' => $this->parameter('pH', 5.0, 'danger', 6.5, 8.5),
            ]
        );

        $this->assertCount(3, $result);
        $codes = array_column($result, 'code');
        $this->assertSame('detection.megap_low_do', $codes[0]);
        $this->assertSame('detection.dead_high_ammonia', $codes[1]);
        $this->assertSame('detection.sample_bad_water', $codes[2]);
    }

    public function test_water_problem_without_detection(): void
    {
        $result = $this->builder->build([], [
            'temperature' => $this->parameter('Suhu', 35.0, 'warning', 26.0, 32.0),
        ]);

        $this->assertCount(1, $result);
        $this->assertSame('detection.water_problem', $result[0]['code']);
        $this->assertStringContainsString('Suhu', $result[0]['reason']);
    }

    public function test_forecast_risk_uses_threshold_eta(): void
    {
        $result = $this->builder->build([], [
            'temperature' => $this->parameter('Suhu', 31.0, 'normal', 26.0, 32.0),
        ], [
            'parameters' => [
                'temperature' => [
                    'label' => 'Suhu',
                    'status' => 'normal',
                    'threshold_eta' => [
                        'normal_min' => null,
                        'normal_max' => ['value' => 32, 'in_hours' => 3.5],
                        'danger_min' => null,
                        'danger_max' => null,
                    ],
                ],
            ],
        ]);

        $this->assertCount(1, $result);
        $this->assertSame('detection.forecast_risk', $result[0]['code']);
        $this->assertStringContainsString('Suhu', $result[0]['reason']);
    }

    public function test_no_recommendation_when_everything_is_normal(): void
    {
        $result = $this->builder->build([], [
            'ph' => $this->parameter('pH', 7.2, 'normal', 6.5, 8.5),
        ]);

        $this->assertSame([], $result);
    }

    /**
     * @return array{label: string, value: float, level: string, direction: ?string, normal_min: ?float, normal_max: ?float}
     */
    private function parameter(string $label, float $value, string $level, ?float $normalMin, ?float $normalMax): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'level' => $level,
            'direction' => $level === 'normal' ? null : 'high',
            'normal_min' => $normalMin,
            'normal_max' => $normalMax,
        ];
    }
}
