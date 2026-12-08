<?php

namespace App\Services\Forecast;

use App\Support\SensorParameter;
use Illuminate\Support\Facades\Lang;

/**
 * Menyusun maksimal tiga rekomendasi dari hasil prediksi dan status terakhir.
 *
 * Aturan dibuat eksplisit agar mudah diaudit: bahaya saat ini, prediksi
 * melewati ambang bahaya, waspada saat ini, prediksi melewati ambang normal,
 * lalu anomali. Semua teks berasal dari lang/id/forecast.php.
 */
class RecommendationBuilder
{
    /**
     * @param  array<string, array<string, mixed>>  $parameters
     * @return array<int, array{code: string, level: string, message: string, reason: string, disclaimer: string}>
     */
    public function build(array $parameters, string $status, ?string $statusReason, int $horizonHours): array
    {
        $locale = (string) config('forecast.locale', 'id');
        $candidates = [];
        $insufficient = [];
        $unconfigured = [];

        foreach ($parameters as $parameter => $data) {
            if (! is_array($data) || ($data['status'] ?? null) === 'data_tidak_cukup') {
                if (is_array($data)) {
                    $insufficient[] = (string) ($data['label'] ?? SensorParameter::label($parameter));
                }

                continue;
            }

            $label = (string) ($data['label'] ?? SensorParameter::label($parameter));
            $unit = (string) ($data['unit'] ?? SensorParameter::unit($parameter));
            $current = $data['current'] ?? null;
            $currentStatus = (string) ($data['status'] ?? 'normal');
            $direction = $data['direction'] ?? null;

            if ($currentStatus === 'ambang_belum_diatur') {
                $unconfigured[] = $label;
            }

            $dangerEta = $this->earliestEta($data['threshold_eta'] ?? [], ['danger_min', 'danger_max']);
            $normalEta = $this->earliestEta($data['threshold_eta'] ?? [], ['normal_min', 'normal_max']);

            if ($currentStatus === 'danger' && is_numeric($current)) {
                $direction = $direction ?: $this->directionFromKey($data['threshold_eta'] ?? [], 'danger');
                $candidates[] = $this->candidate(
                    code: "forecast.current.danger.{$parameter}",
                    level: 'danger',
                    priority: 0.0,
                    message: $this->action($parameter, $direction, $locale, $label),
                    reason: $this->reason('current.danger', [
                        'parameter' => $label,
                    ], $locale).' '.$this->reason('current.reason', [
                        'parameter' => $label,
                        'value' => SensorParameter::formatDisplay($parameter, (float) $current),
                        'unit' => $unit,
                        'status' => $this->levelLabel($currentStatus, $locale),
                    ], $locale),
                );
            } elseif ($dangerEta !== null) {
                $direction = $dangerEta['direction'];
                $candidates[] = $this->candidate(
                    code: "forecast.danger.{$parameter}.{$direction}",
                    level: 'danger',
                    priority: 10.0 + $dangerEta['in_hours'],
                    message: $this->action($parameter, $direction, $locale, $label),
                    reason: $this->reason("forecast.danger_{$direction}", [
                        'parameter' => $label,
                        'threshold' => SensorParameter::formatDisplay($parameter, $dangerEta['value']),
                        'unit' => $unit,
                        'hours' => SensorParameter::formatNumber($dangerEta['in_hours'], 1),
                    ], $locale),
                );
            }

            if ($currentStatus === 'warning' && is_numeric($current) && ! $this->hasLevelFor($candidates, $parameter, 'danger')) {
                $direction = $direction ?: $this->directionFromKey($data['threshold_eta'] ?? [], 'normal');
                $candidates[] = $this->candidate(
                    code: "forecast.current.warning.{$parameter}",
                    level: 'warning',
                    priority: 20.0,
                    message: $this->action($parameter, $direction, $locale, $label),
                    reason: $this->reason('current.warning', [
                        'parameter' => $label,
                    ], $locale).' '.$this->reason('current.reason', [
                        'parameter' => $label,
                        'value' => SensorParameter::formatDisplay($parameter, (float) $current),
                        'unit' => $unit,
                        'status' => $this->levelLabel($currentStatus, $locale),
                    ], $locale),
                );
            } elseif ($normalEta !== null && ! $this->hasLevelFor($candidates, $parameter, 'danger')) {
                $direction = $normalEta['direction'];
                $candidates[] = $this->candidate(
                    code: "forecast.warning.{$parameter}.{$direction}",
                    level: 'warning',
                    priority: 30.0 + $normalEta['in_hours'],
                    message: $this->action($parameter, $direction, $locale, $label),
                    reason: $this->reason("forecast.warning_{$direction}", [
                        'parameter' => $label,
                        'threshold' => SensorParameter::formatDisplay($parameter, $normalEta['value']),
                        'unit' => $unit,
                        'hours' => SensorParameter::formatNumber($normalEta['in_hours'], 1),
                    ], $locale),
                );
            }

            $anomaly = $data['anomaly'] ?? null;

            if (is_array($anomaly) && ($anomaly['is_anomaly'] ?? false)) {
                $kind = ($anomaly['kind'] ?? null) === 'trend' ? 'trend' : 'spike';
                $level = $kind === 'spike' ? 'warning' : 'info';

                $candidates[] = $this->candidate(
                    code: "forecast.anomaly.{$kind}.{$parameter}",
                    level: $level,
                    priority: $kind === 'spike' ? 40.0 : 50.0,
                    message: $this->reason("anomaly.{$kind}", ['parameter' => $label], $locale),
                    reason: $this->reason('anomaly.reason', [
                        'score' => SensorParameter::formatNumber((float) ($anomaly['score'] ?? 0), 1),
                        'threshold' => SensorParameter::formatNumber((float) config('forecast.anomaly_threshold', 3.0), 1),
                    ], $locale),
                );
            }
        }

        if ($unconfigured !== []) {
            $candidates[] = $this->candidate(
                code: 'forecast.threshold_missing',
                level: 'warning',
                priority: 25.0,
                message: $this->reason('threshold_missing.message', [
                    'parameters' => implode(', ', $unconfigured),
                ], $locale),
                reason: $this->reason('threshold_missing.reason', [], $locale),
            );
        }

        if ($insufficient !== [] && $status !== 'data_tidak_cukup') {
            $candidates[] = $this->candidate(
                code: 'forecast.partial_insufficient',
                level: 'info',
                priority: 60.0,
                message: $this->reason('partial.message', [], $locale),
                reason: $this->reason('partial.reason', [
                    'parameters' => implode(', ', $insufficient),
                ], $locale),
            );
        }

        if ($candidates === []) {
            if ($status === 'data_tidak_cukup') {
                $candidates[] = $this->candidate(
                    code: 'forecast.data_insufficient',
                    level: 'info',
                    priority: 90.0,
                    message: $this->reason('data_insufficient.message', [], $locale),
                    reason: $statusReason ?: $this->reason('data_insufficient.reason', [], $locale),
                );
            } else {
                $candidates[] = $this->candidate(
                    code: 'forecast.all_normal',
                    level: 'info',
                    priority: 90.0,
                    message: $this->reason('all_normal.message', [], $locale),
                    reason: $this->reason('all_normal.reason', ['hours' => SensorParameter::formatNumber($horizonHours, 1)], $locale),
                );
            }
        }

        usort($candidates, fn (array $a, array $b): int => [$a['priority'], $a['code']] <=> [$b['priority'], $b['code']]);

        return array_map(
            fn (array $candidate): array => [
                'code' => $candidate['code'],
                'level' => $candidate['level'],
                'message' => $candidate['message'],
                'reason' => $candidate['reason'],
                'disclaimer' => (string) __('forecast.disclaimer', [], $locale),
            ],
            array_slice($candidates, 0, 3)
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     */
    private function hasLevelFor(array $candidates, string $parameter, string $level): bool
    {
        foreach ($candidates as $candidate) {
            $code = (string) $candidate['code'];

            if ($candidate['level'] === $level
                && (str_contains($code, ".{$parameter}.") || str_ends_with($code, ".{$parameter}"))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array{value: float, in_hours: float, direction: string}|null>  $eta
     * @param  array<int, string>  $keys
     * @return array{value: float, in_hours: float, direction: string}|null
     */
    private function earliestEta(array $eta, array $keys): ?array
    {
        $found = [];

        foreach ($keys as $key) {
            if (isset($eta[$key]) && is_array($eta[$key]) && isset($eta[$key]['in_hours'])) {
                $found[] = $eta[$key];
            }
        }

        if ($found === []) {
            return null;
        }

        usort($found, fn (array $a, array $b): int => $a['in_hours'] <=> $b['in_hours']);

        return $found[0];
    }

    /**
     * @param  array<string, array{value: float, in_hours: float, direction: string}|null>  $eta
     */
    private function directionFromKey(array $eta, string $group): ?string
    {
        foreach ($eta as $key => $value) {
            if (is_array($value) && str_starts_with($key, $group.'_')) {
                return $value['direction'] ?? null;
            }
        }

        return null;
    }

    private function action(string $parameter, ?string $direction, string $locale, string $label): string
    {
        $suffix = $direction === 'low' ? 'low' : 'high';
        $key = "forecast.recommendations.actions.{$parameter}_{$suffix}";

        if (! Lang::has($key, $locale)) {
            $key = "forecast.recommendations.actions.default_{$suffix}";
        }

        return $this->reason(str_replace('forecast.recommendations.', '', $key), [
            'parameter' => $label,
        ], $locale);
    }

    private function levelLabel(string $level, string $locale): string
    {
        $key = "forecast.levels.{$level}";

        return Lang::has($key, $locale) ? (string) __($key, [], $locale) : $level;
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function reason(string $key, array $replace, string $locale): string
    {
        return (string) __("forecast.recommendations.{$key}", $replace, $locale);
    }

    /**
     * @return array{code: string, level: string, priority: float, message: string, reason: string}
     */
    private function candidate(
        string $code,
        string $level,
        float $priority,
        string $message,
        string $reason,
    ): array {
        return compact('code', 'level', 'priority', 'message', 'reason');
    }
}
