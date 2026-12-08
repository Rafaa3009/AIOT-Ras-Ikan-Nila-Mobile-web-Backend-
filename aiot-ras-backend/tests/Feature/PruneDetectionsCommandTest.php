<?php

namespace Tests\Feature;

use App\Models\DetectionEvent;
use App\Models\Pond;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PruneDetectionsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_events_and_snapshots_are_pruned_while_new_ones_remain(): void
    {
        Storage::fake('local');

        $pond = Pond::create([
            'name' => 'Kolam Prune',
            'location' => 'Uji',
            'is_active' => true,
        ]);

        $old = DetectionEvent::factory()->create([
            'pond_id' => $pond->id,
            'detected_at' => now()->subDays(40),
            'snapshot_path' => 'detections/1/lama.jpg',
        ]);
        Storage::disk('local')->put($old->snapshot_path, 'lama');

        $fresh = DetectionEvent::factory()->create([
            'pond_id' => $pond->id,
            'detected_at' => now()->subDays(5),
            'snapshot_path' => 'detections/1/baru.jpg',
        ]);
        Storage::disk('local')->put($fresh->snapshot_path, 'baru');

        $this->artisan('detections:prune', ['--days' => 30])
            ->expectsOutputToContain('Terhapus 1 deteksi dan 1 snapshot.')
            ->assertSuccessful();

        $this->assertDatabaseMissing('detection_events', ['id' => $old->id]);
        $this->assertDatabaseHas('detection_events', ['id' => $fresh->id]);
        Storage::disk('local')->assertMissing($old->snapshot_path);
        Storage::disk('local')->assertExists($fresh->snapshot_path);
    }

    public function test_event_without_snapshot_is_still_pruned(): void
    {
        $pond = Pond::create([
            'name' => 'Kolam Prune Tanpa Snapshot',
            'location' => 'Uji',
            'is_active' => true,
        ]);

        DetectionEvent::factory()->create([
            'pond_id' => $pond->id,
            'detected_at' => now()->subDays(90),
            'snapshot_path' => null,
        ]);

        $this->artisan('detections:prune', ['--days' => 60])
            ->expectsOutputToContain('Terhapus 1 deteksi dan 0 snapshot.')
            ->assertSuccessful();

        $this->assertDatabaseCount('detection_events', 0);
    }
}
