<?php

namespace Tests\Feature\Api;

use App\Models\Pond;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PondCoordinateApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->petugas = User::factory()->create(['role' => User::ROLE_PETUGAS]);
    }

    // ----------------------------------------------------------------
    // Store: koordinat diterima, kosong diterima
    // ----------------------------------------------------------------

    public function test_admin_can_create_a_pond_with_coordinates(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/api/v1/admin/ponds', [
            'name' => 'Kolam Koordinat',
            'location' => 'Blok A1',
            'latitude' => -6.55,
            'longitude' => 107.45,
            'is_active' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Kolam Koordinat')
            ->assertJsonPath('data.latitude', -6.55)
            ->assertJsonPath('data.longitude', 107.45);

        $pond = Pond::where('name', 'Kolam Koordinat')->firstOrFail();
        $this->assertEqualsWithDelta(-6.55, $pond->latitude, 0.0000001);
        $this->assertEqualsWithDelta(107.45, $pond->longitude, 0.0000001);
    }

    public function test_admin_can_create_a_pond_without_coordinates(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/api/v1/admin/ponds', [
            'name' => 'Kolam Tanpa Koordinat',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null);
    }

    // ----------------------------------------------------------------
    // Validasi rentang, tipe, dan pasangan
    // ----------------------------------------------------------------

    public function test_coordinates_outside_the_allowed_range_are_rejected(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/api/v1/admin/ponds', [
            'name' => 'Kolam Luar Rentang',
            'latitude' => 90.5,
            'longitude' => -180.5,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude'])
            ->assertJsonPath('errors.latitude.0', 'Latitude harus berada di antara -90 dan 90.')
            ->assertJsonPath('errors.longitude.0', 'Longitude harus berada di antara -180 dan 180.');

        $this->assertDatabaseCount('ponds', 0);
    }

    public function test_non_numeric_coordinates_are_rejected(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/admin/ponds', [
            'name' => 'Kolam Teks',
            'latitude' => 'selatan',
            'longitude' => 'timur',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    public function test_only_latitude_is_rejected(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/admin/ponds', [
            'name' => 'Kolam Sebagian',
            'latitude' => -6.55,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude'])
            ->assertJsonPath('errors.longitude.0', 'Latitude dan longitude harus diisi bersama atau dikosongkan bersama.');
    }

    public function test_only_longitude_is_rejected(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/admin/ponds', [
            'name' => 'Kolam Sebagian',
            'longitude' => 107.45,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude'])
            ->assertJsonPath('errors.latitude.0', 'Latitude dan longitude harus diisi bersama atau dikosongkan bersama.');
    }

    // ----------------------------------------------------------------
    // Resource: daftar dan detail
    // ----------------------------------------------------------------

    public function test_pond_list_and_detail_expose_coordinates_to_petugas(): void
    {
        $pond = Pond::factory()->create([
            'latitude' => -6.55,
            'longitude' => 107.45,
        ]);
        $empty = Pond::factory()->create(['latitude' => null, 'longitude' => null]);

        $response = $this->actingAs($this->petugas)->getJson('/api/v1/ponds')->assertOk();
        $list = collect($response->json('data'))->keyBy('id');

        $this->assertEqualsWithDelta(-6.55, $list[$pond->id]['latitude'], 0.0000001);
        $this->assertEqualsWithDelta(107.45, $list[$pond->id]['longitude'], 0.0000001);
        $this->assertNull($list[$empty->id]['latitude']);
        $this->assertNull($list[$empty->id]['longitude']);

        $this->actingAs($this->petugas)->getJson("/api/v1/ponds/{$pond->id}")
            ->assertOk()
            ->assertJsonPath('data.latitude', -6.55)
            ->assertJsonPath('data.longitude', 107.45);
    }

    // ----------------------------------------------------------------
    // Otorisasi tulis dan update
    // ----------------------------------------------------------------

    public function test_petugas_cannot_change_pond_coordinates(): void
    {
        $pond = Pond::factory()->create(['latitude' => null, 'longitude' => null]);

        $this->actingAs($this->petugas)->putJson("/api/v1/admin/ponds/{$pond->id}", [
            'name' => $pond->name,
            'latitude' => -6.55,
            'longitude' => 107.45,
        ])->assertForbidden();

        $this->assertNull($pond->fresh()->latitude);
        $this->assertNull($pond->fresh()->longitude);
    }

    public function test_admin_can_update_coordinates(): void
    {
        $pond = Pond::factory()->create(['latitude' => null, 'longitude' => null]);

        $this->actingAs($this->admin)->patchJson("/api/v1/admin/ponds/{$pond->id}", [
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])->assertOk()
            ->assertJsonPath('data.latitude', -6.2)
            ->assertJsonPath('data.longitude', 106.8);

        $this->assertEqualsWithDelta(-6.2, $pond->fresh()->latitude, 0.0000001);
        $this->assertEqualsWithDelta(106.8, $pond->fresh()->longitude, 0.0000001);
    }

    public function test_admin_can_clear_both_coordinates(): void
    {
        $pond = Pond::factory()->create(['latitude' => -6.55, 'longitude' => 107.45]);

        $this->actingAs($this->admin)->patchJson("/api/v1/admin/ponds/{$pond->id}", [
            'latitude' => null,
            'longitude' => null,
        ])->assertOk()
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null);

        $this->assertNull($pond->fresh()->latitude);
        $this->assertNull($pond->fresh()->longitude);
    }

    public function test_admin_update_rejects_only_one_coordinate(): void
    {
        $pond = Pond::factory()->create(['latitude' => -6.55, 'longitude' => 107.45]);

        $this->actingAs($this->admin)->patchJson("/api/v1/admin/ponds/{$pond->id}", [
            'latitude' => -6.6,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);

        $this->assertEqualsWithDelta(-6.55, $pond->fresh()->latitude, 0.0000001);
    }
}
