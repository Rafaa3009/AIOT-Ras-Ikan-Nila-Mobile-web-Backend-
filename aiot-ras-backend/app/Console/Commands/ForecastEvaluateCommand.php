<?php

namespace App\Console\Commands;

use App\Models\Pond;
use App\Services\Forecast\HoltLinearForecaster;
use App\Services\Forecast\NaiveForecaster;
use App\Services\Forecast\SeriesPreprocessor;
use Illuminate\Console\Command;

/**
 * Backtest walk-forward: data diurutkan menurut waktu, model dilatih hanya pada
 * data sebelum jendela uji, lalu dibandingkan dengan nilai sebenarnya.
 *
 * Tiga model dibandingkan:
 * - baseline: nilai terakhir data latih (tren datar)
 * - holt: Holt linear tanpa peredam (phi = 1)
 * - teredam: Holt linear dengan peredam (phi dari config)
 *
 * Perintah ini hanya membaca database dan tidak menulis apa pun.
 */
class ForecastEvaluateCommand extends Command
{
    private const MODEL_LABELS = [
        'baseline' => 'baseline',
        'holt' => 'holt',
        'holt_damped' => 'teredam',
    ];

    private const MODEL_ORDER = [
        'baseline' => 0,
        'holt' => 1,
        'holt_damped' => 2,
    ];

    protected $signature = 'forecast:evaluate
                            {--pond= : ID kolam yang dievaluasi (kosong = semua kolam)}
                            {--days=7 : Jumlah hari terakhir yang dipakai}';

    protected $description = 'Backtest tiga model prediksi kolam dan bandingkan MAE/RMSE dengan baseline naif';

    public function handle(
        SeriesPreprocessor $preprocessor,
        HoltLinearForecaster $forecaster,
        NaiveForecaster $naiveForecaster
    ): int {
        $days = (int) $this->option('days');

        if ($days < 1) {
            $this->error('Opsi --days harus minimal 1.');

            return Command::FAILURE;
        }

        $pondOption = $this->option('pond');

        if ($pondOption !== null && $pondOption !== '') {
            $pond = Pond::find($pondOption);

            if ($pond === null) {
                $this->error("Kolam dengan ID {$pondOption} tidak ditemukan.");

                return Command::FAILURE;
            }

            $ponds = collect([$pond]);
        } else {
            $ponds = Pond::query()->orderBy('id')->get();
        }

        if ($ponds->isEmpty()) {
            $this->warn('Tidak ada kolam untuk dievaluasi.');

            return Command::SUCCESS;
        }

        $stepMinutes = max(1, (int) config('forecast.step_minutes', 30));
        $minPoints = max(2, (int) config('forecast.min_points', 12));
        $horizonSteps = max(1, (int) ceil((int) config('forecast.horizon_hours', 6) * 60 / $stepMinutes));
        $from = now()->subDays($days);
        $rows = [];
        $aggregate = [];
        $skipped = 0;

        foreach ($ponds as $pond) {
            foreach (array_keys((array) config('forecast.parameters', [])) as $parameter) {
                $range = config("forecast.parameters.{$parameter}");

                if (! is_array($range)) {
                    continue;
                }

                $samples = $pond->readings()
                    ->where('recorded_at', '>=', $from)
                    ->orderBy('recorded_at')
                    ->get(['recorded_at', $parameter])
                    ->map(fn ($reading): array => [
                        'at' => $reading->recorded_at,
                        'value' => $reading->{$parameter},
                    ])->all();

                $prepared = $preprocessor->prepare($samples, $range, $stepMinutes);
                $series = $prepared['points'];
                $count = count($series);

                if ($count < $minPoints + 1) {
                    $skipped++;

                    continue;
                }

                $tuning = $this->tuning($parameter);
                $stats = $this->emptyStats();

                // Walk-forward: setiap jendela uji hanya memakai data sebelumnya.
                for ($origin = $minPoints - 1; $origin < $count - 1; $origin += $horizonSteps) {
                    $trainValues = array_map(
                        fn (array $point): float => $point['value'],
                        array_slice($series, 0, $origin + 1)
                    );
                    $testPoints = array_slice($series, $origin + 1, min($horizonSteps, $count - 1 - $origin));
                    $steps = count($testPoints);

                    if ($steps === 0) {
                        continue;
                    }

                    $models = [
                        'baseline' => $naiveForecaster->forecast($trainValues, $steps),
                        'holt' => $forecaster->forecast($trainValues, $steps, $tuning['alpha'], $tuning['beta'], 1.0),
                        'holt_damped' => $forecaster->forecast($trainValues, $steps, $tuning['alpha'], $tuning['beta'], $tuning['phi']),
                    ];

                    foreach ($testPoints as $index => $point) {
                        $actual = (float) $point['value'];

                        foreach ($models as $code => $model) {
                            $predicted = $this->clamp(
                                (float) $model['forecast'][$index + 1],
                                (float) $range['physical_min'],
                                (float) $range['physical_max']
                            );
                            $error = $predicted - $actual;
                            $stats[$code]['abs'] += abs($error);
                            $stats[$code]['squares'] += $error * $error;
                            $stats[$code]['count']++;
                        }
                    }
                }

                if ($stats['baseline']['count'] === 0) {
                    $skipped++;

                    continue;
                }

                $row = $this->summarize($stats);
                $aggregate[$parameter] ??= $this->emptyStats();

                foreach ($row as $code => $metrics) {
                    $aggregate[$parameter][$code]['abs'] += $metrics['abs'];
                    $aggregate[$parameter][$code]['squares'] += $metrics['squares'];
                    $aggregate[$parameter][$code]['count'] += $metrics['count'];
                }

                $rows[] = [
                    $pond->name,
                    $parameter,
                    $row['holt']['mae'],
                    $row['holt_damped']['mae'],
                    $row['baseline']['mae'],
                    $row['holt']['rmse'],
                    $row['holt_damped']['rmse'],
                    $row['baseline']['rmse'],
                    self::MODEL_LABELS[$this->best($row)],
                    $row['baseline']['count'],
                ];
            }
        }

        $this->info(sprintf(
            'Backtest %d hari terakhir, langkah %d menit, horizon %d langkah, minimal %d titik.',
            $days,
            $stepMinutes,
            $horizonSteps,
            $minPoints
        ));

        if ($rows === []) {
            $this->warn('Tidak ada deret data yang cukup untuk dievaluasi.');
            if ($skipped > 0) {
                $this->line("{$skipped} deret parameter dilewati karena data kurang.");
            }

            return Command::SUCCESS;
        }

        $this->table([
            'Kolam',
            'Parameter',
            'MAE model (Holt)',
            'MAE model (teredam)',
            'MAE baseline',
            'RMSE model (Holt)',
            'RMSE model (teredam)',
            'RMSE baseline',
            'Terbaik',
            'Titik uji',
        ], $rows);

        $summaryRows = [];

        foreach ($aggregate as $parameter => $stats) {
            $summary = $this->summarize($stats);
            $summaryRows[] = [
                $parameter,
                $summary['baseline']['mae'],
                $summary['holt']['mae'],
                $summary['holt_damped']['mae'],
                $summary['baseline']['rmse'],
                $summary['holt']['rmse'],
                $summary['holt_damped']['rmse'],
                self::MODEL_LABELS[$this->best($summary)],
                $summary['baseline']['count'],
            ];
        }

        $this->newLine();
        $this->info('Ringkasan agregat per parameter (semua kolam):');
        $this->table([
            'Parameter',
            'MAE baseline',
            'MAE Holt',
            'MAE teredam',
            'RMSE baseline',
            'RMSE Holt',
            'RMSE teredam',
            'Terbaik',
            'Titik uji',
        ], $summaryRows);

        if ($skipped > 0) {
            $this->line("{$skipped} deret parameter dilewati karena data kurang.");
        }

        $this->comment('Baseline = nilai terakhir, Holt = tren tanpa peredam, teredam = Holt dengan phi config.');
        $this->comment('Pemisahan latih/uji menurut waktu (walk-forward); tidak ada data masa depan di data latih.');
        $this->comment('Semakin kecil MAE/RMSE, semakin baik. Jika baseline terbaik, gunakan model baseline untuk parameter itu.');

        return Command::SUCCESS;
    }

    /**
     * @return array{alpha: float, beta: float, phi: float}
     */
    private function tuning(string $parameter): array
    {
        $range = (array) config("forecast.parameters.{$parameter}", []);

        return [
            'alpha' => (float) ($range['alpha'] ?? config('forecast.alpha', 0.5)),
            'beta' => (float) ($range['beta'] ?? config('forecast.beta', 0.3)),
            'phi' => (float) ($range['phi'] ?? config('forecast.phi', 0.9)),
        ];
    }

    /**
     * @return array<string, array{abs: float, squares: float, count: int}>
     */
    private function emptyStats(): array
    {
        return [
            'baseline' => ['abs' => 0.0, 'squares' => 0.0, 'count' => 0],
            'holt' => ['abs' => 0.0, 'squares' => 0.0, 'count' => 0],
            'holt_damped' => ['abs' => 0.0, 'squares' => 0.0, 'count' => 0],
        ];
    }

    /**
     * @param  array<string, array{abs: float, squares: float, count: int}>  $stats
     * @return array<string, array{mae: float, rmse: float, abs: float, squares: float, count: int}>
     */
    private function summarize(array $stats): array
    {
        $summary = [];

        foreach ($stats as $code => $values) {
            $count = max(1, $values['count']);
            $summary[$code] = [
                'mae' => round($values['abs'] / $count, 4),
                'rmse' => round(sqrt($values['squares'] / $count), 4),
                'abs' => $values['abs'],
                'squares' => $values['squares'],
                'count' => $values['count'],
            ];
        }

        return $summary;
    }

    /**
     * @param  array<string, array{mae: float, rmse: float}>  $summary
     */
    private function best(array $summary): string
    {
        $codes = array_keys($summary);

        usort($codes, function (string $a, string $b) use ($summary): int {
            return [$summary[$a]['mae'], $summary[$a]['rmse'], self::MODEL_ORDER[$a]]
                <=> [$summary[$b]['mae'], $summary[$b]['rmse'], self::MODEL_ORDER[$b]];
        });

        return $codes[0];
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}
