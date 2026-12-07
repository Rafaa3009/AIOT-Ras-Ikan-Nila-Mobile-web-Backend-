<?php

namespace Tests\Feature;

use App\Contracts\FcmAccessTokenProvider;
use App\Jobs\SendAlertPush;
use App\Models\Alert;
use App\Models\Device;
use App\Models\Pond;
use App\Models\PushToken;
use App\Models\Threshold;
use App\Models\User;
use App\Support\SensorParameter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeFcmAccessTokenProvider;
use Tests\TestCase;

class PushAlertNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Pond $pond;

    private Device $device;

    private string $deviceKey;

    private User $admin;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'push.enabled' => true,
            'push.project_id' => 'demo-project',
            'push.cooldown_minutes' => 10,
        ]);

        $this->app->instance(FcmAccessTokenProvider::class, new FakeFcmAccessTokenProvider);

        $this->pond = Pond::create([
            'name' => 'Kolam Push Uji',
            'location' => 'Sektor Uji',
            'latitude' => -6.55,
            'longitude' => 107.45,
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);

        $this->deviceKey = Str::random(64);
        $this->device = Device::create([
            'pond_id' => $this->pond->id,
            'name' => 'Node Sensor Push',
            'api_key_hash' => hash('sha256', $this->deviceKey),
            'is_active' => true,
        ]);

        Threshold::create([
            'parameter' => SensorParameter::PH,
            'normal_min' => 6.5,
            'normal_max' => 8.5,
            'danger_min' => 6.0,
            'danger_max' => 9.0,
        ]);

        $this->admin = User::factory()->admin()->create(['email' => 'admin@example.test']);
        $this->petugas = User::factory()->create([
            'email' => 'petugas@example.test',
            'role' => User::ROLE_PETUGAS,
        ]);
        $inactive = User::factory()->create([
            'email' => 'nonaktif@example.test',
            'role' => User::ROLE_PETUGAS,
            'is_active' => false,
        ]);

        PushToken::create([
            'user_id' => $this->admin->id,
            'token' => 'admin-fcm-token',
            'platform' => PushToken::PLATFORM_ANDROID,
            'device_label' => 'Ponsel Admin',
        ]);
        PushToken::create([
            'user_id' => $this->petugas->id,
            'token' => 'petugas-fcm-token',
            'platform' => PushToken::PLATFORM_ANDROID,
            'device_label' => 'Ponsel Petugas',
        ]);
        PushToken::create([
            'user_id' => $inactive->id,
            'token' => 'nonaktif-fcm-token',
            'platform' => PushToken::PLATFORM_ANDROID,
            'device_label' => 'Ponsel Nonaktif',
        ]);
    }

    public function test_new_danger_alert_pushes_to_active_admin_and_petugas_only(): void
    {
        $this->fakeSuccessfulPush();

        $this->postReading(5.5)->assertCreated();

        $alert = Alert::firstOrFail();
        $this->assertSame(Alert::LEVEL_DANGER, $alert->level);

        Http::assertSentCount(2);

        $sentTokens = collect(Http::recorded())
            ->map(fn (array $pair): string => $pair[0]['message']['token'])
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['admin-fcm-token', 'petugas-fcm-token'], $sentTokens);

        Http::assertSent(function (ClientRequest $request) use ($alert): bool {
            $message = $request['message'];

            return $message['notification']['title'] === 'Peringatan Bahaya'
                && $message['notification']['body'] === 'Kolam Push Uji: pH rendah, 5,5 (Bahaya)'
                && $message['data'] === [
                    'alert_id' => (string) $alert->id,
                    'pond_id' => (string) $this->pond->id,
                    'level' => Alert::LEVEL_DANGER,
                ]
                && $message['android']['priority'] === 'HIGH'
                && $message['apns']['headers']['apns-priority'] === '10';
        });
    }

    public function test_web_token_payload_includes_webpush_block_and_pond_link(): void
    {
        PushToken::query()->delete();
        PushToken::create([
            'user_id' => $this->admin->id,
            'token' => 'admin-web-fcm-token',
            'platform' => PushToken::PLATFORM_WEB,
            'device_label' => 'Peramban Admin',
        ]);

        $this->fakeSuccessfulPush();

        $alert = $this->createAlert(SensorParameter::PH, Alert::LEVEL_DANGER);
        SendAlertPush::dispatch($alert->id);

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request) use ($alert): bool {
            $message = $request['message'];

            return $message['token'] === 'admin-web-fcm-token'
                && $message['webpush']['headers']['Urgency'] === 'high'
                && $message['webpush']['notification']['title'] === 'Peringatan Bahaya'
                && $message['webpush']['notification']['body'] === 'Kolam Push Uji: pH rendah, 5,5 (Bahaya)'
                && $message['webpush']['fcm_options']['link'] === url('/ponds/'.$this->pond->id)
                && $message['data'] === [
                    'alert_id' => (string) $alert->id,
                    'pond_id' => (string) $this->pond->id,
                    'level' => Alert::LEVEL_DANGER,
                ]
                && ! str_contains($request->body(), '-6.55');
        });
    }

    public function test_android_token_has_no_webpush_block(): void
    {
        PushToken::query()->delete();
        PushToken::create([
            'user_id' => $this->admin->id,
            'token' => 'admin-android-fcm-token',
            'platform' => PushToken::PLATFORM_ANDROID,
        ]);

        $this->fakeSuccessfulPush();

        $alert = $this->createAlert(SensorParameter::PH, Alert::LEVEL_WARNING);
        SendAlertPush::dispatch($alert->id);

        Http::assertSent(function (ClientRequest $request): bool {
            return ! array_key_exists('webpush', $request['message']);
        });
    }

    public function test_warning_alert_uses_normal_priority(): void
    {
        $this->fakeSuccessfulPush();

        $this->postReading(6.3)->assertCreated();

        Http::assertSentCount(2);
        Http::assertSent(function (ClientRequest $request): bool {
            $message = $request['message'];

            return $message['notification']['title'] === 'Peringatan Waspada'
                && $message['notification']['body'] === 'Kolam Push Uji: pH rendah, 6,3 (Waspada)'
                && $message['android']['priority'] === 'NORMAL'
                && $message['apns']['headers']['apns-priority'] === '5';
        });
    }

    public function test_notification_payload_has_no_coordinates_or_personal_data(): void
    {
        $this->fakeSuccessfulPush();

        $this->postReading(5.5)->assertCreated();

        Http::assertSent(function (ClientRequest $request): bool {
            $body = $request->body();

            return ! str_contains($body, '-6.55')
                && ! str_contains($body, '107.45')
                && ! str_contains($body, 'admin@example.test')
                && ! str_contains($body, 'petugas@example.test')
                && ! str_contains($body, 'Ponsel Admin')
                && ! str_contains($body, 'Ponsel Petugas')
                && array_keys($request['message']['data']) === ['alert_id', 'pond_id', 'level'];
        });
    }

    public function test_cooldown_blocks_duplicate_push_for_the_same_pond_parameter_and_level(): void
    {
        $this->fakeSuccessfulPush();

        $this->postReading(6.3)->assertCreated();
        $this->postReading(7.2)->assertCreated();
        $this->postReading(6.3)->assertCreated();

        $this->assertDatabaseCount('alerts', 2);
        Http::assertSentCount(2);
    }

    public function test_cooldown_does_not_block_a_different_parameter(): void
    {
        $this->fakeSuccessfulPush();

        $this->createAlert(SensorParameter::PH, Alert::LEVEL_WARNING);
        $this->createAlert(SensorParameter::TEMPERATURE, Alert::LEVEL_WARNING);

        SendAlertPush::dispatch(Alert::where('parameter', SensorParameter::PH)->value('id'));
        SendAlertPush::dispatch(Alert::where('parameter', SensorParameter::TEMPERATURE)->value('id'));

        Http::assertSentCount(4);
    }

    public function test_resolved_alert_does_not_send_a_push(): void
    {
        Http::fake();

        $alert = $this->createAlert(SensorParameter::PH, Alert::LEVEL_DANGER);
        $alert->update(['resolved_at' => now()]);

        SendAlertPush::dispatch($alert->id);

        Http::assertNothingSent();
    }

    public function test_push_disabled_sends_nothing_but_keeps_alerts(): void
    {
        config(['push.enabled' => false]);
        Http::fake();

        $this->postReading(5.5)->assertCreated();

        $this->assertDatabaseCount('alerts', 1);
        Http::assertNothingSent();
    }

    public function test_rejected_token_is_removed(): void
    {
        PushToken::query()->delete();
        PushToken::create([
            'user_id' => $this->admin->id,
            'token' => 'unregistered-fcm-token',
            'platform' => PushToken::PLATFORM_ANDROID,
        ]);

        Http::fake([
            'https://fcm.googleapis.com/*' => Http::response([
                'error' => [
                    'status' => 'NOT_FOUND',
                    'details' => [['errorCode' => 'UNREGISTERED']],
                ],
            ], 404),
        ]);

        $this->postReading(5.5)->assertCreated();

        $this->assertDatabaseMissing('push_tokens', ['token' => 'unregistered-fcm-token']);
        Http::assertSentCount(1);
    }

    public function test_push_failure_does_not_break_device_reading(): void
    {
        Http::fake(fn () => throw new ConnectionException('koneksi uji gagal'));

        $this->postReading(5.5)->assertCreated();

        $this->assertDatabaseCount('sensor_readings', 1);
        $this->assertDatabaseCount('alerts', 1);
    }

    public function test_push_logs_never_contain_tokens(): void
    {
        Event::fake([MessageLogged::class]);

        Http::fake([
            'https://fcm.googleapis.com/*' => Http::response([
                'error' => [
                    'status' => 'INTERNAL',
                    'details' => [['errorCode' => 'INTERNAL']],
                ],
            ], 500),
        ]);

        $this->postReading(5.5)->assertCreated();

        Event::assertDispatched(MessageLogged::class);

        Event::assertNotDispatched(MessageLogged::class, function (MessageLogged $event): bool {
            $logged = $event->message.' '.json_encode($event->context);

            return str_contains($logged, 'admin-fcm-token')
                || str_contains($logged, 'petugas-fcm-token');
        });
    }

    private function postReading(float $ph): TestResponse
    {
        return $this->withHeader('X-Device-Key', $this->deviceKey)
            ->postJson('/api/v1/device/readings', ['ph' => $ph]);
    }

    private function fakeSuccessfulPush(): void
    {
        Http::fake([
            'https://fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo-project/messages/1'], 200),
        ]);
    }

    private function createAlert(string $parameter, string $level): Alert
    {
        return Alert::create([
            'pond_id' => $this->pond->id,
            'parameter' => $parameter,
            'level' => $level,
            'direction' => Alert::DIRECTION_LOW,
            'value' => 5.5,
            'message' => 'Peringatan uji',
            'triggered_at' => now(),
        ]);
    }
}
