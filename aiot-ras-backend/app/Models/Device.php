<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'pond_id',
        'name',
        'api_key_hash',
        'is_active',
        'last_seen_at',
    ];

    protected $hidden = [
        'api_key_hash',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * Perangkat dianggap online jika masih mengirim data dalam batas waktu
     * yang dikonfigurasi pada config('aiot.device_offline_minutes').
     */
    public function isOnline(): bool
    {
        $offlineMinutes = (int) config('aiot.device_offline_minutes', 5);

        return $this->last_seen_at !== null
            && $this->last_seen_at->greaterThanOrEqualTo(now()->subMinutes($offlineMinutes));
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }

    public function readings(): HasMany
    {
        return $this->hasMany(SensorReading::class);
    }

    /**
     * Deteksi kesehatan ikan yang dikirim perangkat kamera ini.
     */
    public function detectionEvents(): HasMany
    {
        return $this->hasMany(DetectionEvent::class);
    }
}
