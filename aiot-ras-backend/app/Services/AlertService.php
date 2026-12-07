<?php

namespace App\Services;

use App\Jobs\SendAlertPush;
use App\Models\Alert;
use App\Support\TimeDisplay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Throwable;

class AlertService
{
    /**
     * Ringkasan peringatan belum dibaca untuk lonceng, lencana, dan toast.
     */
    public function recentSummary(): array
    {
        $unread = Alert::with('pond')
            ->whereNull('read_at')
            ->whereNull('resolved_at')
            ->latest('triggered_at');

        $unreadCount = (clone $unread)->count();
        $worstLevel = (clone $unread)->where('level', Alert::LEVEL_DANGER)->exists()
            ? Alert::LEVEL_DANGER
            : ((clone $unread)->exists() ? Alert::LEVEL_WARNING : null);

        $alerts = $unread->limit(5)->get()->map(fn (Alert $alert): array => [
            'id' => $alert->id,
            'pond_id' => $alert->pond_id,
            'pond_name' => $alert->pond?->name ?? 'Kolam',
            'level' => $alert->level,
            'message' => $alert->message,
            'triggered_at' => $alert->triggered_at?->toIso8601String(),
            'time' => TimeDisplay::wib($alert->triggered_at),
            'relative' => TimeDisplay::relative($alert->triggered_at),
        ])->all();

        return [
            'unread_count' => $unreadCount,
            'worst_level' => $worstLevel,
            'alerts' => $alerts,
        ];
    }

    /**
     * Jadwalkan push untuk peringatan yang BARU terbuka. Pengiriman dilakukan
     * setelah transaksi ingest commit agar kegagalan push tidak membatalkannya.
     */
    public function notifyNewAlert(Alert $alert): void
    {
        if (! config('push.enabled')) {
            return;
        }

        if (! in_array($alert->level, [Alert::LEVEL_WARNING, Alert::LEVEL_DANGER], true)) {
            return;
        }

        try {
            SendAlertPush::dispatch($alert->id)->afterCommit();
        } catch (Throwable $exception) {
            Log::warning('Gagal menjadwalkan push peringatan.', ['exception' => $exception::class]);
        }
    }

    /**
     * Mengambil daftar peringatan dengan filter kolam dan status aktif.
     */
    public function listAlerts(?int $pondId = null, ?bool $activeOnly = null, int $perPage = 15): LengthAwarePaginator
    {
        $query = Alert::with('pond');

        if ($pondId !== null) {
            $query->where('pond_id', $pondId);
        }

        if ($activeOnly === true) {
            $query->whereNull('resolved_at');
        } elseif ($activeOnly === false) {
            $query->whereNotNull('resolved_at');
        }

        return $query->latest('triggered_at')->paginate($perPage);
    }

    /**
     * Menandai peringatan telah dibaca oleh pengguna.
     */
    public function markAsRead(Alert $alert): Alert
    {
        if ($alert->read_at === null) {
            $alert->update([
                'read_at' => now(),
            ]);
        }

        return $alert->fresh();
    }
}
