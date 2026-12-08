<?php

namespace Tests\Feature;

use App\Contracts\FcmAccessTokenProvider;
use App\Jobs\SendAlertPush;
use App\Models\Alert;
use App\Models\DetectionEvent;
use App\Models\Device;
use App\Models\Pond;
use App\Models\PushToken;
use App\Models\Threshold;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeFcmAccessTokenProvider;
use Tests\TestCase;

class DetectionAlertPushTest extends TestCase
{
    use RefreshDatabase;

    private Pond $pond;

    private Device $device;

    private string $deviceKey;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'push.enabled' => true,
            'push.project_id' => 'demo-project',
            'push.cooldown_minutes' => 10,
            'fish_health.use_forecast' => false,
        ]);

        $this->app->instance(FcmAccessTokenProvider::class, new FakeFcmAccessTokenProvider);

        $this->pond = Pond::create([
            'name' => 'Kolam Deteksi Push',
            'location' => 'Sektor Uji',
            'latitude' => -6.55,
            'longitude' => 107.45,
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);

        $this->deviceKey = Str::random(64);
        $this->device = Device::create([
            'pond_id' => $this->pond->id,
            'name' => 'Kamera Push',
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

        $admin = User::factory()->create([
            'email' => 'admin-deteksi@example.test',
            'role' => User::ROLE_ADMIN,
        ]);

        PushToken::create([
            'user_id' => $admin->id,
            'token' => 'token-deteksi-fcm',
            'platform' => PushToken::PLATFORM_ANDROID,
            'device_label' => 'Ponsel Admin',
        ]);
    }

    public function test_detection_alert_sends_push_without_sensitive_data(): void
    {
        $this->fakeSuccessfulPush();

        $this->postDetection()->assertCreated();

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request): bool {
            $message = $request['message'];
            $body = $request->body();

            return $message['notification']['title'] === 'Peringatan Bahaya'
                && str_contains($message['notification']['body'], 'Ikan Mati')
                && str_contains($message['notification']['body'], 'dugaan awal')
                && $message['data'] === [
                    'alert_id' => (string) Alert::firstOrFail()->id,
                    'pond_id' => (string) $this->pond->id,
                    'level' => Alert::LEVEL_DANGER,
                ]
                && ! str_contains($body, '-6.55')
                && ! str_contains($body, '107.45')
                && ! str_contains($body, 'admin-deteksi@example.test')
                && ! str_contains($body, 'Ponsel Admin');
        });
    }

    public function test_push_job_is_dispatched_for_new_detection_alert(): void
    {
        Bus::fake([SendAlertPush::class]);

        $this->postDetection()->assertCreated();

        Bus::assertDispatched(SendAlertPush::class);
    }

    public function test_cooldown_blocks_duplicate_push_for_same_detection_label(): void
    {
        $this->fakeSuccessfulPush();

        $first = $this->createDetectionAlert('ikan_mati', Alert::LEVEL_DANGER);
        $second = $this->createDetectionAlert('ikan_mati', Alert::LEVEL_DANGER);

        SendAlertPush::dispatch($first->id);
        SendAlertPush::dispatch($second->id);

        Http::assertSentCount(1);
    }

    public function test_cooldown_allows_different_detection_labels(): void
    {
        $this->fakeSuccessfulPush();

        $first = $this->createDetectionAlert('ikan_mati', Alert::LEVEL_DANGER);
        $second = $this->createDetectionAlert('ikan_megap', Alert::LEVEL_WARNING);

        SendAlertPush::dispatch($first->id);
        SendAlertPush::dispatch($second->id);

        Http::assertSentCount(2);
    }

    public function test_push_failure_does_not_break_detection_ingest(): void
    {
        Http::fake(fn () => throw new ConnectionException('koneksi uji gagal'));

        $this->postDetection()->assertCreated();

        $this->assertDatabaseCount('detection_events', 1);
        $this->assertDatabaseCount('alerts', 1);
    }

    private function postDetection(): TestResponse
    {
        return $this->withHeader('X-Device-Key', $this->deviceKey)
            ->postJson('/api/v1/device/detections', [
                'detected_at' => now()->toIso8601String(),
                'source_mode' => 'kolam',
                'model' => ['name' => 'YOLOv8', 'version' => '1.0.0'],
                'detections' => [
                    ['label' => 'ikan_mati', 'confidence' => 0.9, 'count' => 2],
                ],
            ]);
    }

    private function createDetectionAlert(string $label, string $level): Alert
    {
        $event = DetectionEvent::factory()->create([
            'pond_id' => $this->pond->id,
            'device_id' => $this->device->id,
            'label' => $label,
        ]);

        return Alert::create([
            'pond_id' => $this->pond->id,
            'type' => Alert::TYPE_DETECTION,
            'parameter' => 'deteksi',
            'detection_label' => $label,
            'detection_count' => 1,
            'detection_last_seen_at' => now(),
            'level' => $level,
            'direction' => Alert::DIRECTION_HIGH,
            'value' => 0.9,
            'message' => 'Peringatan uji',
            'triggered_at' => now(),
        ]);
    }

    private function fakeSuccessfulPush(): void
    {
        Http::fake([
            'https://fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/demo-project/messages/1',
            ], 200),
        ]);
    }
}
