<?php

namespace Tests\Feature;

use App\Models\Pond;
use App\Models\SensorReading;
use App\Models\Threshold;
use App\Services\Forecast\ForecastService;
use App\Support\SensorParameter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForecastServiceTest extends TestCase
{
    use RefreshDatabase;

    private Pond $pond;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-08T12:00:00Z'));
        config(['forecast.cache_seconds' => 0]);
        $this->pond = Pond::create([
            'name' => 'Kolam Prediksi',
            'location' => 'Uji',
            'is_active' => true,
        ]);
        $this->seedThresholds();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_rising_trend_produces_higher_forecast(): void
    {
        // Default pH memakai baseline (hasil evaluasi); tes ini menguji model tren.
        config(['forecast.parameters.ph.model' => 'damped']);

        $values = [];

        for ($i = 0; $i < 24; $i++) {
            $values[] = 7.0 + $i * 0.03;
        }

        $this->seedSeries(SensorParameter::PH, $values);
        $result = $this->forecast(['ph']);
        $predictions = $result['parameters']['ph']['predictions'];
        $last = end($predictions);

        $this->assertSame('ok', $result['status']);
        $this->assertSame('up', $result['parameters']['ph']['trend']);
        $this->assertGreaterThan($result['parameters']['ph']['current'], $last['value']);
    }

    public function test_falling_trend_produces_lower_forecast(): void
    {
        // Default pH memakai baseline (hasil evaluasi); tes ini menguji model tren.
        config(['forecast.parameters.ph.model' => 'damped']);

        $values = [];

        for ($i = 0; $i < 24; $i++) {
            $values[] = 8.2 - $i * 0.03;
        }

        $this->seedSeries(SensorParameter::PH, $values);
        $result = $this->forecast(['ph']);
        $predictions = $result['parameters']['ph']['predictions'];
        $last = end($predictions);

        $this->assertSame('down', $result['parameters']['ph']['trend']);
        $this->assertLessThan($result['parameters']['ph']['current'], $last['value']);
    }

    public function test_flat_series_stays_flat(): void
    {
        $this->seedSeries(SensorParameter::PH, array_fill(0, 24, 7.2));
        $result = $this->forecast(['ph']);
        $predictions = $result['parameters']['ph']['predictions'];

        $this->assertSame('stable', $result['parameters']['ph']['trend']);

        foreach ($predictions as $prediction) {
            $this->assertEqualsWithDelta(7.2, $prediction['value'], 0.001);
        }
    }

    public function test_threshold_crossing_eta_is_detected_on_deterministic_trend(): void
    {
        // Default pH memakai baseline (hasil evaluasi); ETA diuji dengan model tren.
        config(['forecast.parameters.ph.model' => 'damped']);

        $values = [];

        for ($i = 0; $i < 12; $i++) {
            $values[] = 7.0 + $i * 0.1;
        }

        $this->seedSeries(SensorParameter::PH, $values);
        $result = $this->forecast(['ph']);
        $eta = $result['parameters']['ph']['threshold_eta']['normal_max'];

        $this->assertNotNull($eta);
        $this->assertSame('high', $eta['direction']);
        $this->assertGreaterThan(0, $eta['in_hours']);
        $this->assertLessThanOrEqual(6, $eta['in_hours']);
        $this->assertNotNull($result['parameters']['ph']['predictions']);
    }

    public function test_spike_is_detected_but_normal_series_is_not(): void
    {
        $this->seedSeries(SensorParameter::PH, array_fill(0, 23, 7.0));
        $this->seedPoint(SensorParameter::PH, 8.8, 23);

        $spike = $this->forecast(['ph'])['parameters']['ph']['anomaly'];

        $this->assertTrue($spike['is_anomaly']);
        $this->assertSame('spike', $spike['kind']);
        $this->assertGreaterThan(3.0, $spike['score']);

        SensorReading::query()->delete();
        $this->seedSeries(SensorParameter::PH, array_fill(0, 24, 7.0));
        $normal = $this->forecast(['ph'])['parameters']['ph']['anomaly'];

        $this->assertFalse($normal['is_anomaly']);
        $this->assertSame(0.0, (float) $normal['score']);
    }

    public function test_insufficient_data_returns_status_without_fake_predictions(): void
    {
        $this->seedSeries(SensorParameter::PH, [7.0, 7.1, 7.2, 7.1, 7.0]);
        $result = $this->forecast(['ph']);
        $parameter = $result['parameters']['ph'];

        $this->assertSame('data_tidak_cukup', $result['status']);
        $this->assertNotNull($result['status_reason']);
        $this->assertStringContainsString('minimal 12', (string) $result['status_reason']);
        $this->assertSame('data_tidak_cukup', $parameter['status']);
        $this->assertSame([], $parameter['predictions']);
        $this->assertNull($parameter['uncertainty']);
    }

    public function test_invalid_values_outside_physical_range_are_discarded(): void
    {
        $values = array_fill(0, 20, 7.0);
        $values[5] = -5.0;
        $values[19] = 99.0;

        $this->seedSeries(SensorParameter::PH, $values);
        $result = $this->forecast(['ph']);

        $this->assertSame('ok', $result['status']);
        // Bucket terakhir yang tidak valid dibuang; celah internal diinterpolasi.
        $this->assertSame(19, $result['parameters']['ph']['points']);
        $this->assertSame(7.0, $result['parameters']['ph']['current']);
    }

    public function test_missing_threshold_returns_ambang_belum_diatur_instead_of_normal(): void
    {
        Threshold::where('parameter', SensorParameter::PH)->delete();

        $values = [];

        for ($i = 0; $i < 24; $i++) {
            $values[] = 7.0 + $i * 0.03;
        }

        $this->seedSeries(SensorParameter::PH, $values);
        $result = $this->forecast(['ph']);
        $parameter = $result['parameters']['ph'];

        $this->assertSame('ambang_belum_diatur', $result['status']);
        $this->assertNotNull($result['status_reason']);
        $this->assertStringContainsString('pH', (string) $result['status_reason']);
        $this->assertSame('ambang_belum_diatur', $parameter['status']);
        $this->assertNotEmpty($parameter['predictions'], 'Prediksi angka tetap ditampilkan.');

        foreach ($parameter['threshold_eta'] as $eta) {
            $this->assertNull($eta);
        }

        $codes = array_column($result['recommendations'], 'code');
        $this->assertContains('forecast.threshold_missing', $codes);
        $this->assertNotContains('forecast.all_normal', $codes);
    }

    public function test_parameter_can_use_baseline_model_from_config(): void
    {
        config(['forecast.parameters.ph.model' => 'baseline']);

        $values = [];

        for ($i = 0; $i < 24; $i++) {
            $values[] = 7.0 + $i * 0.03;
        }

        $this->seedSeries(SensorParameter::PH, $values);
        $result = $this->forecast(['ph']);
        $parameter = $result['parameters']['ph'];

        $this->assertSame('baseline', $parameter['model']);
        $this->assertSame('stable', $parameter['trend']);

        foreach ($parameter['predictions'] as $prediction) {
            $this->assertEqualsWithDelta($parameter['current'], $prediction['value'], 0.001);
        }
    }

    public function test_per_parameter_phi_override_changes_forecast(): void
    {
        $values = [];

        for ($i = 0; $i < 24; $i++) {
            $values[] = 7.0 + $i * 0.05;
        }

        $this->seedSeries(SensorParameter::PH, $values);

        config(['forecast.parameters.ph.model' => 'damped', 'forecast.parameters.ph.phi' => 0.5]);
        $stronglyDamped = $this->forecast(['ph'])['parameters']['ph']['predictions'];

        config(['forecast.parameters.ph.phi' => 1.0]);
        $undamped = $this->forecast(['ph'])['parameters']['ph']['predictions'];

        $this->assertLessThan(end($undamped)['value'], end($stronglyDamped)['value']);
    }

    /**
     * @param  array<int, string>  $parameters
     * @return array<string, mixed>
     */
    private function forecast(array $parameters): array
    {
        return app(ForecastService::class)->forecast($this->pond, 6, $parameters);
    }

    /**
     * @param  array<int, float>  $values
     */
    private function seedSeries(string $parameter, array $values): void
    {
        foreach ($values as $index => $value) {
            $this->seedPoint($parameter, (float) $value, $index);
        }
    }

    private function seedPoint(string $parameter, float $value, int $index): void
    {
        SensorReading::create([
            'pond_id' => $this->pond->id,
            'recorded_at' => now()->subMinutes((23 - $index) * 30),
            $parameter => $value,
        ]);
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
