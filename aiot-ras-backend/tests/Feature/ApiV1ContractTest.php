<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Pond;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiV1ContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_v1_health_reports_ok_and_database_time_in_utc(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_PETUGAS]))
            ->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonStructure(['status', 'time'])
            ->assertJsonPath('status', 'ok');
    }

    public function test_legacy_routes_advertise_the_v1_successor(): void
    {
        $this->postJson('/api/login', [])->assertHeader('Deprecation', 'true')
            ->assertHeader('Link', '</api/v1/login>; rel=successor-version');
    }

    public function test_protected_v1_routes_return_the_standard_unauthenticated_error(): void
    {
        $paths = [
            ['POST', '/api/v1/logout'], ['GET', '/api/v1/me'],
            ['GET', '/api/v1/ponds'], ['GET', '/api/v1/ponds/1'],
            ['GET', '/api/v1/ponds/1/readings/latest'], ['GET', '/api/v1/ponds/1/readings'],
            ['GET', '/api/v1/ponds/1/readings/series'], ['GET', '/api/v1/ponds/1/summary'],
            ['GET', '/api/v1/ponds/1/forecast'],
            ['GET', '/api/v1/ponds/1/detections'],
            ['GET', '/api/v1/ponds/1/detections/latest'],
            ['GET', '/api/v1/ponds/1/detections/1/snapshot'],
            ['GET', '/api/v1/thresholds'], ['GET', '/api/v1/alerts'], ['PATCH', '/api/v1/alerts/1/read'],
            ['GET', '/api/v1/users'], ['POST', '/api/v1/users'], ['GET', '/api/v1/users/1'],
            ['PUT', '/api/v1/users/1'], ['PATCH', '/api/v1/users/1'], ['DELETE', '/api/v1/users/1'],
            ['GET', '/api/v1/admin/ponds'], ['POST', '/api/v1/admin/ponds'],
            ['GET', '/api/v1/admin/ponds/1'], ['PUT', '/api/v1/admin/ponds/1'],
            ['PATCH', '/api/v1/admin/ponds/1'], ['DELETE', '/api/v1/admin/ponds/1'],
            ['GET', '/api/v1/admin/devices'], ['POST', '/api/v1/admin/devices'],
            ['GET', '/api/v1/admin/devices/1'], ['PUT', '/api/v1/admin/devices/1'],
            ['PATCH', '/api/v1/admin/devices/1'], ['DELETE', '/api/v1/admin/devices/1'],
            ['POST', '/api/v1/admin/devices/1/rotate-key'], ['GET', '/api/v1/admin/thresholds'],
            ['POST', '/api/v1/admin/thresholds'], ['GET', '/api/v1/admin/thresholds/ph'],
            ['PUT', '/api/v1/admin/thresholds/ph'], ['PATCH', '/api/v1/admin/thresholds/ph'],
            ['DELETE', '/api/v1/admin/thresholds/ph'],
        ];

        foreach ($paths as [$method, $path]) {
            $response = $this->json($method, $path);
            $response->assertUnauthorized()->assertJson([
                'message' => 'Unauthenticated.',
                'code' => 'unauthenticated',
            ]);
        }
    }

    public function test_petugas_cannot_access_v1_admin_users(): void
    {
        $petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $this->actingAs($petugas)->getJson('/api/v1/users')
            ->assertForbidden()
            ->assertJson(['code' => 'forbidden']);
    }

    public function test_v1_login_validation_uses_the_standard_error_shape(): void
    {
        $this->postJson('/api/v1/login', ['email' => 'invalid', 'password' => ''])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors', 'code'])
            ->assertJsonPath('code', 'validation_error');
    }

    public function test_v1_login_returns_the_same_success_shape_as_legacy_login(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26T08:00:00Z'));

        try {
            User::factory()->create([
                'email' => 'contract@example.test',
                'password' => 'password123',
                'role' => User::ROLE_PETUGAS,
            ]);
            $payload = ['email' => 'contract@example.test', 'password' => 'password123'];

            $legacy = $this->postJson('/api/login', $payload);
            $versioned = $this->postJson('/api/v1/login', $payload);

            $legacy->assertOk()->assertJsonStructure(['token', 'user']);
            $versioned->assertOk()->assertJsonStructure(['token', 'user']);
            $this->assertSame($legacy->json('user'), $versioned->json('user'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_v1_ponds_success_json_matches_the_legacy_route(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_PETUGAS]);
        Pond::create(['name' => 'Kolam Kontrak', 'location' => 'Uji', 'is_active' => true]);

        $legacy = $this->actingAs($user)->getJson('/api/ponds');
        $versioned = $this->getJson('/api/v1/ponds');

        $legacy->assertOk();
        $versioned->assertOk();
        $this->assertSame($legacy->json(), $versioned->json());
    }

    public function test_login_is_throttled_with_a_standard_429_error(): void
    {
        RateLimiter::clear('127.0.0.1|contract-throttle@example.test');
        $payload = ['email' => 'contract-throttle@example.test', 'password' => 'incorrect'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/login', $payload)->assertUnauthorized();
        }

        $this->postJson('/api/v1/login', $payload)
            ->assertStatus(429)
            ->assertJson(['code' => 'throttled'])
            ->assertJsonStructure(['message', 'code']);
    }

    public function test_cors_preflight_allows_the_required_api_methods_and_headers(): void
    {
        foreach ([
            ['/api/v1/login', 'POST'],
            ['/api/v1/alerts/1/read', 'PATCH'],
            ['/api/v1/admin/ponds/1', 'DELETE'],
        ] as [$path, $method]) {
            $this->call('OPTIONS', $path, [], [], [], [
                'HTTP_ORIGIN' => 'http://localhost:5173',
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => $method,
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type,x-device-key,x-xsrf-token',
            ])
                ->assertNoContent()
                ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
                ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
        }
    }

    public function test_every_legacy_api_route_has_a_matching_v1_route(): void
    {
        $routes = collect(Route::getRoutes())->mapWithKeys(function ($route) {
            return [$route->uri().'|'.implode(',', $route->methods()) => true];
        });

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/') || str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            $versionedUri = 'api/v1/'.substr($uri, strlen('api/'));
            $versionedMethods = implode(',', $route->methods());
            $this->assertTrue($routes->has($versionedUri.'|'.$versionedMethods), "Rute {$uri} tidak memiliki pasangan {$versionedUri}.");

            $matchingRoute = collect(Route::getRoutes())->first(fn ($candidate) => $candidate->uri() === $versionedUri && implode(',', $candidate->methods()) === $versionedMethods
            );
            $this->assertNotNull($matchingRoute);
            $this->assertSame($route->getActionName(), $matchingRoute->getActionName());
            $this->assertSame(
                array_values(array_diff($route->gatherMiddleware(), ['api.deprecated'])),
                $matchingRoute->gatherMiddleware(),
                "Middleware rute {$uri} berbeda dari {$versionedUri}."
            );
        }
    }

    public function test_authenticated_api_requests_are_limited_per_user(): void
    {
        config(['aiot.rate_limits.api_per_minute' => 1]);
        $user = User::factory()->create(['role' => User::ROLE_PETUGAS]);

        $this->actingAs($user)->getJson('/api/v1/me')->assertOk();
        $this->getJson('/api/v1/me')
            ->assertStatus(429)
            ->assertJson(['code' => 'throttled']);
    }

    public function test_device_ingest_is_limited_per_device(): void
    {
        config(['aiot.rate_limits.device_per_minute' => 1]);
        $pond = Pond::create(['name' => 'Kolam Perangkat', 'location' => 'Uji', 'is_active' => true]);
        $key = Str::random(64);
        $device = Device::create([
            'pond_id' => $pond->id,
            'name' => 'Perangkat Uji',
            'api_key_hash' => hash('sha256', $key),
            'is_active' => true,
        ]);

        $this->withHeader('X-Device-Key', $key)->postJson('/api/v1/device/readings', ['ph' => 7.2])->assertCreated();
        $this->postJson('/api/v1/device/readings', ['ph' => 7.3])
            ->assertStatus(429)
            ->assertJson(['code' => 'throttled']);

        $this->assertSame($device->id, $device->fresh()->id);
    }

    public function test_production_api_server_errors_hide_exception_details(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        config(['app.debug' => false]);
        DB::shouldReceive('connection')->once()->andThrow(new \RuntimeException('private diagnostic marker'));

        $this->actingAs($admin)->getJson('/api/v1/health')
            ->assertStatus(500)
            ->assertJson([
                'message' => 'Terjadi kesalahan pada server.',
                'code' => 'server_error',
            ])
            ->assertDontSee('private diagnostic marker')
            ->assertDontSee('RuntimeException');
    }

    public function test_legacy_authentication_errors_keep_deprecation_headers_and_standard_code(): void
    {
        $this->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJson(['code' => 'unauthenticated'])
            ->assertHeader('Deprecation', 'true')
            ->assertHeader('Link', '</api/v1/me>; rel=successor-version');
    }

    public function test_api_not_found_errors_use_the_standard_shape(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_PETUGAS]))
            ->getJson('/api/v1/ponds/999999')
            ->assertNotFound()
            ->assertJson([
                'message' => 'Resource tidak ditemukan.',
                'code' => 'not_found',
            ]);
    }
}
