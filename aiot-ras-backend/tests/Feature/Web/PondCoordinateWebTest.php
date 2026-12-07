<?php

namespace Tests\Feature\Web;

use App\Models\Pond;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PondCoordinateWebTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    private function petugas(): User
    {
        return User::factory()->create(['role' => User::ROLE_PETUGAS]);
    }

    private function mapUrl(float $latitude, float $longitude): string
    {
        $lat = rtrim(rtrim(number_format($latitude, 7, '.', ''), '0'), '.');
        $lon = rtrim(rtrim(number_format($longitude, 7, '.', ''), '0'), '.');

        return "https://www.openstreetmap.org/?mlat={$lat}&mlon={$lon}#map=17/{$lat}/{$lon}";
    }

    // ----------------------------------------------------------------
    // Formulir admin
    // ----------------------------------------------------------------

    public function test_create_form_shows_coordinate_fields_and_location_button(): void
    {
        $this->actingAs($this->admin)->get('/admin/ponds/create')
            ->assertOk()
            ->assertSee('name="latitude"', false)
            ->assertSee('name="longitude"', false)
            ->assertSee('Latitude')
            ->assertSee('Longitude')
            ->assertSee('Gunakan lokasi saya')
            ->assertSee('data-geo-locate', false)
            ->assertSee('data-geo-latitude', false)
            ->assertSee('data-geo-longitude', false)
            ->assertSee('data-geo-status', false);
    }

    public function test_edit_form_is_prefilled_with_existing_coordinates(): void
    {
        $pond = Pond::factory()->create(['latitude' => -6.55, 'longitude' => 107.45]);

        $this->actingAs($this->admin)->get("/admin/ponds/{$pond->id}/edit")
            ->assertOk()
            ->assertSee('value="-6.55"', false)
            ->assertSee('value="107.45"', false);
    }

    public function test_admin_can_create_a_pond_with_coordinates_via_web(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/ponds', [
            'name' => 'Kolam Web Koordinat',
            'location' => 'Blok F',
            'latitude' => '-6.55',
            'longitude' => '107.45',
            'is_active' => '1',
        ]);

        $response->assertRedirect('/admin/ponds');
        $response->assertSessionHas('success');

        $pond = Pond::where('name', 'Kolam Web Koordinat')->firstOrFail();
        $this->assertEqualsWithDelta(-6.55, $pond->latitude, 0.0000001);
        $this->assertEqualsWithDelta(107.45, $pond->longitude, 0.0000001);
    }

    public function test_web_validation_rejects_only_one_coordinate_with_indonesian_message(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/ponds', [
            'name' => 'Kolam Setengah Koordinat',
            'latitude' => '-6.55',
        ]);

        $response->assertSessionHasErrors([
            'longitude' => 'Latitude dan longitude harus diisi bersama atau dikosongkan bersama.',
        ]);
        $this->assertDatabaseCount('ponds', 0);
    }

    public function test_web_validation_rejects_out_of_range_coordinates(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/ponds', [
            'name' => 'Kolam Luar Rentang',
            'latitude' => '91',
            'longitude' => '181',
        ]);

        $response->assertSessionHasErrors([
            'latitude' => 'Latitude harus berada di antara -90 dan 90.',
            'longitude' => 'Longitude harus berada di antara -180 dan 180.',
        ]);
    }

    public function test_admin_can_clear_coordinates_from_the_edit_form(): void
    {
        $pond = Pond::factory()->create(['latitude' => -6.55, 'longitude' => 107.45]);

        $this->actingAs($this->admin)->put("/admin/ponds/{$pond->id}", [
            'name' => $pond->name,
            'location' => $pond->location,
            'latitude' => '',
            'longitude' => '',
            'is_active' => '1',
        ])->assertRedirect('/admin/ponds');

        $this->assertNull($pond->fresh()->latitude);
        $this->assertNull($pond->fresh()->longitude);
    }

    // ----------------------------------------------------------------
    // Daftar admin
    // ----------------------------------------------------------------

    public function test_admin_list_shows_coordinates_and_map_link_when_present(): void
    {
        Pond::factory()->create([
            'name' => 'Kolam Berkoordinat',
            'latitude' => -6.55,
            'longitude' => 107.45,
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/ponds');

        $response->assertOk()
            ->assertSee('-6.55, 107.45')
            ->assertSee('Buka di peta')
            ->assertSee($this->mapUrl(-6.55, 107.45))
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false);
    }

    public function test_admin_list_shows_placeholder_without_a_link(): void
    {
        Pond::factory()->create(['name' => 'Kolam Tanpa Koordinat']);

        $this->actingAs($this->admin)->get('/admin/ponds')
            ->assertOk()
            ->assertSee('Lokasi belum diatur')
            ->assertDontSee('Buka di peta');
    }

    // ----------------------------------------------------------------
    // Detail kolam
    // ----------------------------------------------------------------

    public function test_pond_detail_shows_coordinates_and_map_link_when_present(): void
    {
        $pond = Pond::factory()->create([
            'latitude' => -6.55,
            'longitude' => 107.45,
        ]);

        $this->actingAs($this->petugas())->get("/ponds/{$pond->id}")
            ->assertOk()
            ->assertSee('Koordinat: -6.55, 107.45')
            ->assertSee('Buka di peta')
            ->assertSee($this->mapUrl(-6.55, 107.45))
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false);
    }

    public function test_pond_detail_shows_placeholder_without_a_link(): void
    {
        $pond = Pond::factory()->create(['latitude' => null, 'longitude' => null]);

        $this->actingAs($this->petugas())->get("/ponds/{$pond->id}")
            ->assertOk()
            ->assertSee('Lokasi belum diatur')
            ->assertDontSee('Buka di peta');
    }

    // ----------------------------------------------------------------
    // Halaman publik tidak memuat koordinat kolam
    // ----------------------------------------------------------------

    public function test_welcome_page_does_not_expose_pond_coordinates(): void
    {
        Pond::factory()->create([
            'name' => 'Kolam Rahasia',
            'latitude' => 12.3456789,
            'longitude' => 98.7654321,
        ]);

        $response = $this->get('/');

        $response->assertOk()
            ->assertDontSee('12.3456789')
            ->assertDontSee('98.7654321')
            ->assertDontSee('openstreetmap.org/?mlat', false);
    }
}
