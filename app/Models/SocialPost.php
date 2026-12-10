<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialPost extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'show_on_homepage' => 'boolean',
        ];
    }

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FAILED = 'failed';

    public const IMAGE_SOURCE_THUMB = 'thumb';

    public const IMAGE_SOURCE_PRICED = 'priced';

    public const LAYOUT_ALBUM = 'album';

    public const LAYOUT_COLLAGE = 'collage';

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'social_post_products')
            ->withPivot(['sort_order', 'thumb_snapshot_path', 'priced_snapshot_path', 'selected_image_path'])
            ->orderBy('social_post_products.sort_order')
            ->orderByDesc('social_post_products.id');
    }

    /**
     * Facebook album photo caption for a product image.
     */
    public static function productImageCaption(Product $product): string
    {
        return 'এই প্রডাক্টের দাম ও আরো ছবি দেখুন এই লিংকে - '.route('product.show', $product);
    }

    /**
     * Image path chosen for a product row at compose time (republish-stable).
     */
    public static function pivotSelectedImagePath(object $pivot): ?string
    {
        $selected = $pivot->selected_image_path ?? null;
        if (is_string($selected) && trim($selected) !== '') {
            return trim($selected);
        }

        $priced = $pivot->priced_snapshot_path ?? null;
        if (is_string($priced) && trim($priced) !== '') {
            return trim($priced);
        }

        $thumb = $pivot->thumb_snapshot_path ?? null;

        return is_string($thumb) && trim($thumb) !== '' ? trim($thumb) : null;
    }

    public function publications(): HasMany
    {
        return $this->hasMany(SocialPostPublication::class)->orderByDesc('id');
    }

    public function scopePublished($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopeOnHomepage($query)
    {
        return $query->published()->where('show_on_homepage', true);
    }

    public function facebookPublication(): ?SocialPostPublication
    {
        return $this->publications()
            ->where('channel', SocialPostPublication::CHANNEL_FACEBOOK)
            ->where('status', SocialPostPublication::STATUS_SUCCESS)
            ->orderByDesc('published_at')
            ->first();
    }

    public function hasVideo(): bool
    {
        return $this->temporaryVideoPublicUrl() !== null;
    }

    public function temporaryVideoPublicUrl(): ?string
    {
        $path = trim((string) ($this->video_path ?? ''));
        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }
}
