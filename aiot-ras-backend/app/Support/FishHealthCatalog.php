<?php

namespace App\Support;

class FishHealthCatalog
{
    public const UNKNOWN_KEY = 'tidak_dikenal';

    public const MODE_KOLAM = 'kolam';

    public const MODE_SAMPEL = 'sampel';

    public const LEVEL_INFO = 'info';

    public const LEVEL_WASPADA = 'waspada';

    public const LEVEL_BAHAYA = 'bahaya';

    /**
     * Tingkat yang memicu peringatan otomatis.
     */
    public const ALERT_LEVELS = [self::LEVEL_WASPADA, self::LEVEL_BAHAYA];

    /**
     * Seluruh label dari config/fish_health.php.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $labels = config('fish_health.labels', []);

        return is_array($labels) ? $labels : [];
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function isKnown(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $key): ?array
    {
        $label = self::all()[$key] ?? null;

        return is_array($label) ? $label : null;
    }

    /**
     * Data label siap tampil. Label tak dikenal memakai teks dari config
     * `fish_health.unknown`, bukan angka atau tingkat bahaya.
     *
     * @return array<string, mixed>
     */
    public static function describe(string $key): array
    {
        $label = self::find($key);

        if ($label === null) {
            $unknown = config('fish_health.unknown', []);

            return array_merge([
                'name' => 'Tidak dikenal',
                'mode' => null,
                'level' => self::LEVEL_INFO,
                'description' => 'Label deteksi tidak dikenali oleh katalog.',
                'advice' => 'Konfirmasi kondisi ikan secara langsung dan laporkan ke petugas atau ahli.',
            ], is_array($unknown) ? $unknown : [], [
                'key' => self::UNKNOWN_KEY,
                'known' => false,
            ]);
        }

        return array_merge(['key' => $key, 'known' => true], $label);
    }

    /**
     * Label yang disimpan ke database: key katalog, atau `tidak_dikenal`
     * bila tidak ada di katalog.
     */
    public static function storedLabel(string $label): string
    {
        $trimmed = trim($label);

        return self::isKnown($trimmed) ? $trimmed : self::UNKNOWN_KEY;
    }

    /**
     * Hanya label dikenal dengan tingkat waspada/bahaya yang membuat
     * peringatan. Label info dan label tak dikenal tidak membuat peringatan.
     */
    public static function createsAlert(string $key): bool
    {
        $label = self::find($key);
        $level = $label['level'] ?? null;

        return is_string($level) && in_array($level, self::ALERT_LEVELS, true);
    }

    /**
     * Tingkat efektif label, termasuk eskalasi yang diatur di config.
     * Saat ini dipakai untuk ikan_megap: naik ke bahaya bila DO terakhir
     * berada di bawah ambang normal DO.
     */
    public static function effectiveLevel(
        string $key,
        ?float $latestDissolvedOxygen = null,
        ?float $dissolvedOxygenNormalMin = null,
    ): string {
        $label = self::find($key);

        if ($label === null) {
            return self::LEVEL_INFO;
        }

        $level = is_string($label['level'] ?? null) ? $label['level'] : self::LEVEL_INFO;
        $escalation = $label['escalation'] ?? null;

        if (! is_array($escalation)) {
            return $level;
        }

        $parameter = $escalation['parameter'] ?? null;
        $condition = $escalation['condition'] ?? null;
        $escalatedLevel = $escalation['level'] ?? null;

        $belowThreshold = $latestDissolvedOxygen !== null
            && $dissolvedOxygenNormalMin !== null
            && $latestDissolvedOxygen < $dissolvedOxygenNormalMin;

        if ($parameter === SensorParameter::DISSOLVED_OXYGEN
            && $condition === 'below_normal_min'
            && $belowThreshold
            && is_string($escalatedLevel)
            && in_array($escalatedLevel, [self::LEVEL_INFO, self::LEVEL_WASPADA, self::LEVEL_BAHAYA], true)) {
            return $escalatedLevel;
        }

        return $level;
    }
}
