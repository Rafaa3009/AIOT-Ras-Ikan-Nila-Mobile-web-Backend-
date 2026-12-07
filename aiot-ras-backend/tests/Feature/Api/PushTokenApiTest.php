<?php

namespace Tests\Feature\Api;

use App\Models\PushToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PushTokenApiTest extends TestCase
{
    use RefreshDatabase;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);
    }

    public function test_push_token_routes_reject_guests(): void
    {
        $this->postJson('/api/v1/push-tokens', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $this->deleteJson('/api/v1/push-tokens', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_petugas_can_register_a_push_token(): void
    {
        $plainToken = 'fcm-token-petugas-0001';

        $response = $this->actingAs($this->petugas)->postJson('/api/v1/push-tokens', [
            'token' => $plainToken,
            'platform' => PushToken::PLATFORM_ANDROID,
            'device_label' => 'Ponsel Petugas',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.platform', PushToken::PLATFORM_ANDROID)
            ->assertJsonPath('data.device_label', 'Ponsel Petugas');

        $this->assertStringNotContainsString($plainToken, $response->getContent());

        $this->assertDatabaseHas('push_tokens', [
            'user_id' => $this->petugas->id,
            'token' => $plainToken,
            'platform' => PushToken::PLATFORM_ANDROID,
            'device_label' => 'Ponsel Petugas',
        ]);

        $this->assertNotNull(PushToken::where('token', $plainToken)->firstOrFail()->last_used_at);
    }

    public function test_web_platform_token_can_be_registered(): void
    {
        $this->actingAs($this->petugas)->postJson('/api/v1/push-tokens', [
            'token' => 'fcm-token-web-0001',
            'platform' => PushToken::PLATFORM_WEB,
            'device_label' => 'Peramban web',
        ])->assertCreated()
            ->assertJsonPath('data.platform', PushToken::PLATFORM_WEB)
            ->assertJsonPath('data.device_label', 'Peramban web');

        $this->assertDatabaseHas('push_tokens', [
            'user_id' => $this->petugas->id,
            'token' => 'fcm-token-web-0001',
            'platform' => PushToken::PLATFORM_WEB,
        ]);
    }

    public function test_web_platform_token_can_be_deleted(): void
    {
        PushToken::create([
            'user_id' => $this->petugas->id,
            'token' => 'fcm-token-web-hapus',
            'platform' => PushToken::PLATFORM_WEB,
        ]);

        $this->actingAs($this->petugas)
            ->deleteJson('/api/v1/push-tokens', ['token' => 'fcm-token-web-hapus'])
            ->assertOk();

        $this->assertDatabaseMissing('push_tokens', ['token' => 'fcm-token-web-hapus']);
    }

    public function test_registering_the_same_token_updates_the_existing_row(): void
    {
        $this->actingAs($this->petugas)->postJson('/api/v1/push-tokens', [
            'token' => 'fcm-token-upsert',
            'platform' => PushToken::PLATFORM_ANDROID,
            'device_label' => 'Ponsel Lama',
        ])->assertCreated();

        $this->actingAs($this->petugas)->postJson('/api/v1/push-tokens', [
            'token' => 'fcm-token-upsert',
            'platform' => PushToken::PLATFORM_IOS,
            'device_label' => 'Ponsel Baru',
        ])->assertOk();

        $this->assertDatabaseCount('push_tokens', 1);
        $this->assertDatabaseHas('push_tokens', [
            'user_id' => $this->petugas->id,
            'token' => 'fcm-token-upsert',
            'platform' => PushToken::PLATFORM_IOS,
            'device_label' => 'Ponsel Baru',
        ]);
    }

    public function test_token_owned_by_another_user_is_moved_to_the_current_user(): void
    {
        $otherUser = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        PushToken::create([
            'user_id' => $otherUser->id,
            'token' => 'fcm-token-pindah-pemilik',
            'platform' => PushToken::PLATFORM_ANDROID,
            'device_label' => 'Ponsel Lama',
        ]);

        $this->actingAs($this->petugas)->postJson('/api/v1/push-tokens', [
            'token' => 'fcm-token-pindah-pemilik',
            'platform' => PushToken::PLATFORM_WEB,
            'device_label' => 'Peramban Baru',
        ])->assertOk();

        $this->assertDatabaseCount('push_tokens', 1);
        $this->assertDatabaseHas('push_tokens', [
            'user_id' => $this->petugas->id,
            'token' => 'fcm-token-pindah-pemilik',
            'platform' => PushToken::PLATFORM_WEB,
        ]);
    }

    public function test_registration_validates_token_platform_and_label(): void
    {
        $response = $this->actingAs($this->petugas)->postJson('/api/v1/push-tokens', [
            'token' => str_repeat('a', 513),
            'platform' => 'windows',
            'device_label' => str_repeat('b', 101),
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonValidationErrors(['token', 'platform', 'device_label']);
    }

    public function test_delete_only_removes_tokens_owned_by_the_current_user(): void
    {
        $otherUser = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        PushToken::create([
            'user_id' => $this->petugas->id,
            'token' => 'fcm-token-milik-sendiri',
            'platform' => PushToken::PLATFORM_ANDROID,
        ]);

        PushToken::create([
            'user_id' => $otherUser->id,
            'token' => 'fcm-token-milik-orang-lain',
            'platform' => PushToken::PLATFORM_ANDROID,
        ]);

        $this->actingAs($this->petugas)
            ->deleteJson('/api/v1/push-tokens', ['token' => 'fcm-token-milik-orang-lain'])
            ->assertOk();

        $this->assertDatabaseHas('push_tokens', ['token' => 'fcm-token-milik-orang-lain']);

        $this->actingAs($this->petugas)
            ->deleteJson('/api/v1/push-tokens', ['token' => 'fcm-token-milik-sendiri'])
            ->assertOk();

        $this->assertDatabaseMissing('push_tokens', ['token' => 'fcm-token-milik-sendiri']);
    }

    public function test_delete_requires_a_token(): void
    {
        $this->actingAs($this->petugas)
            ->deleteJson('/api/v1/push-tokens', [])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonValidationErrors(['token']);
    }
}
