<?php

namespace App\Models;

use App\Support\Bangla;
use App\Support\StorefrontSearchExpander;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'priced_image_layout' => 'array',
            'purchase_price' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'commission' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'is_new' => 'boolean',
            'is_best_seller' => 'boolean',
        ];
    }

    /**
     * Return $desired when free, otherwise the next free suffix ($base-1, $base-2, …).
     */
    public static function uniqueSlug(string $desired, ?int $ignoreId = null): string
    {
        $base = Str::slug($desired);
        if ($base === '') {
            $base = 'product';
        }

        $slug = $base;
        $suffix = 1;

        while (
            static::query()
                ->when($ignoreId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /** Common Bangla price units for stamps / catalog. */
    public const PRICE_UNIT_PRESETS = [
        'পিস',
        'জোড়া',
        'সেট',
        'মালা+দুল',
    ];

    /**
     * Unit label shown on priced images (e.g. পিস, জোড়া, সেট, মালা+দুল).
     */
    public function priceUnitLabel(): string
    {
        $unit = trim((string) ($this->price_unit ?? ''));

        return $unit !== '' ? $unit : 'পিস';
    }

    /**
     * Catalog selling price for Messenger / storefront-style text (e.g. ৳ ৫০০/পিস).
     */
    public function priceWithUnitLabel(): string
    {
        return '৳ '.Bangla::money((float) $this->price).'/'.$this->priceUnitLabel();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class, 'product_materials')
            ->withPivot(['id', 'quantity', 'is_primary'])
            ->withTimestamps()
            ->orderByDesc('product_materials.is_primary')
            ->orderBy('materials.name');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ProductTag::class, 'product_product_tag')
            ->withTimestamps()
            ->orderBy('product_tags.group')
            ->orderBy('product_tags.sort_order')
            ->orderBy('product_tags.name');
    }

    public function costHeads(): HasMany
    {
        return $this->hasMany(ProductCostHead::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Total unit cost for COGS (falls back to main purchase_price when unset / ~৳0).
     */
    public function effectiveUnitCost(): float
    {
        if ($this->unit_cost !== null && $this->unit_cost !== '' && (float) $this->unit_cost >= 0.01) {
            return round((float) $this->unit_cost, 2);
        }

        return round((float) $this->purchase_price, 2);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    /**
     * Catalog photos used for Messenger album send (excludes the priced stamp file).
     *
     * @return Collection<int, ProductImage>
     */
    public function catalogImagesExcludingPriced(): Collection
    {
        $images = $this->relationLoaded('images')
            ? $this->images
            : $this->images()->orderBy('sort_order')->orderBy('id')->get();

        $priced = is_string($this->priced_image_path) ? trim($this->priced_image_path) : '';

        return $images
            ->filter(function (ProductImage $image) use ($priced): bool {
                if ((bool) $image->is_admin_only) {
                    return false;
                }

                $path = is_string($image->path) ? trim($image->path) : '';
                if ($path === '') {
                    return false;
                }

                return $priced === '' || ltrim($path, '/') !== ltrim($priced, '/');
            })
            ->values();
    }

    /** Single image for cards/lists (primary preferred, else lowest sort_order). Storefront-visible only. */
    public function listingImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->ofMany(
            ['is_primary' => 'max', 'sort_order' => 'min'],
            function ($query) {
                $query->where('is_admin_only', false);
            },
        );
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    public function approvedReviews(): HasMany
    {
        return $this->hasMany(ProductReview::class)->where('status', 'approved');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeSearchTerm(Builder $query, string $term, bool $includePrice = true): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $tokenGroups = StorefrontSearchExpander::expandTokens($term);
        $priceDigits = preg_replace('/[^\d.]/', '', $term);
        $isPureNumber = $includePrice && $priceDigits !== '' && is_numeric($priceDigits) && preg_match('/^[\d.,৳\s]+$/u', $term) === 1;

        if ($isPureNumber) {
            $price = (float) $priceDigits;
            $like = '%'.$term.'%';

            return $query->where(function (Builder $q) use ($like, $price, $priceDigits): void {
                $q->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('price', $price)
                    ->orWhereRaw('CAST(price AS CHAR) LIKE ?', ['%'.$priceDigits.'%']);
            });
        }

        return $query->where(function (Builder $outer) use ($tokenGroups): void {
            foreach ($tokenGroups as $variants) {
                $outer->where(function (Builder $q) use ($variants): void {
                    foreach ($variants as $variant) {
                        $like = '%'.$variant.'%';
                        $q->orWhere('name', 'like', $like)
                            ->orWhere('sku', 'like', $like)
                            ->orWhere('slug', 'like', $like);
                    }

                    $q->orWhereHas('category', function (Builder $catQ) use ($variants): void {
                        $catQ->where(function (Builder $inner) use ($variants): void {
                            foreach ($variants as $variant) {
                                $inner->orWhere('name', 'like', '%'.$variant.'%');
                            }
                        });
                    })->orWhereHas('tags', function (Builder $tagQ) use ($variants): void {
                        $tagQ->where(function (Builder $inner) use ($variants): void {
                            foreach ($variants as $variant) {
                                $like = '%'.$variant.'%';
                                $inner->orWhere('name', 'like', $like)
                                    ->orWhere('slug', 'like', $like);
                            }
                        });
                    });
                });
            }
        });
    }

    public function scopeBrowse(Builder $query): Builder
    {
        return $query->published()->orderBy('display_order')->orderByDesc('id');
    }

    public function primaryImagePath(): ?string
    {
        if ($this->relationLoaded('listingImage')) {
            return $this->listingImage?->path;
        }

        if ($this->relationLoaded('images')) {
            $visible = $this->images->where('is_admin_only', false);
            $image = $visible->firstWhere('is_primary', true) ?? $visible->first();

            return $image?->path;
        }

        return $this->images()->where('is_admin_only', false)->where('is_primary', true)->value('path')
            ?? $this->images()->where('is_admin_only', false)->orderBy('sort_order')->value('path');
    }

    public function isInStock(): bool
    {
        return $this->stock_quantity > 0;
    }
}
