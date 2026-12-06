<?php

namespace App\Livewire;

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

    public string $productSearch = '';

    public int $addQuantity = 1;

    public function mount(string $token): void
    {
        $this->token = $token;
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
        $this->productSearch = '';
        $this->addQuantity = 1;
    }

    public function render()
    {
        $canManage = $this->canManageList();
        $term = trim($this->productSearch);
        $searchResults = ($canManage && ! $this->expired && $term !== '')
            ? Product::query()
                ->with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')->limit(1)])
                ->where(function ($q) use ($term): void {
                    $q->where('name', 'like', '%'.$term.'%')
                        ->orWhere('sku', 'like', '%'.$term.'%');
                })
                ->orderByDesc('id')
                ->limit(8)
                ->get(['id', 'name', 'sku', 'price'])
            : collect();

        return view('livewire.public-product-share', [
            'items' => $this->share?->items ?? [],
            'canManage' => $canManage,
            'searchResults' => $searchResults,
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
    }
}
