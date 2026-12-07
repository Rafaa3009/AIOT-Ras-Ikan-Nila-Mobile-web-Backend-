<?php

namespace Tests\Feature\Web;

use Tests\TestCase;

/**
 * Mengunci perbaikan "Service messaging is not available": hanya boleh ada
 * SATU registry @firebase/app di proyek, sehingga initializeApp() dan
 * getMessaging() memakai container yang sama.
 */
class FirebaseWebSdkPinTest extends TestCase
{
    private function packageJson(): array
    {
        return json_decode((string) file_get_contents(base_path('package.json')), true);
    }

    private function packageLock(): array
    {
        return json_decode((string) file_get_contents(base_path('package-lock.json')), true);
    }

    public function test_firebase_is_pinned_and_app_packages_are_overridden(): void
    {
        $package = $this->packageJson();

        $this->assertSame('12.19.0', $package['dependencies']['firebase'], 'firebase harus dipin tanpa ^');
        $this->assertSame('0.16.2', $package['overrides']['@firebase/app']);
        $this->assertSame('0.5.18', $package['overrides']['@firebase/app-compat']);
    }

    public function test_lockfile_contains_a_single_firebase_app_and_app_compat(): void
    {
        $packages = $this->packageLock()['packages'];

        $this->assertSame('0.16.2', $packages['node_modules/@firebase/app']['version']);
        $this->assertSame('0.5.18', $packages['node_modules/@firebase/app-compat']['version']);

        // Tidak boleh ada salinan bersarang yang membuat registry kedua.
        foreach (array_keys($packages) as $path) {
            $this->assertStringNotContainsString(
                'node_modules/firebase/node_modules/@firebase/app',
                $path,
                'Salinan @firebase/app bersarang akan memecah registry Firebase'
            );
            $this->assertStringNotContainsString(
                'node_modules/firebase/node_modules/@firebase/app-compat',
                $path,
                'Salinan @firebase/app-compat bersarang akan memecah registry Firebase'
            );
        }
    }

    public function test_vite_dedupes_the_firebase_registry_packages(): void
    {
        $config = (string) file_get_contents(base_path('vite.config.js'));

        $this->assertStringContainsString('resolve:', $config);
        $this->assertStringContainsString('dedupe:', $config);

        foreach (['@firebase/app', '@firebase/component', '@firebase/util'] as $package) {
            $this->assertStringContainsString("'{$package}'", $config, "resolve.dedupe harus memuat {$package}");
        }
    }

    public function test_web_push_client_uses_modular_messaging_and_the_same_app_instance(): void
    {
        $module = (string) file_get_contents(resource_path('js/web-push.js'));

        $this->assertStringContainsString("import('firebase/messaging')", $module);
        $this->assertStringNotContainsString('firebase/messaging/sw', $module);
        $this->assertStringContainsString("import('firebase/app')", $module);
        $this->assertStringContainsString('getMessaging(sdk.app', $module);
        $this->assertStringContainsString('serviceWorkerRegistration: sw', $module);
    }

    public function test_compat_vendor_copy_guards_a_matching_sdk_version(): void
    {
        $script = (string) file_get_contents(base_path('scripts/copy-firebase-vendor.mjs'));

        $this->assertStringContainsString('firebase-app-compat.js', $script);
        $this->assertStringContainsString('firebase-messaging-compat.js', $script);
        $this->assertStringContainsString('@firebase/app-compat', $script);
        $this->assertStringContainsString('@firebase/messaging-compat', $script);
        $this->assertStringContainsString('SDK compat tidak konsisten', $script);
        $this->assertStringContainsString('public/vendor/firebase', $script);
    }

    public function test_service_worker_keeps_using_the_local_compat_sdk(): void
    {
        $script = (string) file_get_contents(resource_path('views/web/firebase-messaging-sw.blade.php'));

        $this->assertStringContainsString("'/vendor/firebase/firebase-app-compat.js'", $script);
        $this->assertStringContainsString("'/vendor/firebase/firebase-messaging-compat.js'", $script);
        $this->assertStringContainsString('firebase.initializeApp(', $script);
        $this->assertStringContainsString('firebase.messaging()', $script);
        $this->assertStringNotContainsString('https://', $script);
    }
}
