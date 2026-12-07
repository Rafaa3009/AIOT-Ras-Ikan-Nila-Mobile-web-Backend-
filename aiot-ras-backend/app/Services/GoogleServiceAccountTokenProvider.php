<?php

namespace App\Services;

use App\Contracts\FcmAccessTokenProvider;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class GoogleServiceAccountTokenProvider implements FcmAccessTokenProvider
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /**
     * Mengambil token akses akun layanan dan menyimpannya di cache sampai
     * mendekati waktu kedaluwarsa. Path kredensial tidak pernah dicatat.
     */
    public function token(): ?string
    {
        $path = config('push.credentials_path');

        if (! is_string($path) || trim($path) === '' || ! is_file($path)) {
            Log::warning('Kredensial FCM tidak tersedia.');

            return null;
        }

        $fingerprint = hash('sha256', $path.'|'.(string) @filemtime($path));
        $cacheKey = 'push:fcm:access-token:'.substr($fingerprint, 0, 16);
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $jsonKey = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

            if (! is_array($jsonKey)) {
                return null;
            }

            $credentials = new ServiceAccountCredentials(self::SCOPE, $jsonKey);
            $result = $credentials->fetchAuthToken();
            $accessToken = $result['access_token'] ?? null;

            if (! is_string($accessToken) || $accessToken === '') {
                return null;
            }

            $expiresIn = max(1, (int) ($result['expires_in'] ?? 3600) - 60);
            Cache::put($cacheKey, $accessToken, now()->addSeconds($expiresIn));

            return $accessToken;
        } catch (Throwable $exception) {
            Log::warning('Gagal mengambil token akses FCM.', ['exception' => $exception::class]);

            return null;
        }
    }
}
