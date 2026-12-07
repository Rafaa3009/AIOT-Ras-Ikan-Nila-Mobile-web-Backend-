<?php

namespace App\Support;

class WebPushConfig
{
    /**
     * Konfigurasi publik Firebase untuk klien web. Tidak memuat kredensial
     * akun layanan maupun path berkas rahasia.
     *
     * @return array{apiKey: string, projectId: string, messagingSenderId: string, appId: string, vapidKey: string}
     */
    public static function client(): array
    {
        return [
            'apiKey' => (string) config('push.web.api_key', ''),
            'projectId' => (string) config('push.web.project_id', ''),
            'messagingSenderId' => (string) config('push.web.messaging_sender_id', ''),
            'appId' => (string) config('push.web.app_id', ''),
            'vapidKey' => (string) config('push.web.vapid_key', ''),
        ];
    }

    /**
     * Web push hanya aktif bila PUSH_ENABLED=true dan seluruh konfigurasi
     * publik web terisi.
     */
    public static function configured(): bool
    {
        if (! config('push.enabled')) {
            return false;
        }

        foreach (self::client() as $value) {
            if (trim($value) === '') {
                return false;
            }
        }

        return true;
    }
}
