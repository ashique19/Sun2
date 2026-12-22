<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\ProductTag;
use App\Support\ProductTagGroups;
use App\Support\Seo;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class StorefrontShop extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $q = '';

    #[Url(as: 'sort')]
    public string $sort = 'featured';

    #[Url(as: 'stock')]
    public bool $inStockOnly = false;

    /** @var list<string> */
    #[Url(as: 'tags')]
    public array $selectedTags = [];

    #[Url(as: 'min')]
    public string $minPrice = '';

    #[Url(as: 'max')]
    public string $maxPrice = '';

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    public function updatedInStockOnly(): void
    {
        $this->resetPage();
    }

    public function updatedMinPrice(): void
    {
        $this->resetPage();
    }

    public function updatedMaxPrice(): void
    {
        $this->resetPage();
    }

    public function toggleTag(string $slug): void
    {
        $slug = trim($slug);
        if ($slug === '') {
            return;
        }

        if (in_array($slug, $this->selectedTags, true)) {
            $this->selectedTags = array_values(array_filter(
                $this->selectedTags,
                static fn (string $s): bool => $s !== $slug,
            ));
        } else {
            $this->selectedTags[] = $slug;
        }

        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->q = '';
        $this->inStockOnly = false;
        $this->selectedTags = [];
        $this->minPrice = '';
        $this->maxPrice = '';
        $this->sort = 'featured';
        $this->resetPage();
    }

    public function title(): string
    {
        if ($this->q !== '') {
            return 'Search: '.$this->q.' - Sundoritoma';
        }

        return 'Shop - Sundoritoma';
    }

    public function render()
    {
        $query = Product::query()
            ->with([
                'category:id,name,slug',
                'listingImage',
            ])
            ->published()
            ->when($this->q !== '', fn ($q) => $q->searchTerm($this->q))
            ->when($this->inStockOnly, fn ($q) => $q->where('stock_quantity', '>', 0))
            ->when(is_numeric($this->minPrice) && (float) $this->minPrice >= 0, fn ($q) => $q->where('price', '>=', (float) $this->minPrice))
            ->when(is_numeric($this->maxPrice) && (float) $this->maxPrice >= 0, fn ($q) => $q->where('price', '<=', (float) $this->maxPrice));

        if ($this->selectedTags !== []) {
            $selectedByGroup = ProductTag::query()
                ->active()
                ->whereIn('slug', $this->selectedTags)
                ->get(['id', 'group'])
                ->groupBy('group');

            foreach ($selectedByGroup as $groupTags) {
                $ids = $groupTags->pluck('id')->all();
                $query->whereHas('tags', fn (Builder $q) => $q->whereIn('product_tags.id', $ids));
            }
        }

        $products = $query
            ->when($this->sort === 'price_asc', fn ($q) => $q->orderBy('price'))
            ->when($this->sort === 'price_desc', fn ($q) => $q->orderByDesc('price'))
            ->when($this->sort === 'newest', fn ($q) => $q->orderByDesc('id'))
            ->when($this->sort === 'featured', fn ($q) => $q->orderBy('display_order')->orderByDesc('id'))
            ->paginate(24);

        $availableTagsByGroup = ProductTag::query()
            ->active()
            ->whereHas('products', fn (Builder $q) => $q->published())
            ->orderBy('group')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'group', 'name', 'slug'])
            ->groupBy('group');

        $isFaceted = $this->q !== '' || $this->sort !== 'featured' || $this->inStockOnly || $this->selectedTags !== [] || $this->minPrice !== '' || $this->maxPrice !== '';
        $seoCanonical = (! $isFaceted && $products->currentPage() > 1)
            ? route('shop', ['page' => $products->currentPage()])
            : route('shop');

        return view('livewire.storefront-shop', [
            'products' => $products,
            'tagGroups' => ProductTagGroups::all(),
            'availableTagsByGroup' => $availableTagsByGroup,
        ])
            ->title($this->title())
            ->layoutData([
                'seoDescription' => Seo::description(
                    $this->q !== ''
                        ? 'Search results for “'.$this->q.'” at Sundoritoma.'
                        : 'Browse high-quality handmade jewellery from Sundoritoma. Cash on delivery and home delivery all over Bangladesh.',
                ),
                'seoCanonical' => $seoCanonical,
                'seoType' => 'website',
                'seoRobots' => $isFaceted ? 'noindex, follow' : null,
            ]);
    }
}
