<?php

namespace App\Services\Forecast;

use App\Models\Pond;
use App\Models\Threshold;
use App\Support\SensorParameter;
use App\Support\ThresholdEvaluator;
use Illuminate\Support\Facades\Cache;

/**
 * Orkestrator prediksi kolam. Model dan rekomendasi dipisah ke kelas kecil
 * agar rumus statistik dapat diuji tanpa database maupun HTTP.
 */
class ForecastService
{
    public function __construct(
        private readonly SeriesPreprocessor $preprocessor,
        private readonly HoltLinearForecaster $forecaster,
        private readonly AnomalyDetector $anomalyDetector,
        private readonly RecommendationBuilder $recommendations,
    ) {}

    /**
     * @param  array<int, string>|null  $parameters
     * @return array<string, mixed>
     */
    public function forecast(Pond $pond, ?int $horizonHours = null, ?array $parameters = null): array
    {
        $horizonHours = $this->resolveHorizon($horizonHours);
        $parameters = $this->resolveParameters($parameters);
        $cacheSeconds = (int) config('forecast.cache_seconds', 60);

        if ($cacheSeconds <= 0) {
            return $this->build($pond, $horizonHours, $parameters);
        }

        $key = sprintf(
            'forecast:v1:%d:%d:%s',
            $pond->id,
            $horizonHours,
            implode(',', $parameters)
        );

        return Cache::remember($key, now()->addSeconds($cacheSeconds), fn (): array => $this->build($pond, $horizonHours, $parameters));
    }

    /**
     * Versi tanpa cache, dipakai perintah backtest dan pengujian.
     *
     * @param  array<int, string>  $parameters
     * @return array<string, mixed>
     */
    public function build(Pond $pond, int $horizonHours, array $parameters): array
    {
        $locale = (string) config('forecast.locale', 'id');
        $stepMinutes = max(1, (int) config('forecast.step_minutes', 30));
        $windowHours = max(1, (int) config('forecast.window_hours', 24));
        $minPoints = max(2, (int) config('forecast.min_points', 12));
        $maxPoints = max($minPoints, (int) config('forecast.max_points', 2000));
        $horizonSteps = max(1, (int) ceil($horizonHours * 60 / $stepMinutes));
        $now = now();
        $windowStart = $now->copy()->subHours($windowHours);

        $readings = $pond->readings()
            ->where('recorded_at', '>=', $windowStart)
            ->where('recorded_at', '<=', $now)
            ->orderByDesc('recorded_at')
            ->limit($maxPoints)
            ->get(array_merge(['recorded_at'], $parameters))
            ->reverse()
            ->values();

        $thresholds = Threshold::all()->keyBy('parameter');
        $results = [];
        $insufficientReasons = [];
        $insufficientCount = 0;

        foreach ($parameters as $parameter) {
            $range = config("forecast.parameters.{$parameter}");

            if (! is_array($range)) {
                continue;
            }

            $samples = $readings->map(fn ($reading): array => [
                'at' => $reading->recorded_at,
                'value' => $reading->{$parameter},
            ])->all();

            $prepared = $this->preprocessor->prepare($samples, $range, $stepMinutes);
            $threshold = $thresholds->get($parameter);
            $current = $prepared['latest'];
            $evaluation = ThresholdEvaluator::evaluate($parameter, $current, $threshold);
            $label = SensorParameter::label($parameter);
            $unit = SensorParameter::unit($parameter);
            $pointCount = count($prepared['points']);

            if ($pointCount < $minPoints) {
                $insufficientCount++;
                $reason = (string) __('forecast.status.data_tidak_cukup_reason', [
                    'points' => $pointCount,
                    'hours' => $windowHours,
                    'min' => $minPoints,
                    'step' => $stepMinutes,
                ], $locale);
                $insufficientReasons[] = $reason;

                $results[$parameter] = [
                    'label' => $label,
                    'unit' => $unit,
                    'current' => $current,
                    'status' => 'data_tidak_cukup',
                    'direction' => null,
                    'points' => $pointCount,
                    'reason' => $reason,
                    'predictions' => [],
                    'uncertainty' => null,
                    'trend' => null,
                    'trend_per_hour' => null,
                    'threshold_eta' => $this->emptyEta(),
                    'anomaly' => ['is_anomaly' => false, 'score' => null, 'kind' => null],
                ];

                continue;
            }

            $values = array_map(fn (array $point): float => $point['value'], $prepared['points']);
            $model = $this->forecaster->forecast($values, $horizonSteps);
            $decimals = SensorParameter::decimals($parameter);
            $trendPerHour = $model['trend'] * 60 / $stepMinutes;
            $epsilon = max(1e-6, abs($current ?? 0.0) * 1e-4);
            $trend = $model['trend'] > $epsilon ? 'up' : ($model['trend'] < -$epsilon ? 'down' : 'stable');
            $lastPointAt = $prepared['points'][$pointCount - 1]['at'];
            $uncertaintyFloor = max(0.01, abs($current ?? 0.0) * 0.005);
            $predictions = [];

            for ($step = 1; $step <= $horizonSteps; $step++) {
                $value = $this->clamp(
                    (float) $model['forecast'][$step],
                    (float) $range['physical_min'],
                    (float) $range['physical_max']
                );
                $halfWidth = max(
                    1.96 * $model['residual_std'] * sqrt($step),
                    $uncertaintyFloor * sqrt($step)
                );
                $at = $lastPointAt->copy()->addMinutes($step * $stepMinutes);

                $predictions[] = [
                    'at' => $at->toIso8601String(),
                    'value' => round($value, $decimals),
                    'lower' => round($this->clamp($value - $halfWidth, (float) $range['physical_min'], (float) $range['physical_max']), $decimals),
                    'upper' => round($this->clamp($value + $halfWidth, (float) $range['physical_min'], (float) $range['physical_max']), $decimals),
                ];
            }

            $thresholdEta = $this->buildEta($parameter, $current, $predictions, $threshold, $now);
            $anomaly = $this->anomalyDetector->detect(
                $values,
                $model['residuals'],
                (float) config('forecast.anomaly_threshold', 3.0)
            );

            $results[$parameter] = [
                'label' => $label,
                'unit' => $unit,
                'current' => $current,
                'status' => $evaluation->level,
                'direction' => $evaluation->direction,
                'points' => $pointCount,
                'reason' => null,
                'predictions' => $predictions,
                'uncertainty' => round(max(
                    1.96 * $model['residual_std'] * sqrt($horizonSteps),
                    $uncertaintyFloor * sqrt($horizonSteps)
                ), $decimals),
                'trend' => $trend,
                'trend_per_hour' => round($trendPerHour, 4),
                'threshold_eta' => $thresholdEta,
                'anomaly' => $anomaly,
            ];
        }

        $status = $results !== [] && $insufficientCount === count($results)
            ? 'data_tidak_cukup'
            : 'ok';
        $statusReason = $status === 'data_tidak_cukup'
            ? (string) ($insufficientReasons[0] ?? __('forecast.status.data_tidak_cukup', [], $locale))
            : null;

        $recommendations = $this->recommendations->build($results, $status, $statusReason, $horizonHours);

        return [
            'pond_id' => $pond->id,
            'generated_at' => $now->toIso8601String(),
            'status' => $status,
            'status_reason' => $statusReason,
            'model' => [
                'name' => (string) __('forecast.model.name', [], $locale),
                'version' => (string) __('forecast.model.version', [], $locale),
                'method' => (string) __('forecast.model.method', [], $locale),
            ],
            'horizon_hours' => $horizonHours,
            'step_minutes' => $stepMinutes,
            'parameters' => $results,
            'recommendations' => $recommendations,
            'disclaimer' => (string) __('forecast.disclaimer', [], $locale),
        ];
    }

    private function resolveHorizon(?int $horizonHours): int
    {
        $configured = max(1, (int) config('forecast.horizon_hours', 6));

        return min(max(1, $horizonHours ?? $configured), $configured);
    }

    /**
     * @param  array<int, string>|null  $parameters
     * @return array<int, string>
     */
    private function resolveParameters(?array $parameters): array
    {
        $configured = array_keys((array) config('forecast.parameters', []));

        if ($parameters === null || $parameters === []) {
            return $configured;
        }

        $requested = array_values(array_intersect($configured, $parameters));

        return $requested === [] ? $configured : $requested;
    }

    /**
     * @param  array<int, array{at: string, value: float, lower: float, upper: float}>  $predictions
     * @return array<string, array{value: float, in_hours: float, at: string, direction: string}|null>
     */
    private function buildEta(string $parameter, ?float $current, array $predictions, ?Threshold $threshold, mixed $generatedAt): array
    {
        $eta = $this->emptyEta();

        if ($threshold === null || $current === null) {
            return $eta;
        }

        $bounds = [
            'normal_min' => [$threshold->normal_min, 'low'],
            'normal_max' => [$threshold->normal_max, 'high'],
            'danger_min' => [$threshold->danger_min, 'low'],
            'danger_max' => [$threshold->danger_max, 'high'],
        ];

        foreach ($bounds as $key => [$bound, $direction]) {
            if ($bound === null) {
                continue;
            }

            $eta[$key] = $this->firstCrossing(
                $parameter,
                $current,
                (float) $bound,
                $direction,
                $predictions,
                $generatedAt
            );
        }

        return $eta;
    }

    /**
     * @param  array<int, array{at: string, value: float, lower: float, upper: float}>  $predictions
     * @return array{value: float, in_hours: float, at: string, direction: string}|null
     */
    private function firstCrossing(
        string $parameter,
        float $current,
        float $bound,
        string $direction,
        array $predictions,
        mixed $generatedAt
    ): ?array {
        $crossed = $direction === 'low' ? $current < $bound : $current > $bound;

        if ($crossed) {
            return [
                'value' => $bound,
                'in_hours' => 0.0,
                'at' => $generatedAt->toIso8601String(),
                'direction' => $direction,
            ];
        }

        $stepMinutes = max(1, (int) config('forecast.step_minutes', 30));

        foreach ($predictions as $index => $prediction) {
            $value = (float) $prediction['value'];
            $hit = $direction === 'low' ? $value < $bound : $value > $bound;

            if ($hit) {
                return [
                    'value' => $bound,
                    'in_hours' => round(($index + 1) * $stepMinutes / 60, 2),
                    'at' => $prediction['at'],
                    'direction' => $direction,
                ];
            }
        }

        return null;
    }

    /**
     * @return array<string, null>
     */
    private function emptyEta(): array
    {
        return [
            'normal_min' => null,
            'normal_max' => null,
            'danger_min' => null,
            'danger_max' => null,
        ];
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}
