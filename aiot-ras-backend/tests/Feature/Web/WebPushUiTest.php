<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebPushUiTest extends TestCase
{
    use RefreshDatabase;

    private function enableWebPush(array $overrides = []): void
    {
        config(array_merge([
            'push.enabled' => true,
            'push.project_id' => 'demo-project',
            'push.web.api_key' => 'demo-api-key',
            'push.web.project_id' => 'demo-project',
            'push.web.messaging_sender_id' => '1234567890',
            'push.web.app_id' => '1:1234567890:web:abcdef',
            'push.web.vapid_key' => 'demo-vapid-key',
        ], $overrides));
    }

    public function test_notification_control_is_rendered_when_web_push_is_configured(): void
    {
        $this->enableWebPush();
        $petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $response = $this->actingAs($petugas)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('data-web-push', false);
        $response->assertSee('data-web-push-toggle', false);
        $response->assertSee('Aktifkan notifikasi');
        $response->assertSee('Notifikasi browser belum aktif.');
        $response->assertSee('aria-pressed="false"', false);
        $response->assertSee('min-h-11', false);
        $response->assertSee('/firebase-messaging-sw.js', false);
        $response->assertSee('demo-vapid-key');
        $response->assertSee('/api/v1/push-tokens', false);
    }

    public function test_notification_control_is_hidden_when_push_is_disabled(): void
    {
        $this->enableWebPush(['push.enabled' => false]);
        $petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $response = $this->actingAs($petugas)->get('/dashboard');

        $response->assertOk();
        $response->assertDontSee('data-web-push', false);
        $response->assertDontSee('Aktifkan notifikasi');
    }

    public function test_notification_control_is_hidden_when_web_configuration_is_incomplete(): void
    {
        $this->enableWebPush(['push.web.app_id' => '']);
        $petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $response = $this->actingAs($petugas)->get('/dashboard');

        $response->assertOk();
        $response->assertDontSee('data-web-push', false);
        $response->assertDontSee('Aktifkan notifikasi');
    }

    public function test_rendered_client_config_contains_no_server_credentials(): void
    {
        $this->enableWebPush([
            'push.credentials_path' => 'C:/rahasia/akun-layanan.json',
        ]);
        $petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $content = (string) $this->actingAs($petugas)->get('/dashboard')->getContent();

        $this->assertStringNotContainsString('akun-layanan.json', $content);
        $this->assertStringNotContainsString('credentials_path', $content);
        $this->assertStringNotContainsString('private_key', $content);
    }

    public function test_login_and_welcome_pages_do_not_load_the_push_client(): void
    {
        $this->enableWebPush();

        foreach (['/login', '/'] as $page) {
            $content = (string) $this->get($page)->getContent();

            $this->assertStringNotContainsString('data-web-push', $content);
            $this->assertStringNotContainsString('firebase-messaging-sw.js', $content);
            $this->assertStringNotContainsString('demo-vapid-key', $content);
        }
    }

    public function test_push_module_is_loaded_only_when_the_control_exists(): void
    {
        $app = (string) file_get_contents(resource_path('js/app.js'));
        $module = (string) file_get_contents(resource_path('js/web-push.js'));

        $this->assertStringContainsString("document.querySelector('[data-web-push]')", $app);
        $this->assertStringContainsString("import('./web-push')", $app);
        $this->assertStringContainsString('Notification.requestPermission', $module);
        $this->assertStringContainsString('platform: \'web\'', $module);
        $this->assertStringContainsString("method: 'DELETE'", $module);
        $this->assertStringContainsString('[data-logout-form]', $module);
    }
}
