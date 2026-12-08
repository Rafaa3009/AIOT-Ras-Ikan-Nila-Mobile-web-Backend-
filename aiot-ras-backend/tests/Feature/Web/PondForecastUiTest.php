<?php

namespace Tests\Feature\Web;

use App\Models\Pond;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kartu "Prediksi AI" pada Detail Kolam (DESIGN.md bagian 6.7 dan 12).
 *
 * Pengujian ini hanya memeriksa markup dan berkas modul. Permintaan jaringan
 * ke /api/v1/ponds/{pond}/forecast tidak dijalankan di sini.
 */
class PondForecastUiTest extends TestCase
{
    use RefreshDatabase;

    private function petugas(): User
    {
        return User::factory()->create(['role' => User::ROLE_PETUGAS]);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_pond_detail_renders_forecast_card_for_petugas(): void
    {
        $pond = Pond::factory()->create();

        $response = $this->actingAs($this->petugas())->get("/ponds/{$pond->id}");

        $response->assertOk();
        $response->assertSee('data-forecast-card', false);
        $response->assertSee('Prediksi AI');
        $response->assertSee('/api/v1/ponds/'.$pond->id.'/forecast', false);
        $response->assertSee('data-forecast-refresh', false);
        $response->assertSee('Segarkan');
        $response->assertSee('perkiraan', false);
        $response->assertSee('bukan kepastian');
        $response->assertSee('Konfirmasi kondisi kolam secara langsung', false);
    }

    public function test_pond_detail_renders_forecast_card_for_admin(): void
    {
        $pond = Pond::factory()->create();

        $response = $this->actingAs($this->admin())->get("/ponds/{$pond->id}");

        $response->assertOk();
        $response->assertSee('data-forecast-card', false);
        $response->assertSee('Prediksi AI');
    }

    public function test_threshold_link_is_only_rendered_for_admin(): void
    {
        $pond = Pond::factory()->create();

        $admin = $this->actingAs($this->admin())->get("/ponds/{$pond->id}");
        $admin->assertSee('data-forecast-threshold-link', false);
        $admin->assertSee(route('web.admin.thresholds'), false);
        $admin->assertSee('Atur ambang batas');

        $petugas = $this->actingAs($this->petugas())->get("/ponds/{$pond->id}");
        $petugas->assertDontSee('data-forecast-threshold-link', false);
        $petugas->assertDontSee(route('web.admin.thresholds'), false);
        $petugas->assertSee('Ambang batas belum diatur');
    }

    public function test_forecast_card_has_accessible_structure_and_states(): void
    {
        $pond = Pond::factory()->create();

        $response = $this->actingAs($this->petugas())->get("/ponds/{$pond->id}");

        $response->assertOk();
        // Judul dan wilayah hasil.
        $response->assertSee('aria-labelledby="forecast-title"', false);
        $response->assertSee('<h3 id="forecast-title"', false);
        $response->assertSee('role="status"', false);
        $response->assertSee('aria-live="polite"', false);

        // Tombol tampilan grafik/tabel dan segarkan tanpa memuat ulang halaman.
        $response->assertSee('data-forecast-view="chart"', false);
        $response->assertSee('data-forecast-view="table"', false);
        $response->assertSee('aria-pressed="true"', false);
        $response->assertSee('type="button" data-forecast-refresh', false);

        // Status memuat, galat + coba lagi, dan data tidak cukup.
        $response->assertSee('Memuat prediksi', false);
        $response->assertSee('data-forecast-error', false);
        $response->assertSee('Coba lagi');
        $response->assertSee('data-forecast-retry', false);
        $response->assertSee('data-forecast-empty', false);
        $response->assertSee('Data belum cukup');

        // Tabel alternatif yang dapat ditumpuk di layar sempit.
        $response->assertSee('data-forecast-table-view', false);
        $response->assertSee('table-stack', false);
        $response->assertSee('Tabel perkiraan nilai parameter', false);
        $response->assertSee('Batas bawah');
        $response->assertSee('Batas atas');
    }

    public function test_forecast_status_chips_use_icon_and_word(): void
    {
        $pond = Pond::factory()->create();

        $response = $this->actingAs($this->petugas())->get("/ponds/{$pond->id}");

        $response->assertOk();
        $response->assertSee('data-forecast-chip="ok"', false);
        $response->assertSee('data-forecast-chip="info"', false);
        $response->assertSee('data-forecast-chip="warning"', false);
        $response->assertSee('data-forecast-chip="danger"', false);
        $response->assertSee('data-forecast-chip="data_tidak_cukup"', false);
        $response->assertSee('data-forecast-chip="ambang_belum_diatur"', false);

        $response->assertSee('Prediksi tersedia');
        $response->assertSee('Info');
        $response->assertSee('Waspada');
        $response->assertSee('Bahaya');
        $response->assertSee('Data belum cukup');
        $response->assertSee('Ambang belum diatur');
        $response->assertSee('<svg', false);
    }

    public function test_forecast_trend_and_anomaly_templates_use_icon_and_word(): void
    {
        $pond = Pond::factory()->create();

        $response = $this->actingAs($this->petugas())->get("/ponds/{$pond->id}");

        $response->assertOk();
        $response->assertSee('data-forecast-trend="up"', false);
        $response->assertSee('data-forecast-trend="down"', false);
        $response->assertSee('data-forecast-trend="stable"', false);
        $response->assertSee('Naik');
        $response->assertSee('Turun');
        $response->assertSee('Stabil');
        $response->assertSee('data-forecast-anomaly', false);
        $response->assertSee('Anomali');
    }

    public function test_forecast_card_is_only_rendered_on_pond_detail(): void
    {
        $user = $this->petugas();

        foreach (['/dashboard', '/history', '/alerts', '/ponds'] as $page) {
            $this->actingAs($user)->get($page)
                ->assertOk()
                ->assertDontSee('data-forecast-card', false)
                ->assertDontSee('Prediksi AI');
        }
    }

    public function test_forecast_module_is_loaded_lazily_and_only_when_card_exists(): void
    {
        $app = (string) file_get_contents(resource_path('js/app.js'));
        $module = (string) file_get_contents(resource_path('js/forecast-card.js'));

        $this->assertStringContainsString("document.querySelector('[data-forecast-card]')", $app);
        $this->assertStringContainsString("import('./forecast-card')", $app);

        // Keadaan yang wajib ditangani modul.
        $this->assertStringContainsString('if (this.loading) return;', $module);
        $this->assertStringContainsString('response.status === 401', $module);
        $this->assertStringContainsString("window.location.assign('/login')", $module);
        $this->assertStringContainsString('this.messageForStatus(response.status)', $module);
        $this->assertStringContainsString('data_tidak_cukup', $module);
        $this->assertStringContainsString('ambang_belum_diatur', $module);
        $this->assertStringContainsString('MAX_RECOMMENDATIONS = 3', $module);
        $this->assertStringContainsString('aria-busy', $module);
        $this->assertStringContainsString('Perkiraan', $module);
        $this->assertStringContainsString('credentials: \'same-origin\'', $module);

        // Hasil dari server disisipkan sebagai teks, bukan HTML mentah.
        $this->assertStringNotContainsString('innerHTML', $module);
    }

    public function test_forecast_module_uses_design_tokens_without_hardcoded_colors(): void
    {
        $module = (string) file_get_contents(resource_path('js/forecast-card.js'));

        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $module);
        $this->assertStringContainsString('var(--primary)', $module);
        $this->assertStringContainsString('var(--chart-normal-band)', $module);
    }
}
