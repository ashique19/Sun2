<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialPostPublication extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public const CHANNEL_FACEBOOK = 'facebook';

    public const CHANNEL_INSTAGRAM = 'instagram';

    public const CHANNEL_PINTEREST = 'pinterest';

    public const CHANNEL_THREADS = 'threads';

    public const CHANNEL_TELEGRAM = 'telegram';

    public const CHANNEL_YOUTUBE = 'youtube';

    /**
     * @var array<string, string>
     */
    public const CHANNEL_LABELS = [
        self::CHANNEL_FACEBOOK => 'Facebook',
        self::CHANNEL_INSTAGRAM => 'Instagram',
        self::CHANNEL_PINTEREST => 'Pinterest',
        self::CHANNEL_THREADS => 'Threads',
        self::CHANNEL_TELEGRAM => 'Telegram',
        self::CHANNEL_YOUTUBE => 'YouTube Shorts',
    ];

    /**
     * @var array<string, string>
     */
    public const CHANNEL_SHORT_LABELS = [
        self::CHANNEL_FACEBOOK => 'FB',
        self::CHANNEL_INSTAGRAM => 'IG',
        self::CHANNEL_PINTEREST => 'PIN',
        self::CHANNEL_THREADS => 'TH',
        self::CHANNEL_TELEGRAM => 'TG',
        self::CHANNEL_YOUTUBE => 'YT',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'social_post_id');
    }
}
