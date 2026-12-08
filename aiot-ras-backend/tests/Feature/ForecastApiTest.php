<?php

namespace Tests\Feature;

use App\Models\Pond;
use App\Models\SensorReading;
use App\Models\Threshold;
use App\Models\User;
use App\Support\SensorParameter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForecastApiTest extends TestCase
{
    use RefreshDatabase;

    private Pond $pond;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-08T12:00:00Z'));
        config(['forecast.cache_seconds' => 0]);
        $this->pond = Pond::create([
            'name' => 'Kolam API Prediksi',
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

    public function test_forecast_rejects_request_without_token(): void
    {
        $this->getJson("/api/v1/ponds/{$this->pond->id}/forecast")
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_admin_and_petugas_can_read_forecast(): void
    {
        $this->seedPhSeries();

        foreach ([User::ROLE_ADMIN, User::ROLE_PETUGAS] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->getJson("/api/v1/ponds/{$this->pond->id}/forecast?parameters[]=ph")
                ->assertOk()
                ->assertJsonStructure([
                    'pond_id',
                    'generated_at',
                    'status',
                    'status_reason',
                    'model' => ['name', 'version', 'method'],
                    'horizon_hours',
                    'step_minutes',
                    'parameters' => [
                        'ph' => [
                            'label',
                            'unit',
                            'current',
                            'status',
                            'model',
                            'predictions' => [['at', 'value', 'lower', 'upper']],
                            'uncertainty',
                            'threshold_eta',
                            'anomaly' => ['is_anomaly', 'score', 'kind'],
                        ],
                    ],
                    'recommendations',
                    'disclaimer',
                ])
                ->assertJsonPath('pond_id', $this->pond->id)
                ->assertJsonPath('status', 'ok')
                ->assertJsonPath('model.method', 'holt_damped_per_parameter');
        }
    }

    public function test_selected_parameters_limit_the_response(): void
    {
        $this->seedPhSeries();
        $user = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $response = $this->actingAs($user)
            ->getJson("/api/v1/ponds/{$this->pond->id}/forecast?parameters[]=ph");

        $response->assertOk();
        $this->assertSame(['ph'], array_keys($response->json('parameters')));
    }

    public function test_unknown_pond_returns_not_found(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $this->actingAs($user)
            ->getJson('/api/v1/ponds/999999/forecast')
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found');
    }

    public function test_invalid_parameters_and_horizon_are_rejected(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $this->actingAs($user)
            ->getJson("/api/v1/ponds/{$this->pond->id}/forecast?parameters[]=bogus")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error');

        $this->actingAs($user)
            ->getJson("/api/v1/ponds/{$this->pond->id}/forecast?horizon_hours=99")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error');
    }

    public function test_insufficient_data_is_reported_in_response(): void
    {
        foreach ([7.0, 7.1, 7.2] as $index => $value) {
            SensorReading::create([
                'pond_id' => $this->pond->id,
                'recorded_at' => now()->subMinutes((2 - $index) * 30),
                'ph' => $value,
            ]);
        }

        $user = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $this->actingAs($user)
            ->getJson("/api/v1/ponds/{$this->pond->id}/forecast?parameters[]=ph")
            ->assertOk()
            ->assertJsonPath('status', 'data_tidak_cukup')
            ->assertJsonPath('parameters.ph.status', 'data_tidak_cukup')
            ->assertJsonPath('parameters.ph.predictions', []);
    }

    public function test_missing_threshold_returns_configuration_status_and_recommendation(): void
    {
        Threshold::where('parameter', SensorParameter::PH)->delete();
        $this->seedPhSeries();
        $user = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($user)
            ->getJson("/api/v1/ponds/{$this->pond->id}/forecast?parameters[]=ph");

        $response->assertOk()
            ->assertJsonPath('status', 'ambang_belum_diatur')
            ->assertJsonPath('parameters.ph.status', 'ambang_belum_diatur')
            ->assertJsonPath('parameters.ph.model', 'baseline');

        $codes = array_column($response->json('recommendations'), 'code');
        $this->assertContains('forecast.threshold_missing', $codes);
        $this->assertNotContains('forecast.all_normal', $codes);
    }

    private function seedPhSeries(): void
    {
        for ($i = 0; $i < 24; $i++) {
            SensorReading::create([
                'pond_id' => $this->pond->id,
                'recorded_at' => now()->subMinutes((23 - $i) * 30),
                'ph' => 7.0 + $i * 0.03,
            ]);
        }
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
