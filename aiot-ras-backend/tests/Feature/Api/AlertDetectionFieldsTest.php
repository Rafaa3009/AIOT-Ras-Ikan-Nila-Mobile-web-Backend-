<?php

namespace Tests\Feature\Api;

use App\Models\Alert;
use App\Models\Pond;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kontrak field deteksi yang bersifat aditif pada GET /api/v1/alerts.
 * Peringatan sensor lama tidak boleh berubah.
 */
class AlertDetectionFieldsTest extends TestCase
{
    use RefreshDatabase;

    private function petugas(): User
    {
        return User::factory()->create(['role' => User::ROLE_PETUGAS]);
    }

    public function test_detection_alert_exposes_additive_detection_fields(): void
    {
        $pond = Pond::factory()->create();
        $alert = Alert::factory()->create([
            'pond_id' => $pond->id,
            'type' => Alert::TYPE_DETECTION,
            'parameter' => 'deteksi',
            'detection_label' => 'ikan_mati',
            'detection_count' => 2,
            'detection_last_seen_at' => '2026-12-09 01:30:00',
            'level' => Alert::LEVEL_DANGER,
            'direction' => Alert::DIRECTION_HIGH,
            'value' => 0.9,
            'message' => 'Terdeteksi Ikan Mati (2 ikan).',
            'triggered_at' => '2026-12-09 01:30:00',
        ]);

        $response = $this->actingAs($this->petugas())
            ->getJson('/api/v1/alerts?active=1');

        $response->assertOk()
            ->assertJsonPath('data.0.type', Alert::TYPE_DETECTION)
            ->assertJsonPath('data.0.parameter', 'deteksi')
            ->assertJsonPath('data.0.detection_label', 'ikan_mati')
            ->assertJsonPath('data.0.detection_label_name', 'Ikan Mati')
            ->assertJsonPath('data.0.detection_level', 'bahaya')
            ->assertJsonPath('data.0.detection_count', 2)
            ->assertJsonPath(
                'data.0.detection_last_seen_at',
                $alert->detection_last_seen_at->toIso8601String()
            )
            ->assertJsonPath('data.0.level', Alert::LEVEL_DANGER)
            ->assertJsonPath('data.0.is_active', true);
    }

    public function test_sensor_alert_keeps_detection_fields_null_and_old_fields_intact(): void
    {
        $pond = Pond::factory()->create();
        Alert::factory()->create([
            'pond_id' => $pond->id,
            'type' => Alert::TYPE_SENSOR,
            'parameter' => 'ph',
            'level' => Alert::LEVEL_WARNING,
            'direction' => Alert::DIRECTION_LOW,
            'value' => 6.2,
            'message' => 'pH terlalu rendah (6.20)',
            'triggered_at' => '2026-12-09 01:00:00',
        ]);

        $response = $this->actingAs($this->petugas())
            ->getJson('/api/v1/alerts?active=1');

        $response->assertOk()
            ->assertJsonPath('data.0.type', Alert::TYPE_SENSOR)
            ->assertJsonPath('data.0.parameter', 'ph')
            ->assertJsonPath('data.0.value', 6.2)
            ->assertJsonPath('data.0.direction', Alert::DIRECTION_LOW)
            ->assertJsonPath('data.0.detection_label', null)
            ->assertJsonPath('data.0.detection_label_name', null)
            ->assertJsonPath('data.0.detection_level', null)
            ->assertJsonPath('data.0.detection_count', null)
            ->assertJsonPath('data.0.detection_last_seen_at', null);
    }
}
