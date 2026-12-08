<?php

namespace Tests\Feature\Api;

use App\Models\Device;
use App\Models\Pond;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthorizationCoverageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Pintu masuk yang memang tidak mungkin membawa token pengguna.
     *
     * @var array<int, string>
     */
    private const PUBLIC_ROUTES = [
        'POST api/v1/login',
        'POST api/v1/auth/google',
        'POST api/v1/device/readings',
        'POST api/v1/device/detections',
    ];

    public function test_every_v1_route_requires_authorization_except_declared_public_entries(): void
    {
        $checked = [];

        foreach ($this->v1Routes() as [$method, $uri]) {
            $key = $method.' '.$uri;

            if (in_array($key, self::PUBLIC_ROUTES, true)) {
                continue;
            }

            $response = $this->json($method, $this->pathWithDummyParameters($uri));

            $response->assertStatus(401, "Rute {$key} tidak menolak permintaan tanpa token.");
            $response->assertJsonStructure(['message', 'code']);
            $response->assertJsonPath('code', 'unauthenticated');

            $checked[] = $key;
        }

        $this->assertContains('GET api/v1/health', $checked);
        $this->assertNotEmpty($checked);
    }

    public function test_admin_and_user_management_routes_reject_petugas_and_allow_admin(): void
    {
        $petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $pond = Pond::create([
            'name' => 'Kolam Cakupan Otorisasi',
            'location' => 'Uji',
            'is_active' => true,
        ]);
        Device::create([
            'pond_id' => $pond->id,
            'name' => 'Perangkat Cakupan Otorisasi',
            'api_key_hash' => hash('sha256', Str::random(64)),
            'is_active' => true,
        ]);

        $routes = array_values(array_filter(
            $this->v1Routes(),
            fn (array $route): bool => str_starts_with($route[1], 'api/v1/admin/')
                || str_starts_with($route[1], 'api/v1/users'),
        ));

        $this->assertNotEmpty($routes);

        foreach ($routes as [$method, $uri]) {
            $path = $this->pathWithDummyParameters($uri);

            $this->actingAs($petugas)->json($method, $path)
                ->assertStatus(403, "Petugas seharusnya ditolak di {$method} {$uri}.")
                ->assertJsonPath('code', 'forbidden');
        }

        foreach ($routes as [$method, $uri]) {
            $path = $this->pathWithDummyParameters($uri);

            $adminStatus = $this->actingAs($admin)->json($method, $path)->getStatusCode();

            $this->assertNotContains(
                $adminStatus,
                [401, 403],
                "Admin seharusnya lolos otorisasi di {$method} {$uri}, tetapi mendapat HTTP {$adminStatus}."
            );
        }
    }

    public function test_declared_public_routes_keep_their_own_mechanisms(): void
    {
        User::factory()->create([
            'email' => 'public-entry@example.test',
            'password' => 'password123',
            'role' => User::ROLE_PETUGAS,
        ]);

        $this->postJson('/api/v1/login', [
            'email' => 'public-entry@example.test',
            'password' => 'password123',
        ])->assertOk()->assertJsonStructure(['token', 'user']);

        $this->postJson('/api/v1/auth/google', [])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error');

        $this->postJson('/api/v1/device/readings', ['ph' => 7.2])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $this->postJson('/api/v1/device/detections', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $pond = Pond::create([
            'name' => 'Kolam Otorisasi',
            'location' => 'Uji',
            'is_active' => true,
        ]);
        $key = Str::random(64);
        Device::create([
            'pond_id' => $pond->id,
            'name' => 'Perangkat Otorisasi',
            'api_key_hash' => hash('sha256', $key),
            'is_active' => true,
        ]);

        $this->withHeader('X-Device-Key', $key)
            ->postJson('/api/v1/device/readings', ['ph' => 7.2])
            ->assertCreated();
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function v1Routes(): array
    {
        $routes = [];

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if (! in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    continue;
                }

                $routes[] = [$method, $route->uri()];
            }
        }

        return $routes;
    }

    private function pathWithDummyParameters(string $uri): string
    {
        return '/'.preg_replace('/\{[^}]+\}/', '1', $uri);
    }
}
