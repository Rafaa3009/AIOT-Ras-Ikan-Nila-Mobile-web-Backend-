<?php

namespace App\Services\Forecast;

/**
 * Baseline "nilai terakhir" (random walk / naive forecast).
 *
 * Semua langkah masa depan memakai nilai terakhir data latih. Residual satu
 * langkah adalah selisih antar nilai berurutan, sehingga pita ketidakpastian
 * tetap dapat dihitung tanpa mengasumsikan tren.
 */
class NaiveForecaster
{
    /**
     * @param  array<int, float>  $values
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

        $level = $values[$count - 1];
        $fitted = [];
        $residuals = [];

        for ($index = 0; $index < $count; $index++) {
            $fitted[$index] = $index === 0 ? $values[0] : $values[$index - 1];

            if ($index > 0) {
                $residuals[] = $values[$index] - $values[$index - 1];
            }
        }

        $forecast = [];

        for ($step = 1; $step <= $horizonSteps; $step++) {
            $forecast[$step] = $level;
        }

        return [
            'forecast' => $forecast,
            'fitted' => $fitted,
            'residuals' => $residuals,
            'level' => $level,
            'trend' => 0.0,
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
