<?php

namespace App\Services\Detection;

use App\Support\SensorParameter;

/**
 * Menyusun maksimal tiga saran gabungan dari deteksi terbaru, status sensor
 * terakhir, dan (bila tersedia) hasil prediksi. Semua saran adalah dugaan
 * awal dan tidak pernah memuat nama obat atau dosis.
 */
class DetectionRecommendationBuilder
{
    private const LEVEL_RANK = ['info' => 1, 'waspada' => 2, 'bahaya' => 3];

    /**
     * @param  array<int, array{label: string, level: string, mode: ?string, count: int}>  $detections
     * @param  array<string, array{label: string, value: ?float, level: string, direction: ?string, normal_min: ?float, normal_max: ?float}>  $parameters
     * @param  array<string, mixed>|null  $forecast
     * @return array<int, array<string, mixed>>
     */
    public function build(array $detections, array $parameters, ?array $forecast = null): array
    {
        $byLabel = [];

        foreach ($detections as $detection) {
            $byLabel[$detection['label']] = $detection;
        }

        $issues = [];

        foreach ($parameters as $key => $parameter) {
            if (in_array($parameter['level'], ['warning', 'danger'], true)) {
                $issues[$key] = $parameter;
            }
        }

        $issueLabels = array_map(
            fn (string $key, array $parameter): string => $parameter['label'] ?: SensorParameter::label($key),
            array_keys($issues),
            array_values($issues)
        );

        $recommendations = [];

        $megap = $byLabel['ikan_megap'] ?? null;
        $dissolvedOxygen = $parameters['dissolved_oxygen'] ?? null;

        if ($megap !== null && $this->isBelowNormal($dissolvedOxygen)) {
            $level = $this->maxLevel(
                (string) $megap['level'],
                ($dissolvedOxygen['level'] ?? null) === 'danger' ? 'bahaya' : 'waspada'
            );
            $recommendations[] = $this->recommendation('megap_low_do', $level, 100);
        }

        $dead = $byLabel['ikan_mati'] ?? null;
        $ammonia = $parameters['ammonia'] ?? null;

        if ($dead !== null && in_array($ammonia['level'] ?? null, ['warning', 'danger'], true)) {
            $recommendations[] = $this->recommendation('dead_high_ammonia', 'bahaya', 95);
        }

        $sample = $this->strongestSampleDetection($byLabel);

        if ($sample !== null && $issues !== []) {
            $recommendations[] = $this->recommendation(
                'sample_bad_water',
                $this->maxLevel((string) $sample['level'], $this->issueLevel($issues)),
                80,
                ['parameters' => implode(', ', $issueLabels)]
            );
        }

        if ($dead !== null) {
            $recommendations[] = $this->recommendation('dead_general', 'bahaya', 70);
        }

        $strongestDetection = $this->strongestDetection($byLabel);

        if ($strongestDetection !== null) {
            $recommendations[] = $this->recommendation(
                'detection_watch',
                (string) $strongestDetection['level'],
                50
            );
        }

        if ($issues !== []) {
            $recommendations[] = $this->recommendation(
                'water_problem',
                $this->issueLevel($issues),
                40,
                ['parameters' => implode(', ', $issueLabels)]
            );
        }

        $forecastRisk = $this->forecastRisk($forecast);

        if ($forecastRisk !== null) {
            $recommendations[] = $this->recommendation(
                'forecast_risk',
                $forecastRisk['level'],
                30,
                ['parameters' => implode(', ', $forecastRisk['parameters'])]
            );
        }

        usort($recommendations, fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);
        $recommendations = array_slice($recommendations, 0, 3);

        return array_map(function (array $recommendation): array {
            unset($recommendation['priority']);

            return $recommendation;
        }, $recommendations);
    }

    /**
     * @param  array<string, array{label: string, level: string, mode: ?string, count: int}>  $byLabel
     * @return array{label: string, level: string, mode: ?string, count: int}|null
     */
    private function strongestSampleDetection(array $byLabel): ?array
    {
        $matches = array_filter(
            $byLabel,
            fn (array $detection): bool => ($detection['mode'] ?? null) === 'sampel'
                && in_array($detection['level'], ['waspada', 'bahaya'], true)
        );

        return $this->strongestDetection($matches);
    }

    /**
     * @param  array<string, array{label: string, level: string, mode: ?string, count: int}>  $byLabel
     * @return array{label: string, level: string, mode: ?string, count: int}|null
     */
    private function strongestDetection(array $byLabel): ?array
    {
        $strongest = null;

        foreach ($byLabel as $detection) {
            if (! in_array($detection['level'], ['waspada', 'bahaya'], true)) {
                continue;
            }

            if ($strongest === null || self::LEVEL_RANK[$detection['level']] > self::LEVEL_RANK[$strongest['level']]) {
                $strongest = $detection;
            }
        }

        return $strongest;
    }

    /**
     * @param  array{level?: string, value?: ?float, normal_min?: ?float}|null  $parameter
     */
    private function isBelowNormal(?array $parameter): bool
    {
        if ($parameter === null) {
            return false;
        }

        if (in_array($parameter['level'] ?? null, ['warning', 'danger'], true)) {
            return true;
        }

        $value = $parameter['value'] ?? null;
        $normalMin = $parameter['normal_min'] ?? null;

        return $value !== null && $normalMin !== null && $value < $normalMin;
    }

    /**
     * @param  array<string, array{label: string, value: ?float, level: string, direction: ?string, normal_min: ?float, normal_max: ?float}>  $issues
     */
    private function issueLevel(array $issues): string
    {
        foreach ($issues as $issue) {
            if ($issue['level'] === 'danger') {
                return 'bahaya';
            }
        }

        return 'waspada';
    }

    /**
     * @return array{level: string, parameters: array<int, string>}|null
     */
    private function forecastRisk(?array $forecast): ?array
    {
        if ($forecast === null || ! isset($forecast['parameters']) || ! is_array($forecast['parameters'])) {
            return null;
        }

        $parameters = [];
        $level = 'waspada';

        foreach ($forecast['parameters'] as $key => $parameter) {
            $status = $parameter['status'] ?? null;
            $eta = $parameter['threshold_eta'] ?? null;
            $crossing = is_array($eta) && array_filter($eta, fn ($value): bool => $value !== null) !== [];

            if (! in_array($status, ['warning', 'danger'], true) && ! $crossing) {
                continue;
            }

            $parameters[] = $parameter['label'] ?? SensorParameter::label((string) $key);

            if ($status === 'danger') {
                $level = 'bahaya';
            }
        }

        if ($parameters === []) {
            return null;
        }

        return ['level' => $level, 'parameters' => array_values(array_unique($parameters))];
    }

    /**
     * @param  array<string, mixed>  $replace
     * @return array<string, mixed>
     */
    private function recommendation(string $key, string $level, int $priority, array $replace = []): array
    {
        return [
            'code' => 'detection.'.$key,
            'level' => $level,
            'label' => (string) __('detection.recommendations.label', [], 'id'),
            'message' => (string) __("detection.recommendations.{$key}.message", $replace, 'id'),
            'reason' => (string) __("detection.recommendations.{$key}.reason", $replace, 'id'),
            'disclaimer' => (string) __('detection.disclaimer', [], 'id'),
            'priority' => $priority,
        ];
    }

    private function maxLevel(string $a, string $b): string
    {
        return (self::LEVEL_RANK[$a] ?? 0) >= (self::LEVEL_RANK[$b] ?? 0) ? $a : $b;
    }
}
