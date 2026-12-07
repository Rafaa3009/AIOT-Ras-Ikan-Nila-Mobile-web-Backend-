<?php

namespace Tests\Feature\Web;

use Tests\TestCase;

class FirebaseMessagingServiceWorkerTest extends TestCase
{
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

    public function test_service_worker_is_served_from_root_with_javascript_content_type(): void
    {
        $this->enableWebPush();

        $response = $this->get('/firebase-messaging-sw.js');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/javascript; charset=utf-8');
        $response->assertHeader('Service-Worker-Allowed', '/');

        $body = (string) $response->getContent();

        $this->assertStringContainsString("importScripts('/vendor/firebase/firebase-app-compat.js'", $body);
        $this->assertStringContainsString("'/vendor/firebase/firebase-messaging-compat.js'", $body);
        $this->assertStringContainsString('firebase.initializeApp', $body);
        $this->assertStringContainsString('demo-api-key', $body);
        $this->assertStringContainsString('demo-vapid-key', $body);
        $this->assertStringContainsString('notificationclick', $body);
        $this->assertStringContainsString('onBackgroundMessage', $body);
    }

    public function test_service_worker_never_exposes_server_credentials(): void
    {
        $this->enableWebPush([
            'push.credentials_path' => 'C:/rahasia/akun-layanan.json',
        ]);

        $body = (string) $this->get('/firebase-messaging-sw.js')->getContent();

        $this->assertStringNotContainsString('private_key', $body);
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', $body);
        $this->assertStringNotContainsString('client_email', $body);
        $this->assertStringNotContainsString('akun-layanan.json', $body);
        $this->assertStringNotContainsString('credentials', $body);
    }

    public function test_service_worker_is_not_served_when_push_is_disabled(): void
    {
        $this->enableWebPush(['push.enabled' => false]);

        $this->get('/firebase-messaging-sw.js')->assertNotFound();
    }

    public function test_service_worker_is_not_served_when_web_configuration_is_incomplete(): void
    {
        $this->enableWebPush(['push.web.vapid_key' => '']);

        $this->get('/firebase-messaging-sw.js')->assertNotFound();
    }
}
