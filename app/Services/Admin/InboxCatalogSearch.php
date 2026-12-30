<?php

namespace App\Services\Admin;

use App\Models\Product;
use App\Support\StorefrontAssets;

class InboxCatalogSearch
{
    /**
     * @return list<array{id: int, name: string, sku: ?string, price: float, stock_quantity: int, image_url: ?string}>
     */
    public function mappingSuggestions(
        string $term,
        string $categoryId,
        string $stock,
        string $priceMin,
        string $priceMax,
        int $limit = 100,
    ): array {
        [$min, $max] = $this->normalizedPriceRange($priceMin, $priceMax);
        $term = trim($term);

        return Product::query()
            ->with(['images' => fn ($q) => $q->orderBy('sort_order')->limit(1)])
            ->when($term !== '', fn ($q) => $q->searchTerm($term))
            ->when($categoryId !== '', fn ($q) => $q->where('category_id', (int) $categoryId))
            ->when($stock === 'in', fn ($q) => $q->where('stock_quantity', '>', 0))
            ->when($stock === 'out', fn ($q) => $q->where('stock_quantity', '<=', 0))
            ->when($min !== null, fn ($q) => $q->where('price', '>=', $min))
            ->when($max !== null, fn ($q) => $q->where('price', '<=', $max))
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'sku' => $product->sku,
                'price' => (float) $product->price,
                'stock_quantity' => (int) $product->stock_quantity,
                'image_url' => StorefrontAssets::url($product->primaryImagePath()),
            ])
            ->all();
    }

    public const PICKER_PAGE_SIZE = 24;

    /**
     * @return list<array{id: int, name: string, price: float, sku: ?string, category: ?string, image_url: ?string, priced_image_url: ?string, has_priced_image: bool}>
     */
    public function pickerResults(
        string $term,
        string $categoryId,
        string $priceMin,
        string $priceMax,
        int $limit = self::PICKER_PAGE_SIZE,
        int $offset = 0,
    ): array {
        return $this->pickerPage($term, $categoryId, $priceMin, $priceMax, $limit, $offset)['rows'];
    }

    /**
     * @return array{rows: list<array{id: int, name: string, price: float, sku: ?string, category: ?string, image_url: ?string, priced_image_url: ?string, has_priced_image: bool}>, hasMore: bool}
     */
    public function pickerPage(
        string $term,
        string $categoryId,
        string $priceMin,
        string $priceMax,
        int $limit = self::PICKER_PAGE_SIZE,
        int $offset = 0,
    ): array {
        $limit = max(1, min($limit, 48));
        $offset = max(0, $offset);
        [$min, $max] = $this->normalizedPriceRange($priceMin, $priceMax);
        $term = trim($term);

        $mapped = Product::query()
            ->with([
                'category:id,name',
                'images' => fn ($q) => $q->orderBy('sort_order')->limit(1),
            ])
            ->when($term !== '', fn ($q) => $q->searchTerm($term, includePrice: false))
            ->when($min !== null, fn ($q) => $q->where('price', '>=', $min))
            ->when($max !== null, fn ($q) => $q->where('price', '<=', $max))
            ->when($categoryId !== '', fn ($q) => $q->where('category_id', (int) $categoryId))
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit + 1)
            ->get()
            ->map(function (Product $product) {
                $pricedPath = is_string($product->priced_image_path) ? trim($product->priced_image_path) : '';
                $hasPriced = $pricedPath !== '';
                $previewPath = $hasPriced ? $pricedPath : $product->primaryImagePath();

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'price' => (float) $product->price,
                    'sku' => $product->sku,
                    'category' => $product->category?->name,
                    'image_url' => StorefrontAssets::url($previewPath),
                    'priced_image_url' => $hasPriced ? StorefrontAssets::url($pricedPath) : null,
                    'has_priced_image' => $hasPriced,
                ];
            })
            ->all();

        $hasMore = count($mapped) > $limit;
        if ($hasMore) {
            array_pop($mapped);
        }

        return [
            'rows' => $mapped,
            'hasMore' => $hasMore,
        ];
    }

    /**
     * @return array{0: ?float, 1: ?float}
     */
    public function normalizedPriceRange(string $min, string $max): array
    {
        $priceMin = $this->normalizedPriceBound($min);
        $priceMax = $this->normalizedPriceBound($max);

        if ($priceMin !== null && $priceMax !== null && $priceMin > $priceMax) {
            [$priceMin, $priceMax] = [$priceMax, $priceMin];
        }

        return [$priceMin, $priceMax];
    }

    public function normalizedPriceBound(string $value): ?float
    {
        $digits = preg_replace('/[^\d.]/', '', trim($value)) ?? '';

        if ($digits === '' || ! is_numeric($digits)) {
            return null;
        }

        return max(0, (float) $digits);
    }
}
