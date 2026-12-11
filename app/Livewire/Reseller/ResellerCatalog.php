<?php

namespace App\Livewire\Reseller;

use App\Models\Category;
use App\Models\Product;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Product Catalog — Reseller')]
#[Layout('components.layouts.reseller')]
class ResellerCatalog extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $categoryId = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryId(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $term = trim($this->search);

        $products = Product::query()
            ->where('is_published', true)
            ->where('stock_quantity', '>', 0)
            ->with([
                'category:id,name',
                'images' => fn ($q) => $q->where('is_admin_only', false)->orderByDesc('is_primary')->orderBy('sort_order')->limit(1),
            ])
            ->when($this->categoryId !== '', fn ($q) => $q->where('category_id', (int) $this->categoryId))
            ->when($term !== '', function ($q) use ($term): void {
                $q->where(function ($inner) use ($term): void {
                    $inner->where('name', 'like', '%'.$term.'%')
                        ->orWhere('sku', 'like', '%'.$term.'%');
                });
            })
            ->orderByDesc('id')
            ->paginate(24);

        return view('livewire.reseller.reseller-catalog', [
            'products' => $products,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
