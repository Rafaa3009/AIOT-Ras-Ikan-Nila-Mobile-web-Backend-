<?php

namespace Tests\Unit;

use App\Services\Forecast\RecommendationBuilder;
use Tests\TestCase;

class RecommendationBuilderTest extends TestCase
{
    public function test_recommendations_are_limited_to_three_and_sorted_by_severity(): void
    {
        $parameters = [
            'ph' => $this->parameter('ph', 'pH', 'normal', 'normal', null, [
                'normal_max' => $this->eta(8.5, 2.5, 'high'),
            ]),
            'temperature' => $this->parameter('temperature', 'Suhu', 'danger', 'high', 33.5),
            'turbidity' => $this->parameter('turbidity', 'Kekeruhan', 'normal', 'normal', null, [], [
                'is_anomaly' => true,
                'score' => 5.2,
                'kind' => 'spike',
            ]),
            'ammonia' => $this->parameter('ammonia', 'Amonia', 'normal', 'normal', null, [
                'danger_max' => $this->eta(0.20, 4.0, 'high'),
            ]),
        ];

        $recommendations = app(RecommendationBuilder::class)->build($parameters, 'ok', null, 6);

        $this->assertCount(3, $recommendations);
        $this->assertSame('danger', $recommendations[0]['level']);
        $this->assertSame('danger', $recommendations[1]['level']);
        $this->assertContains($recommendations[2]['level'], ['warning', 'info']);

        foreach ($recommendations as $recommendation) {
            $this->assertArrayHasKey('code', $recommendation);
            $this->assertArrayHasKey('level', $recommendation);
            $this->assertArrayHasKey('message', $recommendation);
            $this->assertArrayHasKey('reason', $recommendation);
            $this->assertStringContainsString('perkiraan', $recommendation['disclaimer']);
            $this->assertNotSame('', $recommendation['message']);
        }

        $codes = array_column($recommendations, 'code');
        $this->assertSame($codes, array_values(array_unique($codes)));
    }

    public function test_data_insufficient_returns_info_recommendation(): void
    {
        $recommendations = app(RecommendationBuilder::class)->build(
            [],
            'data_tidak_cukup',
            'Hanya 5 titik valid dalam 24 jam terakhir.',
            6
        );

        $this->assertCount(1, $recommendations);
        $this->assertSame('forecast.data_insufficient', $recommendations[0]['code']);
        $this->assertSame('info', $recommendations[0]['level']);
        $this->assertSame('Hanya 5 titik valid dalam 24 jam terakhir.', $recommendations[0]['reason']);
    }

    public function test_all_normal_returns_single_info_recommendation(): void
    {
        $parameters = [
            'ph' => $this->parameter('ph', 'pH', 'normal', 'normal', 7.2),
        ];

        $recommendations = app(RecommendationBuilder::class)->build($parameters, 'ok', null, 6);

        $this->assertCount(1, $recommendations);
        $this->assertSame('forecast.all_normal', $recommendations[0]['code']);
        $this->assertStringContainsString('rentang normal', $recommendations[0]['message']);
    }

    public function test_partial_insufficient_data_names_the_parameters(): void
    {
        $parameters = [
            'ph' => $this->parameter('ph', 'pH', 'normal', 'normal', 7.2),
            'temperature' => ['label' => 'Suhu', 'status' => 'data_tidak_cukup'],
        ];

        $recommendations = app(RecommendationBuilder::class)->build($parameters, 'ok', null, 6);

        $this->assertCount(1, $recommendations);
        $this->assertSame('forecast.partial_insufficient', $recommendations[0]['code']);
        $this->assertSame('info', $recommendations[0]['level']);
        $this->assertStringContainsString('Suhu', $recommendations[0]['reason']);
    }

    public function test_missing_threshold_asks_admin_to_configure_instead_of_all_normal(): void
    {
        $parameters = [
            'ph' => $this->parameter('ph', 'pH', 'ambang_belum_diatur', null, 7.2),
            'temperature' => $this->parameter('temperature', 'Suhu', 'normal', 'normal', 28.0),
        ];

        $recommendations = app(RecommendationBuilder::class)->build($parameters, 'ok', null, 6);

        $this->assertCount(1, $recommendations);
        $this->assertSame('forecast.threshold_missing', $recommendations[0]['code']);
        $this->assertSame('warning', $recommendations[0]['level']);
        $this->assertStringContainsString('pH', $recommendations[0]['message']);
        $this->assertNotSame('forecast.all_normal', $recommendations[0]['code']);
    }

    /**
     * @param  array<string, array{value: float, in_hours: float, direction: string}|null>  $eta
     * @param  array<string, mixed>|null  $anomaly
     * @return array<string, mixed>
     */
    private function parameter(
        string $key,
        string $label,
        string $status,
        ?string $direction,
        ?float $current,
        array $eta = [],
        ?array $anomaly = null,
    ): array {
        $thresholdEta = [
            'normal_min' => null,
            'normal_max' => null,
            'danger_min' => null,
            'danger_max' => null,
        ];

        foreach ($eta as $name => $value) {
            $thresholdEta[$name] = $value;
        }

        return [
            'label' => $label,
            'unit' => $key === 'temperature' ? '°C' : '',
            'current' => $current,
            'status' => $status,
            'direction' => $direction,
            'threshold_eta' => $thresholdEta,
            'anomaly' => $anomaly ?? ['is_anomaly' => false, 'score' => 0.0, 'kind' => null],
            'trend' => 'stable',
        ];
    }

    /**
     * @return array{value: float, in_hours: float, direction: string}
     */
    private function eta(float $value, float $hours, string $direction): array
    {
        return [
            'value' => $value,
            'in_hours' => $hours,
            'direction' => $direction,
            'at' => '2026-12-08T15:00:00+00:00',
        ];
    }
}
