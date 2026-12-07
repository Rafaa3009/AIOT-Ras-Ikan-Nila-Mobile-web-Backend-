<?php

namespace App\Support;

use App\Models\Alert;

class PushMessage
{
    /**
     * Susun notifikasi singkat berbahasa Indonesia untuk sebuah peringatan.
     *
     * @return array{title: string, body: string, priority: string, data: array<string, string>}
     */
    public function forAlert(Alert $alert): array
    {
        $levelLabel = $alert->level === Alert::LEVEL_DANGER ? 'Bahaya' : 'Waspada';
        $pondName = $alert->pond?->name ?? 'Kolam';
        $parameterLabel = SensorParameter::label($alert->parameter);
        $direction = match ($alert->direction) {
            Alert::DIRECTION_HIGH => 'tinggi',
            Alert::DIRECTION_LOW => 'rendah',
            default => 'di luar ambang',
        };
        $value = SensorParameter::formatDisplay($alert->parameter, (float) $alert->value);
        $isDanger = $alert->level === Alert::LEVEL_DANGER;

        return [
            'title' => "Peringatan {$levelLabel}",
            'body' => "{$pondName}: {$parameterLabel} {$direction}, {$value} ({$levelLabel})",
            'priority' => $isDanger ? 'high' : 'normal',
            'data' => [
                'alert_id' => (string) $alert->id,
                'pond_id' => (string) $alert->pond_id,
                'level' => (string) $alert->level,
            ],
        ];
    }

    /**
     * Notifikasi uji untuk admin. Data kosong agar tidak membawa informasi apa pun.
     *
     * @return array{title: string, body: string, priority: string, data: array<string, string>}
     */
    public function test(): array
    {
        return [
            'title' => 'Uji Notifikasi',
            'body' => 'Notifikasi uji dari AIoT RAS berhasil diproses.',
            'priority' => 'normal',
            'data' => [],
        ];
    }
}
