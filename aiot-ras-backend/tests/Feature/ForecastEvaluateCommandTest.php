<?php

namespace Tests\Feature;

use App\Models\Pond;
use App\Models\SensorReading;
use App\Models\Threshold;
use App\Support\SensorParameter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ForecastEvaluateCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-08T12:00:00Z'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_command_prints_mae_and_rmse_against_naive_baseline(): void
    {
        $pond = Pond::create([
            'name' => 'Kolam Backtest',
            'location' => 'Uji',
            'is_active' => true,
        ]);
        $this->seedThresholds();

        for ($i = 0; $i < 40; $i++) {
            SensorReading::create([
                'pond_id' => $pond->id,
                'recorded_at' => now()->subMinutes((39 - $i) * 30),
                'ph' => 7.0 + $i * 0.02,
            ]);
        }

        $exitCode = Artisan::call('forecast:evaluate', [
            '--pond' => $pond->id,
            '--days' => 7,
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('MAE model', $output);
        $this->assertStringContainsString('MAE baseline', $output);
        $this->assertStringContainsString('RMSE model', $output);
        $this->assertStringContainsString('RMSE baseline', $output);
        $this->assertStringContainsString('Kolam Backtest', $output);
        $this->assertStringContainsString('ph', $output);
    }

    public function test_command_compares_three_models_and_marks_the_best(): void
    {
        $pond = Pond::create([
            'name' => 'Kolam Tiga Model',
            'location' => 'Uji',
            'is_active' => true,
        ]);
        $this->seedThresholds();

        for ($i = 0; $i < 60; $i++) {
            SensorReading::create([
                'pond_id' => $pond->id,
                'recorded_at' => now()->subMinutes((59 - $i) * 30),
                'ph' => 7.0,
            ]);
        }

        $exitCode = Artisan::call('forecast:evaluate', [
            '--pond' => $pond->id,
            '--days' => 7,
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('MAE model (Holt)', $output);
        $this->assertStringContainsString('MAE model (teredam)', $output);
        $this->assertStringContainsString('RMSE model (teredam)', $output);
        $this->assertStringContainsString('Terbaik', $output);
        $this->assertStringContainsString('Ringkasan agregat per parameter', $output);
        $this->assertMatchesRegularExpression('/\|\s+baseline\s+\|\s+\d+\s+\|/', $output);
    }

    public function test_command_is_safe_when_data_is_insufficient(): void
    {
        $pond = Pond::create([
            'name' => 'Kolam Kosong',
            'location' => 'Uji',
            'is_active' => true,
        ]);
        $this->seedThresholds();

        $exitCode = Artisan::call('forecast:evaluate', [
            '--pond' => $pond->id,
            '--days' => 7,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Tidak ada deret data yang cukup', Artisan::output());
    }

    public function test_command_rejects_unknown_pond(): void
    {
        $exitCode = Artisan::call('forecast:evaluate', [
            '--pond' => 999999,
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('tidak ditemukan', Artisan::output());
    }

    private function seedThresholds(): void
    {
        $thresholds = [
            [SensorParameter::PH, 6.5, 8.5, 6.0, 9.0],
            [SensorParameter::TEMPERATURE, 25.0, 32.0, 22.0, 35.0],
            [SensorParameter::AMMONIA, null, 0.05, null, 0.20],
            [SensorParameter::TURBIDITY, null, 50.0, null, 100.0],
            [SensorParameter::WATER_LEVEL, 70.0, null, 50.0, null],
            [SensorParameter::DISSOLVED_OXYGEN, 5.0, null, 3.0, null],
        ];

        foreach ($thresholds as [$parameter, $normalMin, $normalMax, $dangerMin, $dangerMax]) {
            Threshold::create([
                'parameter' => $parameter,
                'normal_min' => $normalMin,
                'normal_max' => $normalMax,
                'danger_min' => $dangerMin,
                'danger_max' => $dangerMax,
            ]);
        }
    }
}
