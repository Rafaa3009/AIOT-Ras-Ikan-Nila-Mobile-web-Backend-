<?php

namespace App\Services\Forecast;

use Carbon\Carbon;

/**
 * Membersihkan dan menyeragamkan deret waktu sensor.
 *
 * Data mentah bisa tidak lengkap, tidak berurutan, atau berisi nilai di luar
 * batas fisik. Setelah dibersihkan, data diresample ke langkah tetap agar
 * model Holt yang mengasumsikan jarak waktu sama tetap valid.
 */
class SeriesPreprocessor
{
    /**
     * @param  array<int, array{at: Carbon|string, value: float|int|null}>  $samples
     * @param  array{physical_min: float, physical_max: float}  $range
     * @return array{
     *     points: array<int, array{at: Carbon, value: float}>,
     *     raw_count: int,
     *     valid_count: int,
     *     latest: float|null,
     *     previous: float|null
     * }
     */
    public function prepare(array $samples, array $range, int $stepMinutes): array
    {
        $rawCount = count($samples);
        $valid = [];

        foreach ($samples as $sample) {
            $value = $sample['value'] ?? null;

            if ($value === null || ! is_numeric($value)) {
                continue;
            }

            $value = (float) $value;

            if (! is_finite($value)
                || $value < (float) $range['physical_min']
                || $value > (float) $range['physical_max']) {
                continue;
            }

            $valid[] = [
                'at' => $sample['at'] instanceof Carbon
                    ? $sample['at']->copy()
                    : Carbon::parse((string) $sample['at']),
                'value' => $value,
            ];
        }

        usort($valid, fn (array $a, array $b): int => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());

        $validCount = count($valid);

        if ($validCount === 0) {
            return [
                'points' => [],
                'raw_count' => $rawCount,
                'valid_count' => 0,
                'latest' => null,
                'previous' => null,
            ];
        }

        $stepSeconds = max(60, $stepMinutes * 60);
        $base = $valid[0]['at']->getTimestamp();
        $buckets = [];

        foreach ($valid as $sample) {
            $index = intdiv($sample['at']->getTimestamp() - $base, $stepSeconds);
            $buckets[$index] ??= ['sum' => 0.0, 'count' => 0];
            $buckets[$index]['sum'] += $sample['value'];
            $buckets[$index]['count']++;
        }

        ksort($buckets);
        $firstIndex = array_key_first($buckets);
        $lastIndex = array_key_last($buckets);
        $points = [];

        for ($index = $firstIndex; $index <= $lastIndex; $index++) {
            if (isset($buckets[$index])) {
                $value = $buckets[$index]['sum'] / $buckets[$index]['count'];
            } else {
                // Isi celah internal dengan interpolasi linear agar jarak titik
                // tetap sama, tanpa mengarang data di luar rentang pengamatan.
                $previousIndex = $this->previousKnownIndex($buckets, $index);
                $nextIndex = $this->nextKnownIndex($buckets, $index, $lastIndex);

                if ($previousIndex === null || $nextIndex === null) {
                    continue;
                }

                $previousValue = $buckets[$previousIndex]['sum'] / $buckets[$previousIndex]['count'];
                $nextValue = $buckets[$nextIndex]['sum'] / $buckets[$nextIndex]['count'];
                $ratio = ($index - $previousIndex) / ($nextIndex - $previousIndex);
                $value = $previousValue + ($nextValue - $previousValue) * $ratio;
            }

            $points[] = [
                'at' => Carbon::createFromTimestamp($base + $index * $stepSeconds, 'UTC'),
                'value' => (float) $value,
            ];
        }

        return [
            'points' => $points,
            'raw_count' => $rawCount,
            'valid_count' => $validCount,
            'latest' => $valid[$validCount - 1]['value'],
            'previous' => $validCount > 1 ? $valid[$validCount - 2]['value'] : null,
        ];
    }

    /**
     * @param  array<int, array{sum: float, count: int}>  $buckets
     */
    private function previousKnownIndex(array $buckets, int $index): ?int
    {
        for ($candidate = $index - 1; $candidate >= array_key_first($buckets); $candidate--) {
            if (isset($buckets[$candidate])) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{sum: float, count: int}>  $buckets
     */
    private function nextKnownIndex(array $buckets, int $index, int $lastIndex): ?int
    {
        for ($candidate = $index + 1; $candidate <= $lastIndex; $candidate++) {
            if (isset($buckets[$candidate])) {
                return $candidate;
            }
        }

        return null;
    }
}
