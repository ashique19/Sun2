<?php

namespace App\Livewire;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductShareList;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class PublicProductShare extends Component
{
    public string $token = '';

    public ?ProductShareList $share = null;

    public bool $expired = false;

    public string $filterCategoryId = '';

    public string $minPrice = '';

    public string $maxPrice = '';

    public int $addQuantity = 1;

    public string $lastSyncedStamp = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->loadShare();
    }

    public function refreshShare(): void
    {
        if ($this->expired) {
            $this->skipRender();

            return;
        }

        $stamp = (string) (ProductShareList::query()->where('token', $this->token)->value('updated_at') ?? '');
        if ($stamp !== '' && $stamp === $this->lastSyncedStamp) {
            $this->skipRender();

            return;
        }

        $this->loadShare();
    }

    public function removeRow(string $key): void
    {
        if (! $this->canManageList()) {
            return;
        }

        $this->loadShare();

        if (! $this->share || $this->expired) {
            return;
        }

        $this->share->removeItem($key);
        $this->share->refresh();
    }

    public function toggleTaken(string $key): void
    {
        $this->loadShare();

        if (! $this->share || $this->expired) {
            return;
        }

        $this->share->toggleItemTaken($key);
        $this->share->refresh();
    }

    public function adjustQuantity(string $key, int $delta): void
    {
        if (! $this->canManageList()) {
            return;
        }

        $this->loadShare();

        if (! $this->share || $this->expired) {
            return;
        }

        $current = collect($this->share->items ?? [])
            ->first(fn (array $item): bool => ($item['key'] ?? '') === $key);

        if (! is_array($current)) {
            return;
        }

        $next = max(1, ((int) ($current['quantity'] ?? 1)) + $delta);
        $this->share->updateItemQuantity($key, $next);
        $this->share->refresh();
    }

    public function setQuantity(string $key, int $quantity): void
    {
        if (! $this->canManageList()) {
            return;
        }

        $this->loadShare();

        if (! $this->share || $this->expired) {
            return;
        }

        $this->share->updateItemQuantity($key, max(1, $quantity));
        $this->share->refresh();
    }

    public function addProduct(int $productId): void
    {
        if (! $this->canManageList()) {
            return;
        }

        $this->loadShare();

        if (! $this->share || $this->expired) {
            return;
        }

        $product = Product::query()
            ->with('images')
            ->find($productId);

        if (! $product) {
            return;
        }

        $this->share->addProduct($product, max(1, $this->addQuantity));
        $this->share->refresh();
        $this->addQuantity = 1;
    }

    public function render()
    {
        $canManage = $this->canManageList();
        $categoryId = trim($this->filterCategoryId);
        $min = trim($this->minPrice);
        $max = trim($this->maxPrice);
        $hasFilter = $categoryId !== '' || $min !== '' || $max !== '';

        $categories = ($canManage && ! $this->expired)
            ? Category::query()->orderBy('name')->get(['id', 'name'])
            : collect();

        $searchResults = ($canManage && ! $this->expired && $hasFilter)
            ? Product::query()
                ->with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')->limit(1)])
                ->when($categoryId !== '', fn ($q) => $q->where('category_id', (int) $categoryId))
                ->when($min !== '' && is_numeric($min), fn ($q) => $q->where('price', '>=', (float) $min))
                ->when($max !== '' && is_numeric($max), fn ($q) => $q->where('price', '<=', (float) $max))
                ->orderBy('price')
                ->orderByDesc('id')
                ->limit(24)
                ->get(['id', 'name', 'sku', 'price'])
            : collect();

        return view('livewire.public-product-share', [
            'items' => $this->share?->items ?? [],
            'canManage' => $canManage,
            'categories' => $categories,
            'searchResults' => $searchResults,
            'hasFilter' => $hasFilter,
        ])->title($this->expired ? __('storefront.share_expired_title') : __('storefront.share_title'));
    }

    private function canManageList(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->canAccessAdmin();
    }

    private function loadShare(): void
    {
        $this->share = ProductShareList::query()->where('token', $this->token)->first();
        $this->expired = ! $this->share || $this->share->isExpired();
        $this->lastSyncedStamp = (string) ($this->share?->updated_at ?? '');
    }
}
