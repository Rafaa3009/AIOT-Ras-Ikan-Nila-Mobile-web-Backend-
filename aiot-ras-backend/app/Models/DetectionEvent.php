<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetectionEvent extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    public const SOURCE_KOLAM = 'kolam';

    public const SOURCE_SAMPEL = 'sampel';

    protected $fillable = [
        'pond_id',
        'device_id',
        'detected_at',
        'label',
        'confidence',
        'count',
        'model_name',
        'model_version',
        'snapshot_path',
        'source_mode',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'detected_at' => 'datetime',
            'confidence' => 'float',
            'count' => 'integer',
        ];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
