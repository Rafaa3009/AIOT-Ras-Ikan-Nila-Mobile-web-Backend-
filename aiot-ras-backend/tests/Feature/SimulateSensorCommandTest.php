<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Device;
use App\Models\Pond;
use App\Models\SensorReading;
use App\Models\Threshold;
use App\Support\SensorParameter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimulateSensorCommandTest extends TestCase
{
    use RefreshDatabase;

    protected Pond $pond;

    protected Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pond = Pond::create([
            'name' => 'Kolam Simulasi Test',
            'location' => 'Sektor Uji',
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);

        $this->device = Device::create([
            'pond_id' => $this->pond->id,
            'name' => 'Node Uji',
            'api_key_hash' => hash('sha256', 'kunci-uji-perangkat'),
            'is_active' => true,
            'last_seen_at' => now(),
        ]);

        $this->seedThresholds();

        $this->travelTo(Carbon::parse('2026-11-21 10:00:00'));
    }

    /**
     * Nilai ambang mengikuti database/seeders/MonitoringSeeder.php (placeholder demo).
     */
    private function seedThresholds(): void
    {
        $rows = [
            [SensorParameter::PH, 6.5, 8.5, 6.0, 9.0],
            [SensorParameter::TEMPERATURE, 25.0, 32.0, 22.0, 35.0],
            [SensorParameter::AMMONIA, null, 0.05, null, 0.20],
            [SensorParameter::TURBIDITY, null, 50.0, null, 100.0],
            [SensorParameter::WATER_LEVEL, 70.0, null, 50.0, null],
            [SensorParameter::DISSOLVED_OXYGEN, 5.0, null, 3.0, null],
        ];

        foreach ($rows as [$parameter, $normalMin, $normalMax, $dangerMin, $dangerMax]) {
            Threshold::create([
                'parameter' => $parameter,
                'normal_min' => $normalMin,
                'normal_max' => $normalMax,
                'danger_min' => $dangerMin,
                'danger_max' => $dangerMax,
            ]);
        }
    }

    /**
     * @return Collection<int, SensorReading>
     */
    private function readings(): Collection
    {
        return SensorReading::where('pond_id', $this->pond->id)
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get();
    }

    public function test_windowed_simulation_spreads_readings_from_hours_ago_until_now(): void
    {
        $this->artisan('sensor:simulate', [
            '--pond' => $this->pond->id,
            '--scenario' => 'normal',
            '--hours' => 24,
            '--interval' => 10,
        ])->assertSuccessful();

        $readings = $this->readings();

        // 24 jam / 10 menit = 144 langkah + pembacaan terakhir = 145.
        $this->assertCount(145, $readings);

        $timestamps = $readings->pluck('recorded_at')
            ->map(fn (Carbon $time): string => $time->format('Y-m-d H:i:s'))
            ->values();
        $sorted = $timestamps->sort()->values();
        $this->assertSame($sorted->all(), $timestamps->all(), 'Waktu pembacaan harus naik.');

        $first = $readings->first()->recorded_at;
        $last = $readings->last()->recorded_at;

        $this->assertSame(
            '2026-11-20 10:00:00',
            $first->format('Y-m-d H:i:s'),
            'Pembacaan pertama harus tepat hours ke belakang.'
        );
        $this->assertSame(
            '2026-11-21 10:00:00',
            $last->format('Y-m-d H:i:s'),
            'Pembacaan terakhir harus berwaktu sekarang.'
        );

        // Selisih ke sekarang masih di bawah batas offline (5 menit).
        $offlineMinutes = (int) config('aiot.device_offline_minutes', 5);
        $this->assertLessThan($offlineMinutes, abs($last->diffInMinutes(now())));

        // Semua parameter terisi dan berada di rentang normal.
        $thresholds = Threshold::all()->keyBy('parameter');
        foreach (SensorParameter::all() as $parameter) {
            $threshold = $thresholds->get($parameter);
            foreach ($readings as $reading) {
                $value = $reading->{$parameter};
                $this->assertNotNull($value, "Parameter {$parameter} harus terisi.");
                if ($threshold->normal_min !== null) {
                    $this->assertGreaterThanOrEqual((float) $threshold->normal_min, $value, "{$parameter} di bawah normal.");
                }
                if ($threshold->normal_max !== null) {
                    $this->assertLessThanOrEqual((float) $threshold->normal_max, $value, "{$parameter} di atas normal.");
                }
            }
        }
    }

    public function test_ph_rendah_scenario_creates_active_alert_in_last_hours(): void
    {
        $this->artisan('sensor:simulate', [
            '--pond' => $this->pond->id,
            '--scenario' => 'ph_rendah',
            '--hours' => 24,
            '--interval' => 10,
        ])->assertSuccessful();

        $readings = $this->readings();
        $this->assertLessThan(6.5, (float) $readings->last()->ph, 'Pembacaan terakhir harus di luar rentang normal.');

        $alert = Alert::where('pond_id', $this->pond->id)
            ->where('parameter', SensorParameter::PH)
            ->whereNull('resolved_at')
            ->first();

        $this->assertNotNull($alert, 'Skenario ph_rendah harus meninggalkan peringatan aktif.');
        $this->assertContains($alert->level, [Alert::LEVEL_WARNING, Alert::LEVEL_DANGER]);
        $this->assertSame(Alert::DIRECTION_LOW, $alert->direction);
    }

    public function test_pulih_scenario_opens_then_resolves_alert(): void
    {
        $this->artisan('sensor:simulate', [
            '--pond' => $this->pond->id,
            '--scenario' => 'pulih',
            '--hours' => 24,
            '--interval' => 10,
        ])->assertSuccessful();

        $resolved = Alert::where('pond_id', $this->pond->id)
            ->where('parameter', SensorParameter::PH)
            ->whereNotNull('resolved_at')
            ->get();

        $this->assertGreaterThanOrEqual(1, $resolved->count(), 'Peringatan pH harus terbuka lalu ditutup.');
        $this->assertNotNull($resolved->first()->triggered_at);
        $this->assertTrue(
            $resolved->first()->resolved_at->greaterThan($resolved->first()->triggered_at),
            'resolved_at harus setelah triggered_at.'
        );

        $active = Alert::where('pond_id', $this->pond->id)
            ->where('parameter', SensorParameter::PH)
            ->whereNull('resolved_at')
            ->count();
        $this->assertSame(0, $active, 'Skenario pulih harus berakhir tanpa peringatan pH aktif.');

        $last = $this->readings()->last();
        $this->assertGreaterThanOrEqual(6.5, (float) $last->ph);
        $this->assertLessThanOrEqual(8.5, (float) $last->ph);
    }

    public function test_celah_data_scenario_leaves_gap_in_middle_of_range(): void
    {
        $this->artisan('sensor:simulate', [
            '--pond' => $this->pond->id,
            '--scenario' => 'celah_data',
            '--hours' => 6,
            '--interval' => 10,
        ])->assertSuccessful();

        $readings = $this->readings();
        $timestamps = $readings->pluck('recorded_at')->values();

        $maxGapMinutes = 0;
        for ($i = 1; $i < $timestamps->count(); $i++) {
            $gap = abs($timestamps[$i - 1]->diffInMinutes($timestamps[$i]));
            $maxGapMinutes = max($maxGapMinutes, $gap);
        }

        $this->assertGreaterThanOrEqual(40, $maxGapMinutes, 'Harus ada jeda sekitar 40 menit.');
        $this->assertLessThanOrEqual(70, $maxGapMinutes, 'Jeda tidak boleh melebihi sekitar 40 menit + satu interval.');

        // Pembacaan terakhir tetap ada agar kolam tidak Offline.
        $last = $readings->last()->recorded_at;
        $this->assertLessThan((int) config('aiot.device_offline_minutes', 5), abs($last->diffInMinutes(now())));
    }

    public function test_realistis_scenario_has_daily_cycle_and_slow_drift(): void
    {
        $this->artisan('sensor:simulate', [
            '--pond' => $this->pond->id,
            '--scenario' => 'realistis',
            '--hours' => 48,
            '--interval' => 30,
        ])->assertSuccessful();

        $readings = $this->readings();

        $this->assertCount(97, $readings, '48 jam / 30 menit = 96 langkah + pembacaan terakhir.');

        $temperatures = $readings->pluck('temperature')->map(fn ($value): float => (float) $value);
        $this->assertGreaterThan(2.0, $temperatures->max() - $temperatures->min(), 'Suhu harus punya pola harian.');

        $first = $readings->first();
        $last = $readings->last();
        $this->assertGreaterThan(0.15, (float) $last->ph - (float) $first->ph, 'pH harus bergeser pelan.');
        $this->assertGreaterThan(2.0, (float) $first->water_level - (float) $last->water_level, 'Level air harus turun pelan.');

        $thresholds = Threshold::all()->keyBy('parameter');
        foreach (SensorParameter::all() as $parameter) {
            $threshold = $thresholds->get($parameter);
            foreach ($readings as $reading) {
                $value = (float) $reading->{$parameter};
                if ($threshold->normal_min !== null) {
                    $this->assertGreaterThanOrEqual((float) $threshold->normal_min, $value, "{$parameter} di bawah normal.");
                }
                if ($threshold->normal_max !== null) {
                    $this->assertLessThanOrEqual((float) $threshold->normal_max, $value, "{$parameter} di atas normal.");
                }
            }
        }
    }

    public function test_legacy_mode_without_new_options_is_unchanged(): void
    {
        $this->artisan('sensor:simulate', [
            '--pond' => $this->pond->id,
            '--scenario' => 'normal',
            '--count' => 10,
        ])->assertSuccessful();

        $readings = $this->readings();

        $this->assertCount(10, $readings);
        foreach ($readings as $reading) {
            // Mode lama menulis semua pembacaan pada waktu proses (tanpa sebaran jam).
            $this->assertLessThan(1, abs($reading->recorded_at->diffInMinutes(now())));
            $this->assertGreaterThanOrEqual(6.5, (float) $reading->ph);
            $this->assertLessThanOrEqual(8.5, (float) $reading->ph);
        }
    }

    public function test_fresh_removes_only_old_simulated_readings_inside_window(): void
    {
        $inside = SensorReading::create([
            'pond_id' => $this->pond->id,
            'device_id' => $this->device->id,
            'recorded_at' => now()->subHours(1),
            'ph' => 7.0,
        ]);

        $outsideWindow = SensorReading::create([
            'pond_id' => $this->pond->id,
            'device_id' => $this->device->id,
            'recorded_at' => now()->subHours(48),
            'ph' => 7.0,
        ]);

        $otherPond = Pond::create([
            'name' => 'Kolam Lain',
            'location' => 'Sektor Lain',
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);
        $otherReading = SensorReading::create([
            'pond_id' => $otherPond->id,
            'recorded_at' => now()->subHours(1),
            'ph' => 7.0,
        ]);

        $this->artisan('sensor:simulate', [
            '--pond' => $this->pond->id,
            '--scenario' => 'normal',
            '--hours' => 24,
            '--interval' => 60,
            '--fresh' => true,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertDatabaseMissing('sensor_readings', ['id' => $inside->id]);
        $this->assertDatabaseHas('sensor_readings', ['id' => $outsideWindow->id]);
        $this->assertDatabaseHas('sensor_readings', ['id' => $otherReading->id]);

        // 24 jam / 60 menit = 24 langkah + 1, ditambah satu pembacaan lama di luar jendela.
        $this->assertSame(26, $this->readings()->count());
    }

    public function test_fresh_requires_confirmation_without_force(): void
    {
        $old = SensorReading::create([
            'pond_id' => $this->pond->id,
            'device_id' => $this->device->id,
            'recorded_at' => now()->subHours(1),
            'ph' => 7.0,
        ]);

        $this->artisan('sensor:simulate', [
            '--pond' => $this->pond->id,
            '--scenario' => 'normal',
            '--hours' => 24,
            '--interval' => 60,
            '--fresh' => true,
        ])
            ->expectsConfirmation(
                "Hapus 1 pembacaan simulasi lama pada perangkat {$this->device->name}?",
                'no'
            )
            ->assertFailed();

        $this->assertDatabaseHas('sensor_readings', ['id' => $old->id]);
        $this->assertSame(1, $this->readings()->count(), 'Tidak ada pembacaan baru bila dibatalkan.');
    }

    public function test_fresh_without_hours_is_rejected_and_deletes_nothing(): void
    {
        $old = SensorReading::create([
            'pond_id' => $this->pond->id,
            'device_id' => $this->device->id,
            'recorded_at' => now()->subHours(1),
            'ph' => 7.0,
        ]);

        $this->artisan('sensor:simulate', [
            '--pond' => $this->pond->id,
            '--scenario' => 'normal',
            '--count' => 2,
            '--fresh' => true,
            '--force' => true,
        ])->assertFailed();

        $this->assertDatabaseHas('sensor_readings', ['id' => $old->id]);
        $this->assertSame(1, $this->readings()->count());
    }
}
