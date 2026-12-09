<?php

namespace Tests\Feature\Web;

use App\Models\Alert;
use App\Models\Pond;
use App\Models\User;
use App\Support\FishHealthCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Bagian web AI-4 "Deteksi kamera".
 *
 * Tes ini hanya memeriksa markup, payload JSON, dan berkas modul. Permintaan
 * jaringan dari peramban (fetch snapshot, paginasi, dialog) tidak dijalankan.
 */
class DetectionWebUiTest extends TestCase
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

    private function detectionAlert(Pond $pond, array $attributes = []): Alert
    {
        return Alert::factory()->create(array_merge([
            'pond_id' => $pond->id,
            'type' => Alert::TYPE_DETECTION,
            'parameter' => 'deteksi',
            'direction' => 'high',
            'detection_label' => 'ikan_mati',
            'detection_count' => 3,
            'detection_last_seen_at' => '2026-12-09 01:30:00',
            'level' => Alert::LEVEL_DANGER,
            'value' => 3,
            'message' => 'Terdeteksi Ikan Mati (3 ikan).',
            'triggered_at' => '2026-12-09 01:30:00',
            'read_at' => null,
            'resolved_at' => null,
        ], $attributes));
    }

    public function test_pond_detail_renders_detection_card_for_petugas_and_admin(): void
    {
        $pond = Pond::factory()->create();

        foreach ([$this->petugas(), $this->admin()] as $user) {
            $response = $this->actingAs($user)->get("/ponds/{$pond->id}");

            $response->assertOk();
            $response->assertSee('data-detection-card', false);
            $response->assertSee('Deteksi kamera');
            $response->assertSee('/api/v1/ponds/'.$pond->id.'/detections/latest', false);
            $response->assertSee('/api/v1/ponds/'.$pond->id.'/detections"', false);
        }
    }

    public function test_detection_card_has_accessible_structure_and_states(): void
    {
        $pond = Pond::factory()->create();

        $response = $this->actingAs($this->petugas())->get("/ponds/{$pond->id}");

        $response->assertOk();

        // Wilayah kartu dan judul.
        $response->assertSee('aria-labelledby="detection-title"', false);
        $response->assertSee('<h3 id="detection-title"', false);
        $response->assertSee('role="status"', false);
        $response->assertSee('aria-live="polite"', false);

        // Tombol segarkan tanpa memuat ulang halaman.
        $response->assertSee('data-detection-refresh', false);
        $response->assertSee('Segarkan');

        // Keadaan memuat, kosong, dan galat dengan tombol coba lagi.
        $response->assertSee('data-detection-loading', false);
        $response->assertSee('Memuat deteksi', false);
        $response->assertSee('data-detection-empty', false);
        $response->assertSee('Belum ada deteksi kamera');
        $response->assertSee('data-detection-error', false);
        $response->assertSee('data-detection-retry', false);
        $response->assertSee('Coba lagi');

        // Riwayat berupa tabel yang dapat ditumpuk di layar sempit.
        $response->assertSee('data-detection-history-body', false);
        $response->assertSee('table-stack', false);
        $response->assertSee('Riwayat deteksi kamera kolam ini', false);
        $response->assertSee('data-detection-prev', false);
        $response->assertSee('data-detection-next', false);

        // Dialog snapshot: peran, label, tombol tutup, dan latar.
        $response->assertSee('data-detection-dialog', false);
        $response->assertSee('role="dialog"', false);
        $response->assertSee('aria-modal="true"', false);
        $response->assertSee('aria-labelledby="detection-dialog-title"', false);
        $response->assertSee('data-detection-dialog-close', false);
        $response->assertSee('Tutup pratinjau snapshot', false);
        $response->assertSee('app-scrim', false);

        // Penafian wajib selalu terlihat.
        $response->assertSee('Hasil deteksi adalah dugaan awal, bukan diagnosis.');
        $response->assertSee('Konfirmasi kondisi ikan secara langsung kepada petugas atau ahli', false);
    }

    public function test_detection_card_uses_catalog_labels_chips_and_icon_word_templates(): void
    {
        $pond = Pond::factory()->create();

        $response = $this->actingAs($this->petugas())->get("/ponds/{$pond->id}");

        $response->assertOk();

        // Semua label katalog menjadi pilihan filter.
        foreach (FishHealthCatalog::all() as $key => $label) {
            $response->assertSee('value="'.$key.'"', false);
            $response->assertSee($label['name']);
        }

        // Templat chip memakai token status resmi (ikon + kata).
        $response->assertSee('data-detection-chip="info"', false);
        $response->assertSee('data-detection-chip="waspada"', false);
        $response->assertSee('data-detection-chip="bahaya"', false);
        $response->assertSee('data-detection-mode="kolam"', false);
        $response->assertSee('data-detection-mode="sampel"', false);
        $response->assertSee('Waspada');
        $response->assertSee('Bahaya');
        $response->assertSee('Info');
    }

    public function test_detection_card_is_only_rendered_on_pond_detail(): void
    {
        $user = $this->petugas();

        foreach (['/dashboard', '/history', '/alerts', '/ponds'] as $page) {
            $this->actingAs($user)->get($page)
                ->assertOk()
                ->assertDontSee('data-detection-card', false);
        }
    }

    public function test_alerts_page_shows_detection_alert_with_label_count_and_last_seen(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00:00'));
        $pond = Pond::factory()->create(['name' => 'Kolam Deteksi']);
        $this->detectionAlert($pond);

        $response = $this->actingAs($this->petugas())->get('/alerts');

        Carbon::setTestNow();

        $response->assertOk();
        $response->assertSee('Deteksi kamera');
        $response->assertSee('Ikan Mati');
        $response->assertSee('Bahaya');
        $response->assertSee('Jumlah');
        $response->assertSee('Terakhir terlihat');
        $response->assertSee('09/12/2026 08:30 WIB');
        $response->assertSee('Lihat Detail Kolam');
        $response->assertSee('/ponds/'.$pond->id, false);
    }

    public function test_alerts_page_keeps_sensor_alert_display_unchanged(): void
    {
        $pond = Pond::factory()->create();
        Alert::factory()->create([
            'pond_id' => $pond->id,
            'type' => Alert::TYPE_SENSOR,
            'parameter' => 'ph',
            'level' => Alert::LEVEL_WARNING,
            'message' => 'pH terlalu rendah (5.00)',
        ]);

        $response = $this->actingAs($this->petugas())->get('/alerts');

        $response->assertOk();
        $response->assertSee('pH terlalu rendah (5.00)');
        $response->assertSee('Dipicu:');
    }

    public function test_alerts_page_escapes_markup_in_message_and_pond_name(): void
    {
        $pond = Pond::factory()->create([
            'name' => '<img src=x onerror=alert(1)>',
        ]);
        Alert::factory()->create([
            'pond_id' => $pond->id,
            'type' => Alert::TYPE_SENSOR,
            'parameter' => 'ph',
            'level' => Alert::LEVEL_WARNING,
            'message' => '<script>alert(1)</script>',
        ]);

        $response = $this->actingAs($this->petugas())->get('/alerts');

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_recent_alert_endpoint_adds_detection_fields_without_changing_sensor_alerts(): void
    {
        $pond = Pond::factory()->create(['name' => 'Kolam Lonceng']);
        $this->detectionAlert($pond);
        Alert::factory()->create([
            'pond_id' => $pond->id,
            'type' => Alert::TYPE_SENSOR,
            'parameter' => 'ph',
            'level' => Alert::LEVEL_WARNING,
            'message' => 'Suhu terlalu tinggi (36.20)',
            'triggered_at' => '2026-12-08 01:00:00',
        ]);

        $response = $this->actingAs($this->petugas())->getJson('/api/v1/alerts/recent');

        $response->assertOk();
        $response->assertJsonPath('alerts.0.type', Alert::TYPE_DETECTION);
        $response->assertJsonPath('alerts.0.detection_label_name', 'Ikan Mati');
        $response->assertJsonPath('alerts.0.detection_count', 3);
        $response->assertJsonPath('alerts.0.detection_last_seen_time', '08:30');
        $response->assertJsonPath('alerts.1.type', Alert::TYPE_SENSOR);
        $response->assertJsonPath('alerts.1.detection_label_name', null);
        $response->assertJsonPath('alerts.1.detection_count', null);
    }

    public function test_dashboard_counts_detection_alert_as_active_alert_on_pond_card(): void
    {
        $pond = Pond::factory()->create();
        $this->detectionAlert($pond);

        $response = $this->actingAs($this->petugas())->get('/dashboard');

        $response->assertOk();
        $response->assertSee('1 peringatan');
    }

    public function test_detection_module_is_loaded_lazily_and_only_when_card_exists(): void
    {
        $app = (string) file_get_contents(resource_path('js/app.js'));
        $module = (string) file_get_contents(resource_path('js/detection-card.js'));

        $this->assertStringContainsString("document.querySelector('[data-detection-card]')", $app);
        $this->assertStringContainsString("import('./detection-card')", $app);

        // Keadaan wajib: memuat, sesi berakhir, galat kode, dan coba lagi.
        $this->assertStringContainsString('if (this.loading) return;', $module);
        $this->assertStringContainsString('response.status === 401', $module);
        $this->assertStringContainsString("window.location.assign('/login')", $module);
        $this->assertStringContainsString('status === 403', $module);
        $this->assertStringContainsString('status === 404', $module);
        $this->assertStringContainsString('status >= 500', $module);
        $this->assertStringContainsString('Coba lagi', $module);
        $this->assertStringContainsString('aria-busy', $module);

        // Riwayat 10 per halaman dan rekomendasi maksimal 3.
        $this->assertStringContainsString('PER_PAGE = 10', $module);
        $this->assertStringContainsString('MAX_RECOMMENDATIONS = 3', $module);

        // Label tak dikenal tidak diberi tingkat peringatan.
        $this->assertStringContainsString('data.known === false', $module);
        $this->assertStringContainsString('Tidak dikenal', $module);

        // Snapshot privat diambil lewat fetch sesi + blob URL, lalu dilepas.
        $this->assertStringContainsString("credentials: 'same-origin'", $module);
        $this->assertStringContainsString('response.blob()', $module);
        $this->assertStringContainsString('URL.createObjectURL', $module);
        $this->assertStringContainsString('URL.revokeObjectURL', $module);
        $this->assertStringContainsString('IntersectionObserver', $module);
        $this->assertStringNotContainsString('localStorage', $module);

        // Hasil server disisipkan sebagai teks, bukan HTML mentah.
        $this->assertStringNotContainsString('innerHTML', $module);

        // Waktu tampil dalam WIB.
        $this->assertStringContainsString('Asia/Jakarta', $module);
        $this->assertStringContainsString('WIB', $module);
    }

    public function test_detection_module_uses_design_tokens_without_hardcoded_colors(): void
    {
        $module = (string) file_get_contents(resource_path('js/detection-card.js'));
        $blade = (string) file_get_contents(resource_path('views/web/ponds/show.blade.php'));

        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $module);
        $this->assertDoesNotMatchRegularExpression('/rgba?\(/', $module);

        // Warna hanya lewat kelas token Tailwind yang sudah ada.
        $this->assertStringContainsString('bg-surface', $module);
        $this->assertStringContainsString('text-danger', $blade);
        $this->assertStringContainsString('bg-primary-tint', $blade);
    }
}
