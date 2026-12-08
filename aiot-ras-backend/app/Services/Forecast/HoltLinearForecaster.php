<?php

namespace App\Services\Forecast;

/**
 * Holt's linear trend (double exponential smoothing) dengan peredam tren.
 *
 * phi = 1.0 menghasilkan Holt klasik (tren diteruskan penuh). phi < 1 meredam
 * tren secara bertahap sehingga ramalan jangka pendek tidak melaju terlalu
 * jauh ketika tren historis berubah arah ("damped trend"). Nilai alpha, beta,
 * dan phi dapat ditimpa per pemanggilan agar bisa diatur per parameter.
 */
class HoltLinearForecaster
{
    public function __construct(
        private readonly float $alpha = 0.5,
        private readonly float $beta = 0.3,
        private readonly float $phi = 0.9,
    ) {}

    /**
     * @param  array<int, float>  $values  Nilai berurutan dengan jarak waktu tetap.
     * @return array{
     *     forecast: array<int, float>,
     *     fitted: array<int, float>,
     *     residuals: array<int, float>,
     *     level: float,
     *     trend: float,
     *     residual_std: float
     * }
     */
    public function forecast(
        array $values,
        int $horizonSteps,
        ?float $alpha = null,
        ?float $beta = null,
        ?float $phi = null,
    ): array {
        $alpha = $this->normalize($alpha ?? $this->alpha, 0.01, 1.0);
        $beta = $this->normalize($beta ?? $this->beta, 0.01, 1.0);
        $phi = $this->normalize($phi ?? $this->phi, 0.0, 1.0);

        $values = array_values(array_map('floatval', $values));
        $count = count($values);

        if ($count === 0) {
            return [
                'forecast' => [],
                'fitted' => [],
                'residuals' => [],
                'level' => 0.0,
                'trend' => 0.0,
                'residual_std' => 0.0,
            ];
        }

        $level = $values[0];
        $trend = $count > 1 ? $values[1] - $values[0] : 0.0;
        $fitted = [$level];
        $residuals = [];

        for ($index = 1; $index < $count; $index++) {
            // Satu langkah ke depan memakai tren yang sudah teredam.
            $prediction = $level + $phi * $trend;
            $fitted[$index] = $prediction;
            $residuals[$index - 1] = $values[$index] - $prediction;

            $previousLevel = $level;
            $level = $alpha * $values[$index] + (1 - $alpha) * ($level + $phi * $trend);
            $trend = $beta * ($level - $previousLevel) + (1 - $beta) * $phi * $trend;
        }

        $forecast = [];

        for ($step = 1; $step <= $horizonSteps; $step++) {
            $forecast[$step] = $level + $this->dampedTrendSum($phi, $step) * $trend;
        }

        return [
            'forecast' => $forecast,
            'fitted' => $fitted,
            'residuals' => $residuals,
            'level' => $level,
            'trend' => $trend,
            'residual_std' => $this->residualStandardDeviation($residuals),
        ];
    }

    /**
     * phi + phi^2 + ... + phi^h. Untuk phi = 1 hasilnya h (Holt klasik).
     */
    private function dampedTrendSum(float $phi, int $steps): float
    {
        if (abs($phi - 1.0) < 1e-9) {
            return (float) $steps;
        }

        return $phi * (1 - $phi ** $steps) / (1 - $phi);
    }

    private function normalize(float $value, float $min, float $max): float
    {
        if (! is_finite($value)) {
            return $min;
        }

        return max($min, min($max, $value));
    }

    /**
     * @param  array<int, float>  $residuals
     */
    private function residualStandardDeviation(array $residuals): float
    {
        $count = count($residuals);

        if ($count === 0) {
            return 0.0;
        }

        $sumSquares = 0.0;

        foreach ($residuals as $residual) {
            $sumSquares += $residual * $residual;
        }

        return sqrt($sumSquares / $count);
    }
}
