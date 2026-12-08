<?php

namespace Tests\Feature;

use App\Models\DetectionEvent;
use App\Models\Device;
use App\Models\Pond;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DetectionEventSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_detection_events_memiliki_kolom_dan_indeks_yang_disepakati(): void
    {
        $this->assertTrue(Schema::hasTable('detection_events'));

        $columns = [
            'id',
            'pond_id',
            'device_id',
            'detected_at',
            'label',
            'confidence',
            'count',
            'model_name',
            'model_version',
            'snapshot_path',
            'source_mode',
            'created_at',
        ];

        foreach ($columns as $column) {
            $this->assertTrue(
                Schema::hasColumn('detection_events', $column),
                "Kolom {$column} tidak ditemukan pada detection_events."
            );
        }

        $this->assertFalse(Schema::hasColumn('detection_events', 'updated_at'));

        $indexes = collect(Schema::getIndexes('detection_events'))->pluck('name')->all();

        $this->assertContains(
            'detection_events_pond_id_detected_at_index',
            $indexes,
            'Indeks gabungan pond_id + detected_at wajib ada.'
        );
    }

    public function test_deteksi_disimpan_dengan_cast_dan_relasi_yang_benar(): void
    {
        $pond = Pond::create([
            'name' => 'Kolam Deteksi',
            'location' => 'Sektor Uji',
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);

        $device = Device::create([
            'pond_id' => $pond->id,
            'name' => 'Kamera Kolam 01',
            'api_key_hash' => hash('sha256', Str::random(32)),
            'is_active' => true,
        ]);

        $event = DetectionEvent::create([
            'pond_id' => $pond->id,
            'device_id' => $device->id,
            'detected_at' => '2026-12-08 05:00:00',
            'label' => 'ikan_mati',
            'confidence' => 0.875,
            'count' => 2,
            'model_name' => 'YOLOv8',
            'model_version' => '1.0.0',
            'snapshot_path' => 'detections/2026/12/08/kolam-1.jpg',
            'source_mode' => DetectionEvent::SOURCE_KOLAM,
        ]);

        $fresh = $event->fresh();

        $this->assertNotNull($fresh);
        $this->assertSame($pond->id, $fresh->pond_id);
        $this->assertSame($device->id, $fresh->device_id);
        $this->assertSame('2026-12-08 05:00:00', $fresh->detected_at->format('Y-m-d H:i:s'));
        $this->assertSame('ikan_mati', $fresh->label);
        $this->assertEqualsWithDelta(0.875, $fresh->confidence, 0.0001);
        $this->assertSame(2, $fresh->count);
        $this->assertSame('YOLOv8', $fresh->model_name);
        $this->assertSame('1.0.0', $fresh->model_version);
        $this->assertSame('detections/2026/12/08/kolam-1.jpg', $fresh->snapshot_path);
        $this->assertSame(DetectionEvent::SOURCE_KOLAM, $fresh->source_mode);
        $this->assertNotNull($fresh->created_at);

        $this->assertTrue($fresh->pond->is($pond));
        $this->assertTrue($fresh->device->is($device));
        $this->assertTrue($pond->detectionEvents()->whereKey($fresh->id)->exists());
        $this->assertTrue($device->detectionEvents()->whereKey($fresh->id)->exists());
    }

    public function test_deteksi_sampel_boleh_tanpa_perangkat_dan_jumlah_awal_satu(): void
    {
        $pond = Pond::create([
            'name' => 'Kolam Sampel',
            'location' => 'Sektor Uji',
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);

        $event = DetectionEvent::create([
            'pond_id' => $pond->id,
            'detected_at' => '2026-12-08 06:30:00',
            'label' => 'sirip_rusak',
            'confidence' => 0.5,
            'model_name' => 'YOLOv8',
            'model_version' => '1.0.0',
            'source_mode' => DetectionEvent::SOURCE_SAMPEL,
        ]);

        $fresh = $event->fresh();

        $this->assertNull($fresh->device_id);
        $this->assertSame(1, $fresh->count);
        $this->assertNull($fresh->snapshot_path);
    }

    public function test_menghapus_perangkat_menihilkan_device_id_dan_menghapus_kolam_menghapus_deteksi(): void
    {
        $pond = Pond::create([
            'name' => 'Kolam Hapus',
            'location' => 'Sektor Uji',
            'control_mode' => Pond::MODE_AUTO,
            'is_active' => true,
        ]);

        $device = Device::create([
            'pond_id' => $pond->id,
            'name' => 'Kamera Hapus',
            'api_key_hash' => hash('sha256', Str::random(32)),
            'is_active' => true,
        ]);

        $event = DetectionEvent::create([
            'pond_id' => $pond->id,
            'device_id' => $device->id,
            'detected_at' => '2026-12-08 07:00:00',
            'label' => 'ikan_megap',
            'confidence' => 0.7,
            'model_name' => 'YOLOv8',
            'model_version' => '1.0.0',
            'source_mode' => DetectionEvent::SOURCE_KOLAM,
        ]);

        $device->delete();
        $this->assertNull($event->fresh()->device_id);

        $pond->delete();
        $this->assertDatabaseMissing('detection_events', ['id' => $event->id]);
    }
}
