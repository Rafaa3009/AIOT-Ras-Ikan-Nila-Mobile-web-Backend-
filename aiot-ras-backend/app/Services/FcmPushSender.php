<?php

namespace App\Services;

use App\Contracts\FcmAccessTokenProvider;
use App\Models\PushToken;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmPushSender
{
    private const INVALID_TOKEN_ERRORS = ['UNREGISTERED', 'NOT_FOUND', 'INVALID_ARGUMENT'];

    public function __construct(
        protected FcmAccessTokenProvider $accessTokens
    ) {}

    /**
     * Kirim satu notifikasi ke satu token perangkat.
     *
     * @param  array{title: string, body: string, priority: string, data: array<string, string>}  $notification
     */
    public function send(PushToken $pushToken, array $notification): bool
    {
        if (! config('push.enabled')) {
            return false;
        }

        $projectId = config('push.project_id');

        if (! is_string($projectId) || trim($projectId) === '') {
            Log::warning('Proyek FCM belum dikonfigurasi.');

            return false;
        }

        $projectId = trim($projectId);

        $accessToken = $this->accessTokens->token();

        if ($accessToken === null) {
            Log::warning('Token akses FCM tidak tersedia.');

            return false;
        }

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(max(1, (int) config('push.timeout_seconds', 5)))
                ->post(
                    'https://fcm.googleapis.com/v1/projects/'.rawurlencode($projectId).'/messages:send',
                    ['message' => $this->payload($pushToken, $notification)]
                );

            if ($response->successful()) {
                $pushToken->forceFill(['last_used_at' => now()])->save();

                return true;
            }

            $this->handleFailure($pushToken, $response);

            return false;
        } catch (Throwable $exception) {
            Log::warning('Pengiriman FCM gagal.', ['exception' => $exception::class]);

            return false;
        }
    }

    /**
     * @param  array{title: string, body: string, priority: string, data: array<string, string>}  $notification
     * @return array<string, mixed>
     */
    private function payload(PushToken $pushToken, array $notification): array
    {
        $isHighPriority = $notification['priority'] === 'high';

        $message = [
            'token' => $pushToken->token,
            'notification' => [
                'title' => $notification['title'],
                'body' => $notification['body'],
            ],
            'android' => [
                'priority' => $isHighPriority ? 'HIGH' : 'NORMAL',
            ],
            'apns' => [
                'headers' => [
                    'apns-priority' => $isHighPriority ? '10' : '5',
                ],
            ],
        ];

        if ($notification['data'] !== []) {
            $message['data'] = array_map('strval', $notification['data']);
        }

        if ($pushToken->platform === PushToken::PLATFORM_WEB) {
            $message['webpush'] = [
                'headers' => [
                    'Urgency' => $isHighPriority ? 'high' : 'normal',
                ],
                'notification' => [
                    'title' => $notification['title'],
                    'body' => $notification['body'],
                    'icon' => '/images/logo.png',
                ],
                'fcm_options' => [
                    'link' => $this->webLink($notification['data']),
                ],
            ];
        }

        return $message;
    }

    /**
     * Tautan yang dibuka saat notifikasi web diklik. Hanya memakai id kolam,
     * bukan koordinat atau data pribadi.
     *
     * @param  array<string, string>  $data
     */
    private function webLink(array $data): string
    {
        $pondId = $data['pond_id'] ?? null;

        if (is_string($pondId) && $pondId !== '') {
            return url('/ponds/'.rawurlencode($pondId));
        }

        return url('/alerts');
    }

    private function handleFailure(PushToken $pushToken, Response $response): void
    {
        $errorCode = $response->json('error.details.0.errorCode');

        if (is_string($errorCode) && in_array($errorCode, self::INVALID_TOKEN_ERRORS, true)) {
            $pushToken->delete();

            Log::warning('FCM menolak token perangkat.', ['error' => $errorCode]);

            return;
        }

        Log::warning('FCM menolak pengiriman notifikasi.', ['status' => $response->status()]);
    }
}
