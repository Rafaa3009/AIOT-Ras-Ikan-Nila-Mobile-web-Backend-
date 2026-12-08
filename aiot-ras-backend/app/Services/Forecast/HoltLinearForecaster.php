<?php

namespace App\Services\Forecast;

/**
 * Holt's linear trend (double exponential smoothing).
 *
 * Dipilih karena data sensor pendek (puluhan titik) sering mengandung tren
 * lambat sekaligus derau. Holt memisahkan level dan tren, lebih tahan derau
 * daripada regresi linear tunggal, dan tetap mudah dijelaskan: setiap titik
 * baru memperbarui perkiraan level serta kemiringan tren.
 */
class HoltLinearForecaster
{
    public function __construct(
        private readonly float $alpha = 0.5,
        private readonly float $beta = 0.3,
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
    public function forecast(array $values, int $horizonSteps): array
    {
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
            $prediction = $level + $trend;
            $fitted[$index] = $prediction;
            $residuals[$index - 1] = $values[$index] - $prediction;

            $previousLevel = $level;
            $level = $this->alpha * $values[$index] + (1 - $this->alpha) * ($level + $trend);
            $trend = $this->beta * ($level - $previousLevel) + (1 - $this->beta) * $trend;
        }

        $forecast = [];

        for ($step = 1; $step <= $horizonSteps; $step++) {
            $forecast[$step] = $level + $step * $trend;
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
