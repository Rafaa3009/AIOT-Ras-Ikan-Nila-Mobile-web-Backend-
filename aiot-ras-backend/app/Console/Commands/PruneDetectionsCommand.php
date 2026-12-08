<?php

namespace App\Console\Commands;

use App\Models\DetectionEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneDetectionsCommand extends Command
{
    protected $signature = 'detections:prune {--days=30 : Hapus deteksi lebih lama dari jumlah hari ini}';

    protected $description = 'Hapus riwayat deteksi dan snapshot lama';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);
        $disk = Storage::disk('local');
        $events = 0;
        $snapshots = 0;

        DetectionEvent::query()
            ->where('detected_at', '<', $cutoff)
            ->select(['id', 'snapshot_path'])
            ->chunkById(200, function ($rows) use ($disk, &$events, &$snapshots): void {
                $ids = [];

                foreach ($rows as $event) {
                    $ids[] = $event->id;

                    if ($event->snapshot_path !== null && $disk->exists($event->snapshot_path)) {
                        if ($disk->delete($event->snapshot_path)) {
                            $snapshots++;
                        }
                    }
                }

                if ($ids !== []) {
                    $events += DetectionEvent::whereIn('id', $ids)->delete();
                }
            });

        $this->info("Terhapus {$events} deteksi dan {$snapshots} snapshot.");

        return self::SUCCESS;
    }
}
