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

    public function test_push_client_reports_step_and_error_code_without_secrets(): void
    {
        $module = (string) file_get_contents(resource_path('js/web-push.js'));

        $this->assertStringContainsString('console.error', $module);
        $this->assertStringContainsString('Gagal (langkah:', $module);

        foreach (['requestPermission', 'loadSdk', 'serviceWorker', 'messaging', 'getToken', 'registerToken'] as $step) {
            $this->assertStringContainsString($step, $module, "Langkah {$step} harus dilaporkan");
        }

        // Petunjuk diagnosis untuk galat yang umum.
        $this->assertStringContainsString('SecurityError', $module);
        $this->assertStringContainsString('HTTPS atau localhost', $module);
        $this->assertStringContainsString('messaging/token-subscribe-failed', $module);

        // Pesan galat wajib diredaksi sebelum dicetak.
        $this->assertStringContainsString('[disembunyikan]', $module);
        $this->assertStringContainsString('redact(', $module);
        $this->assertStringNotContainsString('console.log', $module);
        $this->assertStringNotContainsString('console.error(token', $module);
        $this->assertStringNotContainsString('console.error(config.apiKey', $module);
    }

    public function test_push_client_uses_longer_registration_timeout_and_short_delete_timeout(): void
    {
        $module = (string) file_get_contents(resource_path('js/web-push.js'));

        $this->assertStringContainsString('REGISTER_TIMEOUT_MS = 20000', $module);
        $this->assertStringContainsString('DELETE_TIMEOUT_MS = 5000', $module);
        $this->assertStringContainsString('LOGOUT_TIMEOUT_MS = 1000', $module);
        $this->assertStringContainsString('SERVICE_WORKER_TIMEOUT_MS = 15000', $module);
        $this->assertStringContainsString('timeoutSignal(REGISTER_TIMEOUT_MS)', $module);
        $this->assertStringContainsString('keepalive: true', $module);
    }

    public function test_logout_deletes_token_without_blocking_the_form(): void
    {
        $module = (string) file_get_contents(resource_path('js/web-push.js'));
        $logoutStart = strpos($module, '[data-logout-form]');

        $this->assertNotFalse($logoutStart, 'Hook logout harus ada');

        $logout = substr($module, $logoutStart);

        // Tanpa penanda aktif, getToken tidak boleh dipanggil saat logout.
        $this->assertStringContainsString("readStorage(STORAGE_ACTIVE) !== '1'", $logout);
        $this->assertStringNotContainsString('resolveToken', $logout);
        // Form tidak ditahan: tanpa preventDefault dan tanpa await.
        $this->assertStringNotContainsString('preventDefault', $logout);
        $this->assertStringNotContainsString('await ', $logout);
        $this->assertStringContainsString('keepalive: true', $logout);
        $this->assertStringContainsString('timeoutSignal(LOGOUT_TIMEOUT_MS)', $logout);
    }
}
