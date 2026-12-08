<?php

namespace App\Console\Commands;

use App\Models\Alert;
use App\Models\Device;
use App\Models\Pond;
use App\Models\SensorReading;
use App\Models\Threshold;
use App\Services\ReadingProcessor;
use App\Support\SensorParameter;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SimulateSensorCommand extends Command
{
    /**
     * Skenario yang didukung. celah_data hanya berlaku pada mode --hours.
     */
    private const SCENARIOS = [
        'normal',
        'ph_rendah',
        'amonia_tinggi',
        'suhu_tinggi',
        'level_rendah',
        'pulih',
        'celah_data',
        'realistis',
    ];

    /**
     * Batas aman jumlah pembacaan agar simulasi tidak berjalan terlalu lama.
     */
    private const MAX_READINGS = 5000;

    /**
     * Lebar jeda celah_data dalam menit (titik di tepi jeda tetap ditulis).
     */
    private const GAP_MINUTES = 40;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sensor:simulate
                            {--pond= : ID kolam yang akan disimulasikan}
                            {--scenario=normal : Skenario: normal|ph_rendah|amonia_tinggi|suhu_tinggi|level_rendah|pulih|celah_data|realistis}
                            {--count=10 : Jumlah pembacaan (mode lama, dipakai bila --hours tidak diisi)}
                            {--interval= : Mode --hours: jarak antar pembacaan dalam menit (default 10). Mode lama: jeda detik (default 0)}
                            {--hours= : Rentang waktu ke belakang dalam jam; pembacaan disebar dari (sekarang - hours) sampai sekarang}
                            {--fresh : Hapus pembacaan lama dalam jendela --hours sebelum menulis (wajib --hours)}
                            {--force : Lewati konfirmasi untuk --fresh}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Simulasi pengiriman data pembacaan sensor IoT ke ReadingProcessor';

    public function handle(ReadingProcessor $processor): int
    {
        $scenario = (string) $this->option('scenario');

        if (! in_array($scenario, self::SCENARIOS, true)) {
            $this->error('Skenario tidak dikenal: '.$scenario.'. Pilihan: '.implode('|', self::SCENARIOS));

            return Command::FAILURE;
        }

        $hours = $this->option('hours');

        if ($hours !== null && $hours !== '') {
            if (! is_numeric($hours) || (float) $hours <= 0) {
                $this->error('Opsi --hours harus berupa angka lebih dari 0.');

                return Command::FAILURE;
            }
        }

        if ($this->option('fresh') && ($hours === null || $hours === '')) {
            $this->error('Opsi --fresh memerlukan --hours agar hanya pembacaan di dalam jendela simulasi yang dihapus.');

            return Command::FAILURE;
        }

        $pondId = $this->option('pond');
        $pond = $pondId ? Pond::find($pondId) : Pond::first();

        if (! $pond) {
            $pond = Pond::create([
                'name' => 'Kolam Simulasi',
                'location' => 'Laboratorium IoT',
                'control_mode' => Pond::MODE_AUTO,
                'is_active' => true,
            ]);
        }

        $device = Device::where('pond_id', $pond->id)->first();
        if (! $device) {
            $device = Device::create([
                'pond_id' => $pond->id,
                'name' => 'Simulated Device',
                'api_key_hash' => hash('sha256', Str::random(64)),
                'is_active' => true,
                'last_seen_at' => now(),
            ]);
        }

        if ($hours !== null && $hours !== '') {
            return $this->runWindowed($processor, $pond, $device, $scenario, (float) $hours);
        }

        if ($scenario === 'celah_data') {
            $this->warn('Skenario celah_data memerlukan --hours; mode lama tidak memiliki sebaran waktu. Dilanjutkan sebagai normal.');
            $scenario = 'normal';
        }

        return $this->runLegacy($processor, $pond, $device, $scenario);
    }

    /**
     * Mode lama: count pembacaan berurutan pada waktu sekarang, dengan jeda detik opsional.
     */
    protected function runLegacy(ReadingProcessor $processor, Pond $pond, Device $device, string $scenario): int
    {
        $count = (int) $this->option('count');
        $interval = (int) ($this->option('interval') ?? 0);

        $this->info("Memulai simulasi [Skenario: {$scenario}] pada {$pond->name} ({$count} pembacaan)...");

        for ($i = 1; $i <= $count; $i++) {
            $payload = $this->generateData($scenario);
            $result = $processor->process($device, $payload);

            $this->line("#{$i} ID: {$result['id']} | Recorded: {$result['recorded_at']} | ".$this->alertLabel($result));

            if ($interval > 0 && $i < $count) {
                sleep($interval);
            }
        }

        $this->info('Simulasi selesai dengan sukses.');

        return Command::SUCCESS;
    }

    /**
     * Mode berjendela: pembacaan disebar dari (sekarang - hours) sampai sekarang.
     */
    protected function runWindowed(
        ReadingProcessor $processor,
        Pond $pond,
        Device $device,
        string $scenario,
        float $hours
    ): int {
        $intervalOption = $this->option('interval');
        $intervalMinutes = ($intervalOption === null || $intervalOption === '')
            ? 10.0
            : (float) $intervalOption;

        if ($intervalMinutes <= 0) {
            $this->error('Opsi --interval harus lebih dari 0 menit.');

            return Command::FAILURE;
        }

        $totalMinutes = $hours * 60;
        $steps = (int) floor($totalMinutes / $intervalMinutes);
        $steps = max(1, $steps);
        $count = $steps + 1;

        if ($count > self::MAX_READINGS) {
            $this->error("Jumlah pembacaan terlalu banyak ({$count}). Perbesar --interval atau kecilkan --hours.");

            return Command::FAILURE;
        }

        $thresholds = Threshold::all()->keyBy('parameter');
        $missing = array_values(array_filter(
            SensorParameter::all(),
            fn (string $parameter): bool => ! $thresholds->has($parameter)
        ));

        if ($missing !== []) {
            $this->error('Ambang batas belum dikonfigurasi untuk: '.implode(', ', $missing).'. Jalankan php artisan db:seed.');

            return Command::FAILURE;
        }

        $now = now()->startOfSecond();
        $spanSeconds = (int) round($totalMinutes * 60);
        $start = $now->copy()->subSeconds($spanSeconds);

        if ($this->option('fresh')) {
            $deleted = $this->deleteSimulatedReadings($device, $start, $now);
            if ($deleted < 0) {
                return Command::FAILURE;
            }
        }

        $this->info("Memulai simulasi [Skenario: {$scenario}] pada {$pond->name}.");
        $this->line(sprintf(
            'Rentang: %s sampai %s (%d pembacaan, ~%s menit).',
            $start->format('Y-m-d H:i:s'),
            $now->format('Y-m-d H:i:s'),
            $count,
            rtrim(rtrim(number_format($totalMinutes / $steps, 2, ',', ''), '0'), ',')
        ));

        $state = $this->initialWalkState($thresholds);
        $written = 0;
        $skipped = 0;
        $lastAlertLabel = null;

        for ($i = 0; $i <= $steps; $i++) {
            $timestamp = $start->copy()->addSeconds((int) round($i * $spanSeconds / $steps));
            $offsetMinutes = $spanSeconds > 0 ? ($i * $spanSeconds / $steps) / 60 : 0;

            if ($scenario === 'celah_data'
                && $i > 0
                && $i < $steps
                && abs($offsetMinutes - ($totalMinutes / 2)) < (self::GAP_MINUTES / 2)) {
                $skipped++;

                continue;
            }

            $progress = $i / $steps;
            $payload = $this->generateWindowedData($scenario, $progress, $thresholds, $state, $i, $steps, $timestamp);
            $payload['recorded_at'] = $timestamp->toIso8601String();

            $result = $processor->process($device, $payload);
            $written++;
            $lastAlertLabel = $this->alertLabel($result);

            if ($this->output->isVerbose()) {
                $this->line("#{$i} ID: {$result['id']} | Recorded: {$result['recorded_at']} | {$lastAlertLabel}");
            }
        }

        $activeAlerts = $this->activeAlertSummary($pond);
        $this->info("Selesai: {$written} pembacaan ditulis".($skipped > 0 ? ", {$skipped} dilewati untuk celah data." : '.'));
        $this->line('Status pembacaan terakhir: '.$lastAlertLabel);
        $this->line('Peringatan aktif: '.$activeAlerts);

        return Command::SUCCESS;
    }

    /**
     * Menghapus pembacaan lama milik perangkat simulasi pada kolam ini
     * di dalam jendela waktu simulasi.
     *
     * @return int jumlah terhapus, atau -1 bila dibatalkan pengguna
     */
    protected function deleteSimulatedReadings(Device $device, Carbon $start, Carbon $end): int
    {
        $query = SensorReading::where('device_id', $device->id)
            ->whereBetween('recorded_at', [$start, $end]);

        $count = (clone $query)->count();

        if ($count === 0) {
            return 0;
        }

        if (! $this->option('force')
            && ! $this->confirm("Hapus {$count} pembacaan simulasi lama pada perangkat {$device->name}?", false)) {
            $this->warn('Dibatalkan. Tidak ada data yang dihapus.');

            return -1;
        }

        $query->delete();
        $this->line("Menghapus {$count} pembacaan lama pada perangkat {$device->name}.");

        return $count;
    }

    /**
     * Nilai awal random walk di sekitar tengah rentang normal tiap parameter.
     *
     * @param  Collection<string, Threshold>  $thresholds
     * @return array<string, float>
     */
    protected function initialWalkState($thresholds): array
    {
        $state = [];

        foreach (SensorParameter::all() as $parameter) {
            [$low, $high] = $this->normalBand($parameter, $thresholds->get($parameter));
            $span = $high - $low;
            $state[$parameter] = ($low + $high) / 2 + ($this->randomFloat() - 0.5) * 0.1 * $span;
        }

        return $state;
    }

    /**
     * Menghasilkan satu set nilai sensor dengan gerak acak halus menuju target skenario.
     *
     * @param  Collection<string, Threshold>  $thresholds
     * @param  array<string, float>  $state
     * @return array<string, float>
     */
    protected function generateWindowedData(
        string $scenario,
        float $progress,
        $thresholds,
        array &$state,
        int $index,
        int $steps,
        ?Carbon $timestamp = null
    ): array {
        if ($scenario === 'realistis') {
            return $this->generateRealisticData($thresholds, $state, $timestamp, $progress);
        }

        $data = [];

        foreach (SensorParameter::all() as $parameter) {
            $threshold = $thresholds->get($parameter);
            [$low, $high] = $this->normalBand($parameter, $threshold);
            $span = $high - $low;
            $center = ($low + $high) / 2;

            $level = $this->levelFor($parameter, $scenario, $progress);
            $remaining = $this->remainingInLevel($parameter, $scenario, $level, $index, $steps);
            $target = match ($level) {
                'warning' => $this->warningTarget($threshold, $low, $high),
                'danger' => $this->dangerTarget($threshold, $low, $high),
                default => $center,
            };

            $value = $state[$parameter] ?? $center;
            // Gerak halus: mengejar target secara bertahap + noise kecil.
            $pull = match (true) {
                $level === 'normal' => 0.3,
                $remaining <= 2 => 0.6,
                default => 0.35,
            };
            $value += ($target - $value) * $pull;
            $value += ($this->randomFloat() - 0.5) * 0.06 * $span;

            if ($level === 'normal') {
                $margin = 0.1 * $span;
                $value = $this->clamp($value, $low + $margin, $high - $margin);
            } else {
                // Titik terakhir suatu segmen dipastikan berada pada tingkat target
                // agar skenario tetap terbukti walau jendela waktunya pendek.
                if ($remaining === 1) {
                    [$bandLow, $bandHigh] = $this->levelBand($threshold, $level, $low, $high);
                    $value = $this->clamp($value, $bandLow, $bandHigh);
                }
            }

            $value = $this->clamp(
                $value,
                $this->physicalMin($parameter),
                $this->physicalMax($parameter)
            );

            $value = round($value, $this->precision($parameter));
            $state[$parameter] = $value;
            $data[$parameter] = $value;
        }

        return $data;
    }

    /**
     * Skenario realistis: pola harian (suhu, kekeruhan, DO), pergeseran pH
     * lambat, dan derau kecil. Semua nilai dijaga di dalam rentang normal.
     *
     * @param  Collection<string, Threshold>  $thresholds
     * @param  array<string, float>  $state
     * @return array<string, float>
     */
    protected function generateRealisticData($thresholds, array &$state, ?Carbon $timestamp, float $progress): array
    {
        $hour = $timestamp !== null
            ? ((int) $timestamp->format('G')) + ((int) $timestamp->format('i')) / 60
            : 0.0;

        $data = [
            SensorParameter::PH => 6.9 + 0.35 * $progress + $this->noise(0.03),
            SensorParameter::TEMPERATURE => 28.5 + 1.5 * sin(2 * M_PI * ($hour - 8) / 24) + $this->noise(0.2),
            SensorParameter::AMMONIA => 0.018 + 0.006 * $progress + $this->noise(0.0008),
            SensorParameter::TURBIDITY => 30.0 + 7.0 * sin(2 * M_PI * ($hour - 6) / 24) + $this->noise(1.5),
            SensorParameter::DISSOLVED_OXYGEN => 6.6 - 0.8 * sin(2 * M_PI * ($hour - 8) / 24) + $this->noise(0.1),
            SensorParameter::WATER_LEVEL => 88.0 - 4.0 * $progress + $this->noise(0.4),
        ];

        foreach (SensorParameter::all() as $parameter) {
            $threshold = $thresholds->get($parameter);
            [$low, $high] = $this->normalBand($parameter, $threshold);
            $margin = 0.05 * ($high - $low);

            $value = $this->clamp($data[$parameter], $low + $margin, $high - $margin);
            $value = $this->clamp($value, $this->physicalMin($parameter), $this->physicalMax($parameter));
            $value = round($value, $this->precision($parameter));

            $state[$parameter] = $value;
            $data[$parameter] = $value;
        }

        return $data;
    }

    /**
     * Derau seragam simetris dalam rentang +/- $amplitude.
     */
    protected function noise(float $amplitude): float
    {
        return ($this->randomFloat() - 0.5) * 2 * $amplitude;
    }

    /**
     * Jumlah titik berurutan (termasuk titik ini) yang masih berada pada tingkat yang sama.
     */
    protected function remainingInLevel(
        string $parameter,
        string $scenario,
        string $level,
        int $index,
        int $steps
    ): int {
        $remaining = 1;

        for ($next = $index + 1; $next <= $steps; $next++) {
            if ($this->levelFor($parameter, $scenario, $next / $steps) !== $level) {
                break;
            }
            $remaining++;
        }

        return $remaining;
    }

    /**
     * Pita nilai aman untuk tingkat warning/danger agar status evaluasi sesuai target.
     *
     * @return array{0: float, 1: float}
     */
    protected function levelBand(Threshold $threshold, string $level, float $low, float $high): array
    {
        $target = $level === 'warning'
            ? $this->warningTarget($threshold, $low, $high)
            : $this->dangerTarget($threshold, $low, $high);

        $segment = match (true) {
            $threshold->normal_min !== null && $threshold->danger_min !== null => abs((float) $threshold->normal_min - (float) $threshold->danger_min),
            $threshold->normal_max !== null && $threshold->danger_max !== null => abs((float) $threshold->danger_max - (float) $threshold->normal_max),
            default => ($high - $low) * 0.2,
        };

        $pad = max(0.01, 0.2 * $segment);

        return [$target - $pad, $target + $pad];
    }

    /**
     * Menentukan tingkat target satu parameter pada satu titik waktu (0..1).
     */
    protected function levelFor(string $parameter, string $scenario, float $progress): string
    {
        $scenarioParameter = match ($scenario) {
            'ph_rendah' => SensorParameter::PH,
            'amonia_tinggi' => SensorParameter::AMMONIA,
            'suhu_tinggi' => SensorParameter::TEMPERATURE,
            'level_rendah' => SensorParameter::WATER_LEVEL,
            'pulih' => SensorParameter::PH,
            default => null,
        };

        if ($scenarioParameter === null || $parameter !== $scenarioParameter) {
            return 'normal';
        }

        if ($scenario === 'pulih') {
            // Keluar rentang di tengah rentang waktu, lalu kembali normal.
            if ($progress >= 0.45 && $progress < 0.55) {
                return 'danger';
            }
            if ($progress >= 0.35 && $progress < 0.45) {
                return 'warning';
            }

            return 'normal';
        }

        // Skenario gangguan: beberapa jam terakhir keluar rentang.
        if ($progress >= 0.8) {
            return 'danger';
        }

        return $progress >= 0.65 ? 'warning' : 'normal';
    }

    /**
     * Rentang normal efektif [low, high] dari tabel thresholds.
     *
     * @return array{0: float, 1: float}
     */
    protected function normalBand(string $parameter, Threshold $threshold): array
    {
        $physicalMin = $this->physicalMin($parameter);
        $physicalMax = $this->physicalMax($parameter);

        $normalMin = $threshold->normal_min !== null ? (float) $threshold->normal_min : null;
        $normalMax = $threshold->normal_max !== null ? (float) $threshold->normal_max : null;

        if ($normalMin !== null && $normalMax !== null) {
            return [$normalMin, $normalMax];
        }

        if ($normalMin !== null) {
            $upper = min($physicalMax, $normalMin + max(5.0, abs($normalMin) * 0.35));

            return [$normalMin, $upper];
        }

        if ($normalMax !== null) {
            return [max($physicalMin, $normalMax * 0.1), $normalMax];
        }

        return [$physicalMin, $physicalMax];
    }

    protected function warningTarget(Threshold $threshold, float $low, float $high): float
    {
        if ($threshold->normal_min !== null && $threshold->danger_min !== null) {
            return ((float) $threshold->normal_min + (float) $threshold->danger_min) / 2;
        }

        if ($threshold->normal_max !== null && $threshold->danger_max !== null) {
            return ((float) $threshold->normal_max + (float) $threshold->danger_max) / 2;
        }

        return ($low + $high) / 2;
    }

    protected function dangerTarget(Threshold $threshold, float $low, float $high): float
    {
        if ($threshold->normal_min !== null && $threshold->danger_min !== null) {
            $span = (float) $threshold->normal_min - (float) $threshold->danger_min;

            return (float) $threshold->danger_min - 0.25 * $span;
        }

        if ($threshold->normal_max !== null && $threshold->danger_max !== null) {
            $span = (float) $threshold->danger_max - (float) $threshold->normal_max;

            return (float) $threshold->danger_max + 0.25 * $span;
        }

        return ($low + $high) / 2;
    }

    /**
     * Batas fisik masuk akal per parameter (bukan ambang batas).
     */
    protected function physicalMin(string $parameter): float
    {
        return match ($parameter) {
            SensorParameter::PH => 4.0,
            SensorParameter::TEMPERATURE => 10.0,
            SensorParameter::AMMONIA => 0.0,
            SensorParameter::TURBIDITY => 0.0,
            SensorParameter::WATER_LEVEL => 0.0,
            SensorParameter::DISSOLVED_OXYGEN => 0.0,
            default => 0.0,
        };
    }

    protected function physicalMax(string $parameter): float
    {
        return match ($parameter) {
            SensorParameter::PH => 10.0,
            SensorParameter::TEMPERATURE => 40.0,
            SensorParameter::AMMONIA => 2.0,
            SensorParameter::TURBIDITY => 500.0,
            SensorParameter::WATER_LEVEL => 150.0,
            SensorParameter::DISSOLVED_OXYGEN => 15.0,
            default => 100.0,
        };
    }

    protected function precision(string $parameter): int
    {
        return $parameter === SensorParameter::AMMONIA ? 3 : 2;
    }

    protected function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }

    protected function randomFloat(): float
    {
        return mt_rand() / mt_getrandmax();
    }

    /**
     * @param  array<string, mixed>  $result
     */
    protected function alertLabel(array $result): string
    {
        $alertsTriggered = [];
        foreach ($result['parameters'] as $param => $status) {
            if ($status['status'] !== 'normal') {
                $alertsTriggered[] = "{$param}: {$status['status']} ({$status['value']})";
            }
        }

        return count($alertsTriggered) > 0
            ? '<fg=red>[ALERT: '.implode(', ', $alertsTriggered).']</>'
            : '<fg=green>[SEMUA NORMAL]</>';
    }

    protected function activeAlertSummary(Pond $pond): string
    {
        $active = Alert::where('pond_id', $pond->id)
            ->whereNull('resolved_at')
            ->orderBy('parameter')
            ->get();

        if ($active->isEmpty()) {
            return 'tidak ada';
        }

        return $active
            ->map(fn ($alert): string => "{$alert->parameter}={$alert->level}")
            ->implode(', ');
    }

    /**
     * Menghasilkan data nilai sensor tiruan berdasarkan skenario yang dipilih (mode lama).
     *
     * @return array<string, float>
     */
    protected function generateData(string $scenario): array
    {
        // Nilai dasar normal
        $data = [
            'ph' => round(7.0 + (mt_rand(-50, 50) / 100), 2), // 6.50 - 7.50
            'temperature' => round(27.0 + (mt_rand(-100, 200) / 100), 2), // 26.00 - 29.00
            'ammonia' => round(0.01 + (mt_rand(0, 30) / 1000), 3), // 0.010 - 0.040
            'turbidity' => round(15.0 + (mt_rand(0, 250) / 10), 2), // 15.00 - 40.00
            'water_level' => round(80.0 + (mt_rand(-50, 100) / 10), 2), // 75.00 - 90.00
            'dissolved_oxygen' => round(6.0 + (mt_rand(-50, 150) / 100), 2), // 5.50 - 7.50
        ];

        return match ($scenario) {
            'ph_rendah' => array_merge($data, [
                'ph' => round(5.2 + (mt_rand(0, 50) / 100), 2), // Bahaya < 6.0
            ]),
            'amonia_tinggi' => array_merge($data, [
                'ammonia' => round(0.25 + (mt_rand(0, 200) / 1000), 3), // Bahaya > 0.20
            ]),
            'suhu_tinggi' => array_merge($data, [
                'temperature' => round(36.0 + (mt_rand(0, 200) / 100), 2), // Bahaya > 35.0
            ]),
            'level_rendah' => array_merge($data, [
                'water_level' => round(35.0 + (mt_rand(0, 100) / 10), 2), // Bahaya < 50.0
            ]),
            'pulih', 'normal' => $data,
            default => $data,
        };
    }
}
