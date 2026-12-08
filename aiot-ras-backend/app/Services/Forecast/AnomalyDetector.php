<?php

namespace App\Services\Forecast;

/**
 * Deteksi anomali berbasis residual model dan skor robust median/MAD.
 *
 * Residual membuat lonjakan mendadak terlihat tanpa menandai tren lambat
 * sebagai anomali: tren sudah diserap oleh level dan trend Holt. Jenis
 * anomali dibedakan dari besar perubahan satu langkah terakhir.
 */
class AnomalyDetector
{
    /**
     * @param  array<int, float>  $values  Titik hasil resample.
     * @param  array<int, float>  $residuals  Residual satu langkah ke depan.
     * @return array{is_anomaly: bool, score: float|null, kind: string|null}
     */
    public function detect(array $values, array $residuals, float $threshold): array
    {
        $values = array_values(array_map('floatval', $values));
        $residuals = array_values(array_map('floatval', $residuals));

        if (count($values) < 3 || count($residuals) === 0) {
            return ['is_anomaly' => false, 'score' => 0.0, 'kind' => null];
        }

        $latestResidual = $residuals[count($residuals) - 1];
        $median = $this->median($residuals);
        $mad = $this->median(array_map(
            fn (float $residual): float => abs($residual - $median),
            $residuals
        ));

        $score = $this->robustScore($latestResidual, $median, $mad, $residuals);
        $isAnomaly = $score > $threshold;

        if (! $isAnomaly) {
            return ['is_anomaly' => false, 'score' => round($score, 3), 'kind' => null];
        }

        $latestStep = $values[count($values) - 1] - $values[count($values) - 2];
        $steps = [];

        for ($index = 1; $index < count($values); $index++) {
            $steps[] = abs($values[$index] - $values[$index - 1]);
        }

        $medianStep = $this->median($steps);
        $kind = abs($latestStep) > max(3.0 * $medianStep, 1e-9) ? 'spike' : 'trend';

        return [
            'is_anomaly' => true,
            'score' => round(min($score, 999.0), 3),
            'kind' => $kind,
        ];
    }

    /**
     * @param  array<int, float>  $residuals
     */
    private function robustScore(float $latest, float $median, float $mad, array $residuals): float
    {
        if ($mad > 1e-9) {
            return 0.6745 * abs($latest - $median) / $mad;
        }

        $meanAbsolute = array_sum(array_map(
            fn (float $residual): float => abs($residual - $median),
            $residuals
        )) / count($residuals);

        if ($meanAbsolute > 1e-9) {
            return abs($latest - $median) / $meanAbsolute;
        }

        return abs($latest - $median) > 1e-9 ? 999.0 : 0.0;
    }

    /**
     * @param  array<int, float>  $values
     */
    private function median(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }

        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 0
            ? ($values[$middle - 1] + $values[$middle]) / 2
            : $values[$middle];
    }
}
