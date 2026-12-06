<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductShareList extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function removeItem(string $key): void
    {
        $items = collect($this->items ?? [])
            ->reject(fn (array $item) => ($item['key'] ?? '') === $key)
            ->values()
            ->all();

        $this->update(['items' => $items]);
    }

    public function updateItemQuantity(string $key, int $quantity): void
    {
        $quantity = max(1, $quantity);

        $items = collect($this->items ?? [])
            ->map(function (array $item) use ($key, $quantity): array {
                if (($item['key'] ?? '') === $key) {
                    $item['quantity'] = $quantity;
                }

                return $item;
            })
            ->values()
            ->all();

        $this->update(['items' => $items]);
    }

    public function addProduct(Product $product, int $quantity = 1): void
    {
        $quantity = max(1, $quantity);
        $items = collect($this->items ?? []);
        $key = 'product-'.$product->id;
        $found = false;

        $items = $items->map(function (array $item) use ($product, $key, $quantity, &$found): array {
            $sameKey = ($item['key'] ?? '') === $key;
            $sameProduct = isset($item['product_id']) && (int) $item['product_id'] === (int) $product->id;

            if ($sameKey || $sameProduct) {
                $item['quantity'] = max(1, (int) ($item['quantity'] ?? 0)) + $quantity;
                $found = true;
            }

            return $item;
        });

        if (! $found) {
            $items->push([
                'key' => $key,
                'product_id' => $product->id,
                'name' => $product->name,
                'image' => $product->primaryImagePath(),
                'quantity' => $quantity,
            ]);
        }

        $this->update(['items' => $items->values()->all()]);
    }

    public function toggleItemTaken(string $key): void
    {
        $items = collect($this->items ?? [])
            ->map(function (array $item) use ($key): array {
                if (($item['key'] ?? '') === $key) {
                    $item['taken'] = ! (bool) ($item['taken'] ?? false);
                }

                return $item;
            })
            ->values()
            ->all();

        $this->update(['items' => $items]);
    }
}
