<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\DetectionEvent;
use App\Models\Device;
use App\Models\Pond;
use App\Models\SensorReading;
use App\Models\Threshold;
use App\Support\FishHealthCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DetectionIngestTest extends TestCase
{
    use RefreshDatabase;

    private Pond $pond;

    private Device $device;

    private string $deviceKey;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'fish_health.alerts.min_confidence' => 0.6,
            'fish_health.alerts.merge_window_minutes' => 15,
            'fish_health.alerts.resolve_after_minutes' => 30,
            'fish_health.ingest.max_detections' => 50,
            'fish_health.ingest.detected_at_future_minutes' => 5,
            'fish_health.ingest.snapshot_max_kb' => 5120,
            'fish_health.use_forecast' => false,
            'push.enabled' => false,
        ]);

        $this->pond = Pond::create([
            'name' => 'Kolam Deteksi Uji',
            'location' => 'Sektor Uji',
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);

        $this->deviceKey = Str::random(64);
        $this->device = Device::create([
            'pond_id' => $this->pond->id,
            'name' => 'Kamera Kolam Uji',
            'api_key_hash' => hash('sha256', $this->deviceKey),
            'is_active' => true,
        ]);

        Threshold::create([
            'parameter' => 'dissolved_oxygen',
            'normal_min' => 4.0,
            'normal_max' => 10.0,
            'danger_min' => 2.0,
            'danger_max' => 12.0,
        ]);

        Threshold::create([
            'parameter' => 'ammonia',
            'normal_min' => 0.0,
            'normal_max' => 0.1,
            'danger_min' => 0.0,
            'danger_max' => 0.5,
        ]);
    }

    public function test_missing_device_key_returns_401(): void
    {
        $this->postJson('/api/v1/device/detections', $this->payload())
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_invalid_device_key_returns_401(): void
    {
        $this->withHeader('X-Device-Key', 'kunci-palsu')
            ->postJson('/api/v1/device/detections', $this->payload())
            ->assertUnauthorized()
            ->assertJson(['message' => 'Kunci perangkat tidak valid.']);
    }

    public function test_inactive_device_returns_403(): void
    {
        $this->device->update(['is_active' => false]);

        $this->withHeader('X-Device-Key', $this->deviceKey)
            ->postJson('/api/v1/device/detections', $this->payload())
            ->assertForbidden()
            ->assertJson(['message' => 'Perangkat dinonaktifkan.']);
    }

    public function test_valid_detection_is_stored_with_catalog_and_device(): void
    {
        $response = $this->postDetection($this->payload([
            'detections' => [
                ['label' => 'ikan_mati', 'confidence' => 0.92, 'count' => 2],
            ],
        ]));

        $response->assertCreated()
            ->assertJsonPath('received', 1)
            ->assertJsonPath('alerts_created', 1)
            ->assertJsonPath('events.0.label', 'ikan_mati')
            ->assertJsonPath('events.0.label_name', 'Ikan Mati')
            ->assertJsonPath('events.0.level', 'bahaya')
            ->assertJsonPath('events.0.known', true);

        $event = DetectionEvent::firstOrFail();
        $this->assertSame($this->pond->id, $event->pond_id);
        $this->assertSame($this->device->id, $event->device_id);
        $this->assertSame('ikan_mati', $event->label);
        $this->assertSame(0.92, $event->confidence);
        $this->assertSame(2, $event->count);
        $this->assertSame('YOLOv8', $event->model_name);
        $this->assertSame('1.0.0', $event->model_version);
        $this->assertSame('kolam', $event->source_mode);
        $this->assertNotNull($this->device->fresh()->last_seen_at);

        $alert = Alert::firstOrFail();
        $this->assertSame(Alert::TYPE_DETECTION, $alert->type);
        $this->assertSame('deteksi', $alert->parameter);
        $this->assertSame('ikan_mati', $alert->detection_label);
        $this->assertSame(2, $alert->detection_count);
        $this->assertStringContainsString('dugaan awal', (string) $alert->message);
    }

    public function test_source_mode_defaults_to_kolam_and_accepts_sampel(): void
    {
        $payload = $this->payload();
        unset($payload['source_mode']);

        $this->postDetection($payload)->assertCreated()->assertJsonPath('events.0.source_mode', 'kolam');

        $this->postDetection($this->payload([
            'source_mode' => 'sampel',
            'detections' => [['label' => 'sirip_rusak', 'confidence' => 0.7, 'count' => 1]],
        ]))->assertCreated()->assertJsonPath('events.0.source_mode', 'sampel');
    }

    public function test_confidence_count_and_label_are_validated(): void
    {
        $this->postDetection($this->payload([
            'detections' => [['label' => 'ikan_mati', 'confidence' => 1.2, 'count' => 0]],
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'detections.0.confidence',
            'detections.0.count',
        ]);

        $this->postDetection($this->payload([
            'detections' => [['label' => str_repeat('a', 51), 'confidence' => 0.8, 'count' => 1]],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['detections.0.label']);
    }

    public function test_future_detected_at_and_too_many_detections_are_rejected(): void
    {
        $this->postDetection($this->payload([
            'detected_at' => now()->addMinutes(10)->toIso8601String(),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['detected_at']);

        $many = array_fill(0, 51, ['label' => 'ikan_mati', 'confidence' => 0.8, 'count' => 1]);
        $this->postDetection($this->payload([
            'detections' => $many,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['detections']);
    }

    public function test_invalid_source_mode_and_model_are_rejected(): void
    {
        $this->postDetection($this->payload([
            'source_mode' => 'udara',
            'model' => ['name' => '', 'version' => ''],
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'source_mode',
            'model.name',
            'model.version',
        ]);
    }

    public function test_snapshot_wrong_type_and_too_large_are_rejected(): void
    {
        $text = UploadedFile::fake()->create('catatan.txt', 10, 'text/plain');
        $this->postMultipart($text)->assertUnprocessable()->assertJsonValidationErrors(['snapshot']);

        $large = UploadedFile::fake()->create('besar.jpg', 6000, 'image/jpeg');
        $this->postMultipart($large)->assertUnprocessable()->assertJsonValidationErrors(['snapshot']);
    }

    public function test_valid_snapshot_is_stored_on_private_disk_and_served_only_by_route(): void
    {
        Storage::fake('local');

        $snapshot = UploadedFile::fake()->create('kolam.jpg', 120, 'image/jpeg');
        $this->postMultipart($snapshot)
            ->assertCreated()
            ->assertJsonPath('snapshot_stored', true)
            ->assertJsonPath('events.0.snapshot_available', true);

        $event = DetectionEvent::firstOrFail();
        $this->assertNotNull($event->snapshot_path);
        Storage::disk('local')->assertExists($event->snapshot_path);
        Storage::disk('public')->assertMissing($event->snapshot_path);
        $this->assertFileDoesNotExist(public_path($event->snapshot_path));
    }

    public function test_unknown_label_is_stored_as_tidak_dikenal_without_alert(): void
    {
        $this->postDetection($this->payload([
            'detections' => [['label' => 'penyakit_baru', 'confidence' => 0.99, 'count' => 1]],
        ]))->assertCreated();

        $this->assertSame(FishHealthCatalog::UNKNOWN_KEY, DetectionEvent::firstOrFail()->label);
        $this->assertDatabaseCount('alerts', 0);
    }

    public function test_markup_label_is_stored_as_unknown_and_returns_safe_label_name(): void
    {
        $markup = '<img src=x onerror=alert(1)>';

        $response = $this->postDetection($this->payload([
            'detections' => [['label' => $markup, 'confidence' => 0.99, 'count' => 1]],
        ]));

        $response->assertCreated()
            ->assertJsonPath('events.0.label', FishHealthCatalog::UNKNOWN_KEY)
            ->assertJsonPath('events.0.label_name', 'Tidak dikenal');

        $this->assertSame(FishHealthCatalog::UNKNOWN_KEY, DetectionEvent::firstOrFail()->label);
        $this->assertDatabaseCount('alerts', 0);
        $this->assertStringNotContainsString('<img', (string) json_encode($response->json()));
    }

    public function test_minimum_confidence_threshold_controls_alert_creation(): void
    {
        $this->postDetection($this->payload([
            'detections' => [['label' => 'ikan_mati', 'confidence' => 0.59, 'count' => 1]],
        ]))->assertCreated()->assertJsonPath('alerts_created', 0);

        $this->postDetection($this->payload([
            'detections' => [['label' => 'ikan_megap', 'confidence' => 0.6, 'count' => 1]],
        ]))->assertCreated()->assertJsonPath('alerts_created', 1);

        $this->assertDatabaseCount('alerts', 1);
    }

    public function test_same_label_inside_window_is_merged_into_one_alert(): void
    {
        $this->postDetection($this->payload([
            'detected_at' => now()->subMinutes(2)->toIso8601String(),
            'detections' => [['label' => 'ikan_mati', 'confidence' => 0.9, 'count' => 2]],
        ]))->assertCreated()->assertJsonPath('alerts_created', 1);

        $this->postDetection($this->payload([
            'detected_at' => now()->toIso8601String(),
            'detections' => [['label' => 'ikan_mati', 'confidence' => 0.95, 'count' => 1]],
        ]))->assertCreated()->assertJsonPath('alerts_merged', 1);

        $this->assertDatabaseCount('alerts', 1);
        $alert = Alert::firstOrFail();
        $this->assertSame(3, $alert->detection_count);
        $this->assertNull($alert->resolved_at);
        $this->assertSame(0.95, $alert->value);
    }

    public function test_same_label_outside_window_resolves_old_alert_and_creates_new_one(): void
    {
        $this->postDetection($this->payload([
            'detected_at' => now()->subMinutes(20)->toIso8601String(),
            'detections' => [['label' => 'ikan_mati', 'confidence' => 0.9, 'count' => 1]],
        ]))->assertCreated();

        $this->postDetection($this->payload([
            'detected_at' => now()->toIso8601String(),
            'detections' => [['label' => 'ikan_mati', 'confidence' => 0.9, 'count' => 1]],
        ]))->assertCreated()->assertJsonPath('alerts_created', 1);

        $this->assertDatabaseCount('alerts', 2);
        $this->assertSame(1, Alert::whereNull('resolved_at')->count());
        $this->assertSame(1, Alert::whereNotNull('resolved_at')->count());
    }

    public function test_ikan_megap_escalates_to_danger_when_latest_do_is_below_normal_min(): void
    {
        SensorReading::create([
            'pond_id' => $this->pond->id,
            'device_id' => $this->device->id,
            'recorded_at' => now()->subMinutes(1),
            'dissolved_oxygen' => 3.2,
        ]);

        $this->postDetection($this->payload([
            'detections' => [['label' => 'ikan_megap', 'confidence' => 0.9, 'count' => 1]],
        ]))->assertCreated();

        $this->assertSame(Alert::LEVEL_DANGER, Alert::firstOrFail()->level);
    }

    public function test_ikan_megap_stays_warning_when_latest_do_is_normal(): void
    {
        SensorReading::create([
            'pond_id' => $this->pond->id,
            'device_id' => $this->device->id,
            'recorded_at' => now()->subMinutes(1),
            'dissolved_oxygen' => 6.0,
        ]);

        $this->postDetection($this->payload([
            'detections' => [['label' => 'ikan_megap', 'confidence' => 0.9, 'count' => 1]],
        ]))->assertCreated();

        $this->assertSame(Alert::LEVEL_WARNING, Alert::firstOrFail()->level);
    }

    public function test_stale_detection_alert_is_resolved_when_new_detection_arrives(): void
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

        $this->postDetection($this->payload([
            'detections' => [['label' => 'ikan_megap', 'confidence' => 0.9, 'count' => 1]],
        ]))->assertCreated();

        $this->assertNotNull($alert->fresh()->resolved_at);
    }

    public function test_multipart_payload_with_json_fields_is_accepted(): void
    {
        Storage::fake('local');

        $response = $this->withHeader('X-Device-Key', $this->deviceKey)
            ->withHeader('Accept', 'application/json')
            ->post('/api/v1/device/detections', [
                'detected_at' => now()->toIso8601String(),
                'source_mode' => 'kolam',
                'model' => json_encode(['name' => 'YOLOv8', 'version' => '1.0.0']),
                'detections' => json_encode([
                    ['label' => 'bintik_putih', 'confidence' => 0.8, 'count' => 1],
                ]),
                'snapshot' => UploadedFile::fake()->create('sampel.png', 80, 'image/png'),
            ]);

        $response->assertCreated()
            ->assertJsonPath('events.0.label', 'bintik_putih')
            ->assertJsonPath('snapshot_stored', true);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'detected_at' => now()->toIso8601String(),
            'source_mode' => 'kolam',
            'model' => ['name' => 'YOLOv8', 'version' => '1.0.0'],
            'detections' => [
                ['label' => 'ikan_mati', 'confidence' => 0.9, 'count' => 1],
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postDetection(array $payload): TestResponse
    {
        return $this->withHeader('X-Device-Key', $this->deviceKey)
            ->postJson('/api/v1/device/detections', $payload);
    }

    private function postMultipart(UploadedFile $snapshot): TestResponse
    {
        return $this->withHeader('X-Device-Key', $this->deviceKey)
            ->withHeader('Accept', 'application/json')
            ->post('/api/v1/device/detections', array_merge($this->payload(), [
                'snapshot' => $snapshot,
            ]));
    }
}
