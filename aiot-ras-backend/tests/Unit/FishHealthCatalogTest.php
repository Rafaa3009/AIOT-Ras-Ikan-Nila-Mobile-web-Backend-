<?php

namespace Tests\Unit;

use App\Support\FishHealthCatalog;
use Tests\TestCase;

class FishHealthCatalogTest extends TestCase
{
    public function test_katalog_berisi_delapan_label_dengan_field_wajib(): void
    {
        $labels = FishHealthCatalog::all();

        $this->assertCount(8, $labels);
        $this->assertEqualsCanonicalizing([
            'ikan_mati',
            'ikan_megap',
            'bintik_putih',
            'luka_borok',
            'jamur_kapas',
            'mata_menonjol',
            'perut_membesar',
            'sirip_rusak',
        ], array_keys($labels));

        foreach ($labels as $key => $label) {
            $this->assertIsString($key);
            $this->assertNotSame('', trim((string) ($label['name'] ?? '')), "Nama label {$key} kosong.");
            $this->assertContains($label['mode'] ?? null, ['kolam', 'sampel'], "Mode label {$key} tidak valid.");
            $this->assertContains($label['level'] ?? null, ['info', 'waspada', 'bahaya'], "Tingkat label {$key} tidak valid.");
            $this->assertNotSame('', trim((string) ($label['description'] ?? '')), "Deskripsi label {$key} kosong.");
            $this->assertNotSame('', trim((string) ($label['advice'] ?? '')), "Saran label {$key} kosong.");
            $this->assertMatchesRegularExpression(
                '/petugas|ahli/i',
                (string) $label['advice'],
                "Saran label {$key} harus mengarahkan konfirmasi ke petugas atau ahli."
            );
            $this->assertDoesNotMatchRegularExpression(
                '/\b\d+\s*(mg|ml|gram|g)\b/i',
                (string) $label['advice'],
                "Saran label {$key} tidak boleh memuat dosis."
            );
        }
    }

    public function test_mode_dan_tingkat_setiap_label_sesuai_keputusan(): void
    {
        $expected = [
            'ikan_mati' => ['kolam', 'bahaya'],
            'ikan_megap' => ['kolam', 'waspada'],
            'bintik_putih' => ['sampel', 'waspada'],
            'luka_borok' => ['sampel', 'waspada'],
            'jamur_kapas' => ['sampel', 'waspada'],
            'mata_menonjol' => ['sampel', 'waspada'],
            'perut_membesar' => ['sampel', 'waspada'],
            'sirip_rusak' => ['sampel', 'info'],
        ];

        foreach ($expected as $key => [$mode, $level]) {
            $this->assertSame($mode, FishHealthCatalog::find($key)['mode'] ?? null, "Mode {$key} salah.");
            $this->assertSame($level, FishHealthCatalog::find($key)['level'] ?? null, "Tingkat {$key} salah.");
        }
    }

    public function test_label_tak_dikenal_tidak_membuat_peringatan_dan_disimpan_sebagai_tidak_dikenal(): void
    {
        $unknown = FishHealthCatalog::describe('penyakit_baru');

        $this->assertFalse($unknown['known']);
        $this->assertSame(FishHealthCatalog::UNKNOWN_KEY, $unknown['key']);
        $this->assertSame('Tidak dikenal', $unknown['name']);
        $this->assertFalse(FishHealthCatalog::createsAlert('penyakit_baru'));
        $this->assertSame(FishHealthCatalog::UNKNOWN_KEY, FishHealthCatalog::storedLabel('penyakit_baru'));
        $this->assertSame('ikan_mati', FishHealthCatalog::storedLabel('ikan_mati'));
    }

    public function test_hanya_waspada_dan_bahaya_yang_membuat_peringatan(): void
    {
        $this->assertTrue(FishHealthCatalog::createsAlert('ikan_mati'));
        $this->assertTrue(FishHealthCatalog::createsAlert('ikan_megap'));
        $this->assertTrue(FishHealthCatalog::createsAlert('bintik_putih'));
        $this->assertFalse(FishHealthCatalog::createsAlert('sirip_rusak'));
        $this->assertFalse(FishHealthCatalog::createsAlert(FishHealthCatalog::UNKNOWN_KEY));
    }

    public function test_ikan_megap_naik_ke_bahaya_bila_do_di_bawah_ambang_normal(): void
    {
        $this->assertSame(
            'bahaya',
            FishHealthCatalog::effectiveLevel('ikan_megap', 3.9, 4.0)
        );
        $this->assertSame(
            'waspada',
            FishHealthCatalog::effectiveLevel('ikan_megap', 4.1, 4.0)
        );
        $this->assertSame(
            'waspada',
            FishHealthCatalog::effectiveLevel('ikan_megap', null, 4.0)
        );
        $this->assertSame(
            'waspada',
            FishHealthCatalog::effectiveLevel('ikan_megap', 3.9, null)
        );
        $this->assertSame(
            'bahaya',
            FishHealthCatalog::effectiveLevel('ikan_mati', 1.0, 4.0)
        );
    }

    public function test_label_baru_di_config_langsung_dikenali_tanpa_mengubah_kode(): void
    {
        config([
            'fish_health.labels.ikan_uji' => [
                'name' => 'Ikan Uji',
                'mode' => 'sampel',
                'level' => 'waspada',
                'description' => 'Label khusus pengujian.',
                'advice' => 'Laporkan ke petugas atau ahli untuk konfirmasi.',
            ],
        ]);

        $this->assertTrue(FishHealthCatalog::isKnown('ikan_uji'));
        $this->assertSame('Ikan Uji', FishHealthCatalog::describe('ikan_uji')['name']);
        $this->assertTrue(FishHealthCatalog::createsAlert('ikan_uji'));
    }
}
