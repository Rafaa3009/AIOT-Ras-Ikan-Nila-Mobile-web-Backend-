<?php

namespace App\Console\Commands;

use App\Models\Pond;
use App\Services\Forecast\HoltLinearForecaster;
use App\Services\Forecast\SeriesPreprocessor;
use Illuminate\Console\Command;

/**
 * Backtest sederhana: data dipotong, model dilatih pada bagian awal, lalu
 * prediksi beberapa langkah ke depan dibandingkan dengan nilai sebenarnya.
 * Baseline naif memakai nilai terakhir data latih untuk semua langkah.
 *
 * Perintah ini hanya membaca database dan tidak menulis apa pun.
 */
class ForecastEvaluateCommand extends Command
{
    protected $signature = 'forecast:evaluate
                            {--pond= : ID kolam yang dievaluasi (kosong = semua kolam)}
                            {--days=7 : Jumlah hari terakhir yang dipakai}';

    protected $description = 'Backtest prediksi kolam dan bandingkan MAE/RMSE dengan baseline naif';

    public function handle(SeriesPreprocessor $preprocessor, HoltLinearForecaster $forecaster): int
    {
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

                $testCount = min($horizonSteps, max(1, $count - $minPoints));
                $cut = $count - $testCount;
                $train = array_slice($series, 0, $cut);
                $test = array_slice($series, $cut);
                $forecast = $forecaster->forecast(
                    array_map(fn (array $point): float => $point['value'], $train),
                    count($test)
                );

                $baseline = (float) $train[count($train) - 1]['value'];
                $modelAbs = 0.0;
                $baselineAbs = 0.0;
                $modelSquares = 0.0;
                $baselineSquares = 0.0;

                foreach ($test as $index => $point) {
                    $actual = (float) $point['value'];
                    $predicted = $this->clamp(
                        (float) $forecast['forecast'][$index + 1],
                        (float) $range['physical_min'],
                        (float) $range['physical_max']
                    );
                    $modelError = $predicted - $actual;
                    $baselineError = $baseline - $actual;
                    $modelAbs += abs($modelError);
                    $baselineAbs += abs($baselineError);
                    $modelSquares += $modelError * $modelError;
                    $baselineSquares += $baselineError * $baselineError;
                }

                $samplesCount = count($test);

                $rows[] = [
                    $pond->name,
                    $parameter,
                    round($modelAbs / $samplesCount, 4),
                    round($baselineAbs / $samplesCount, 4),
                    round(sqrt($modelSquares / $samplesCount), 4),
                    round(sqrt($baselineSquares / $samplesCount), 4),
                    $samplesCount,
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
            'MAE model',
            'MAE baseline',
            'RMSE model',
            'RMSE baseline',
            'Titik uji',
        ], $rows);

        if ($skipped > 0) {
            $this->line("{$skipped} deret parameter dilewati karena data kurang.");
        }

        $this->comment('Baseline naif = nilai terakhir data latih. Semakin kecil MAE/RMSE, semakin baik.');

        return Command::SUCCESS;
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}
