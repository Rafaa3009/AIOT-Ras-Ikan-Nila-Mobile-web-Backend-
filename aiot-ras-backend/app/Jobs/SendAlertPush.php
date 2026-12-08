<?php

namespace App\Jobs;

use App\Models\Alert;
use App\Models\PushToken;
use App\Models\User;
use App\Services\FcmPushSender;
use App\Support\PushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendAlertPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $alertId) {}

    /**
     * Kirim notifikasi untuk peringatan yang baru terbuka. Kegagalan apa pun
     * tidak boleh menggagalkan ingest pembacaan perangkat.
     */
    public function handle(FcmPushSender $sender, PushMessage $message): void
    {
        try {
            if (! config('push.enabled')) {
                return;
            }

            $alert = Alert::with('pond')->find($this->alertId);

            if (! $alert || $alert->resolved_at !== null) {
                return;
            }

            if (! in_array($alert->level, [Alert::LEVEL_WARNING, Alert::LEVEL_DANGER], true)) {
                return;
            }

            $tokens = PushToken::query()
                ->whereHas('user', function ($query): void {
                    $query->where('is_active', true)
                        ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_PETUGAS]);
                })
                ->get();

            if ($tokens->isEmpty()) {
                return;
            }

            $cooldownMinutes = max(1, (int) config('push.cooldown_minutes', 10));
            $cooldownTarget = $alert->type === Alert::TYPE_DETECTION
                ? 'detection:'.$alert->detection_label
                : $alert->parameter;
            $cooldownKey = "push:cooldown:{$alert->pond_id}:{$cooldownTarget}:{$alert->level}";

            if (! Cache::add($cooldownKey, true, now()->addMinutes($cooldownMinutes))) {
                return;
            }

            $notification = $message->forAlert($alert);

            foreach ($tokens as $token) {
                $sender->send($token, $notification);
            }
        } catch (Throwable $exception) {
            Log::warning('Job push peringatan gagal.', ['exception' => $exception::class]);
        }
    }
}
