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
        if ($alert->type === Alert::TYPE_DETECTION) {
            return $this->forDetection($alert);
        }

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
     * Notifikasi peringatan deteksi. Tidak memuat koordinat, email, token,
     * nama berkas, atau data pribadi lain.
     *
     * @return array{title: string, body: string, priority: string, data: array<string, string>}
     */
    private function forDetection(Alert $alert): array
    {
        $levelLabel = $alert->level === Alert::LEVEL_DANGER ? 'Bahaya' : 'Waspada';
        $pondName = $alert->pond?->name ?? 'Kolam';
        $label = FishHealthCatalog::describe((string) $alert->detection_label);
        $labelName = (string) ($label['name'] ?? 'Tidak dikenal');
        $count = max(1, (int) ($alert->detection_count ?? 1));

        return [
            'title' => "Peringatan {$levelLabel}",
            'body' => "{$pondName}: terdeteksi {$labelName} ({$count} ikan) - dugaan awal",
            'priority' => $alert->level === Alert::LEVEL_DANGER ? 'high' : 'normal',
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
