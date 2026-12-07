<?php

namespace Tests\Feature\Api;

use App\Contracts\FcmAccessTokenProvider;
use App\Models\PushToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeFcmAccessTokenProvider;
use Tests\TestCase;

class AdminPushTestApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'push.enabled' => true,
            'push.project_id' => 'demo-project',
        ]);

        $this->app->instance(FcmAccessTokenProvider::class, new FakeFcmAccessTokenProvider);

        $this->admin = User::factory()->admin()->create();
        $this->petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);
    }

    public function test_petugas_cannot_send_a_test_push(): void
    {
        $this->actingAs($this->petugas)
            ->postJson('/api/v1/admin/push/test')
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
    }

    public function test_admin_test_push_only_targets_the_admins_own_tokens(): void
    {
        Http::fake([
            'https://fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo-project/messages/1'], 200),
        ]);

        PushToken::create([
            'user_id' => $this->admin->id,
            'token' => 'admin-fcm-token',
            'platform' => PushToken::PLATFORM_ANDROID,
        ]);

        PushToken::create([
            'user_id' => $this->petugas->id,
            'token' => 'petugas-fcm-token',
            'platform' => PushToken::PLATFORM_ANDROID,
        ]);

        $response = $this->actingAs($this->admin)->postJson('/api/v1/admin/push/test');

        $response->assertOk()
            ->assertJsonPath('sent', 1)
            ->assertJsonPath('failed', 0);

        $this->assertStringNotContainsString('admin-fcm-token', $response->getContent());
        $this->assertStringNotContainsString('petugas-fcm-token', $response->getContent());

        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $request): bool => $request['message']['token'] === 'admin-fcm-token'
            && $request->hasHeader('Authorization', 'Bearer fake-fcm-access-token'));
    }

    public function test_admin_test_push_reports_zero_when_disabled(): void
    {
        config(['push.enabled' => false]);
        Http::fake();

        PushToken::create([
            'user_id' => $this->admin->id,
            'token' => 'admin-fcm-token',
            'platform' => PushToken::PLATFORM_ANDROID,
        ]);

        $this->actingAs($this->admin)
            ->postJson('/api/v1/admin/push/test')
            ->assertOk()
            ->assertJsonPath('sent', 0)
            ->assertJsonPath('failed', 0);

        Http::assertNothingSent();
    }

    public function test_admin_test_push_reports_zero_without_tokens(): void
    {
        Http::fake();

        $this->actingAs($this->admin)
            ->postJson('/api/v1/admin/push/test')
            ->assertOk()
            ->assertJsonPath('sent', 0)
            ->assertJsonPath('failed', 0);

        Http::assertNothingSent();
    }
}
