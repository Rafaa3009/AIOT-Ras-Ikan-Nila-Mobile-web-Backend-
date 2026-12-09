<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\DetectionEvent;
use App\Models\Pond;
use App\Models\SensorReading;
use App\Models\Threshold;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DetectionReadApiTest extends TestCase
{
    use RefreshDatabase;

    private Pond $pond;

    private User $admin;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();

        config(['fish_health.use_forecast' => false]);

        $this->pond = Pond::create([
            'name' => 'Kolam Baca Deteksi',
            'location' => 'Sektor Uji',
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        Threshold::create([
            'parameter' => 'ammonia',
            'normal_min' => 0.0,
            'normal_max' => 0.1,
            'danger_min' => 0.0,
            'danger_max' => 0.5,
        ]);
    }

    public function test_guest_cannot_access_detection_read_routes(): void
    {
        $event = DetectionEvent::factory()->create(['pond_id' => $this->pond->id]);

        $this->getJson("/api/v1/ponds/{$this->pond->id}/detections")
            ->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        $this->getJson("/api/v1/ponds/{$this->pond->id}/detections/latest")
            ->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        $this->getJson("/api/v1/ponds/{$this->pond->id}/detections/{$event->id}/snapshot")
            ->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    }

    public function test_admin_and_petugas_can_list_and_read_latest_detections(): void
    {
        DetectionEvent::factory()->create([
            'pond_id' => $this->pond->id,
            'label' => 'ikan_mati',
            'detected_at' => now()->subMinutes(5),
        ]);

        foreach ([$this->admin, $this->petugas] as $user) {
            $this->actingAs($user)
                ->getJson("/api/v1/ponds/{$this->pond->id}/detections")
                ->assertOk()
                ->assertJsonStructure(['data', 'links', 'meta'])
                ->assertJsonPath('data.0.label_name', 'Ikan Mati');

            $this->actingAs($user)
                ->getJson("/api/v1/ponds/{$this->pond->id}/detections/latest")
                ->assertOk()
                ->assertJsonPath('pond_id', $this->pond->id)
                ->assertJsonPath('has_detections', true)
                ->assertJsonPath('labels.0.label', 'ikan_mati');
        }
    }

    public function test_list_supports_label_source_mode_and_date_filters(): void
    {
        DetectionEvent::factory()->create([
            'pond_id' => $this->pond->id,
            'label' => 'ikan_mati',
            'source_mode' => DetectionEvent::SOURCE_KOLAM,
            'detected_at' => now()->subDays(2),
        ]);
        $wanted = DetectionEvent::factory()->create([
            'pond_id' => $this->pond->id,
            'label' => 'sirip_rusak',
            'source_mode' => DetectionEvent::SOURCE_SAMPEL,
            'detected_at' => now()->subHour(),
        ]);

        $response = $this->actingAs($this->petugas)->getJson(
            "/api/v1/ponds/{$this->pond->id}/detections?label=sirip_rusak&source_mode=sampel"
            .'&from='.urlencode(now()->subDay()->toIso8601String())
            .'&to='.urlencode(now()->addHour()->toIso8601String())
        );

        $response->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame($wanted->id, $response->json('data.0.id'));
    }

    public function test_missing_pond_returns_404(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/v1/ponds/999/detections')
            ->assertNotFound();
        $this->actingAs($this->admin)
            ->getJson('/api/v1/ponds/999/detections/latest')
            ->assertNotFound();
        $this->actingAs($this->admin)
            ->getJson('/api/v1/ponds/999/detections/1/snapshot')
            ->assertNotFound();
    }

    public function test_inactive_user_cannot_access_detection_read_routes(): void
    {
        $inactive = User::factory()->create([
            'role' => User::ROLE_PETUGAS,
            'is_active' => false,
        ]);
        $event = DetectionEvent::factory()->create(['pond_id' => $this->pond->id]);

        $this->actingAs($inactive)
            ->getJson("/api/v1/ponds/{$this->pond->id}/detections")
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
        $this->actingAs($inactive)
            ->getJson("/api/v1/ponds/{$this->pond->id}/detections/latest")
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
        $this->actingAs($inactive)
            ->getJson("/api/v1/ponds/{$this->pond->id}/detections/{$event->id}/snapshot")
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
    }

    public function test_active_petugas_can_read_detections_for_any_pond(): void
    {
        // Keputusan produk: akses kolam berbasis peran, bukan kepemilikan kolam.
        $second = Pond::create([
            'name' => 'Kolam Kedua',
            'location' => 'Sektor Lain',
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);

        foreach ([$this->pond, $second] as $pond) {
            DetectionEvent::factory()->create([
                'pond_id' => $pond->id,
                'label' => 'ikan_mati',
                'detected_at' => now()->subMinute(),
            ]);

            $this->actingAs($this->petugas)
                ->getJson("/api/v1/ponds/{$pond->id}/detections")
                ->assertOk()
                ->assertJsonPath('data.0.label_name', 'Ikan Mati');
            $this->actingAs($this->petugas)
                ->getJson("/api/v1/ponds/{$pond->id}/detections/latest")
                ->assertOk()
                ->assertJsonPath('pond_id', $pond->id)
                ->assertJsonPath('has_detections', true);
        }
    }

    public function test_latest_summary_combines_detections_and_sensor_status(): void
    {
        DetectionEvent::factory()->create([
            'pond_id' => $this->pond->id,
            'label' => 'ikan_mati',
            'count' => 2,
            'detected_at' => now()->subMinutes(3),
        ]);

        SensorReading::create([
            'pond_id' => $this->pond->id,
            'recorded_at' => now()->subMinute(),
            'ammonia' => 0.8,
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson("/api/v1/ponds/{$this->pond->id}/detections/latest")
            ->assertOk();

        $response->assertJsonPath('labels.0.label_name', 'Ikan Mati')
            ->assertJsonPath('labels.0.level', 'bahaya')
            ->assertJsonPath('labels.0.total_count', 2);

        $recommendations = $response->json('recommendations');
        $this->assertNotEmpty($recommendations);
        $this->assertLessThanOrEqual(3, count($recommendations));
        $this->assertSame('detection.dead_high_ammonia', $recommendations[0]['code']);
        $this->assertSame('Dugaan awal', $recommendations[0]['label']);
        $this->assertStringContainsString('bukan diagnosis', $recommendations[0]['disclaimer']);
        $this->assertNotEmpty($response->json('disclaimer'));
    }

    public function test_latest_resolves_stale_detection_alert(): void
    {
        $alert = Alert::create([
            'pond_id' => $this->pond->id,
            'type' => Alert::TYPE_DETECTION,
            'parameter' => 'deteksi',
            'detection_label' => 'ikan_mati',
            'detection_count' => 1,
            'detection_last_seen_at' => now()->subMinutes(60),
            'level' => Alert::LEVEL_DANGER,
            'direction' => Alert::DIRECTION_HIGH,
            'value' => 0.9,
            'message' => 'Peringatan lama',
            'triggered_at' => now()->subMinutes(60),
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/ponds/{$this->pond->id}/detections/latest")
            ->assertOk();

        $this->assertNotNull($alert->fresh()->resolved_at);
    }

    public function test_snapshot_is_private_and_only_served_by_authenticated_route(): void
    {
        Storage::fake('local');

        $event = DetectionEvent::factory()->create([
            'pond_id' => $this->pond->id,
            'snapshot_path' => 'detections/'.$this->pond->id.'/2026/12/snapshot.jpg',
        ]);
        Storage::disk('local')->put($event->snapshot_path, 'ISI-SNAPSHOT');
        Storage::disk('public')->assertMissing($event->snapshot_path);

        $this->getJson("/api/v1/ponds/{$this->pond->id}/detections/{$event->id}/snapshot")
            ->assertUnauthorized();

        $response = $this->actingAs($this->petugas)
            ->get("/api/v1/ponds/{$this->pond->id}/detections/{$event->id}/snapshot")
            ->assertOk()
            ->assertDownload('snapshot.jpg');

        $this->assertSame('ISI-SNAPSHOT', $response->streamedContent());
    }

    public function test_snapshot_returns_404_when_missing_or_belongs_to_other_pond(): void
    {
        Storage::fake('local');

        $event = DetectionEvent::factory()->create([
            'pond_id' => $this->pond->id,
            'snapshot_path' => 'detections/'.$this->pond->id.'/hilang.jpg',
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/ponds/{$this->pond->id}/detections/{$event->id}/snapshot")
            ->assertNotFound();

        $other = Pond::create([
            'name' => 'Kolam Lain',
            'location' => 'Uji',
            'is_active' => true,
        ]);

        Storage::disk('local')->put($event->snapshot_path, 'data');

        $this->actingAs($this->admin)
            ->getJson("/api/v1/ponds/{$other->id}/detections/{$event->id}/snapshot")
            ->assertNotFound();
    }

    public function test_event_without_snapshot_returns_404(): void
    {
        $event = DetectionEvent::factory()->create([
            'pond_id' => $this->pond->id,
            'snapshot_path' => null,
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/ponds/{$this->pond->id}/detections/{$event->id}/snapshot")
            ->assertNotFound();
    }
}
