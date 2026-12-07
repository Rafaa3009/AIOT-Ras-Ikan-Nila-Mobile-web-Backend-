<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushToken extends Model
{
    public const PLATFORM_ANDROID = 'android';

    public const PLATFORM_IOS = 'ios';

    public const PLATFORM_WEB = 'web';

    /**
     * @return array<string>
     */
    public static function platforms(): array
    {
        return [
            self::PLATFORM_ANDROID,
            self::PLATFORM_IOS,
            self::PLATFORM_WEB,
        ];
    }

    protected $fillable = [
        'user_id',
        'token',
        'platform',
        'device_label',
        'last_used_at',
    ];

    /**
     * Token tidak boleh ikut terserialisasi ke respons atau log.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'token',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
