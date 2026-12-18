<x-storefront.shell>
    <x-seo.json-ld :data="\App\Support\JsonLd::categoryBreadcrumb($category)" />

    <div class="mx-auto max-w-6xl px-4 py-4">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
            <nav class="min-w-0 text-xs text-[#5C564C]" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" wire:navigate class="hover:text-[#7A6114]">{{ __('storefront.breadcrumb_home') }}</a>
                <span class="mx-2">/</span>
                <span class="text-[#1E1E1E]">{{ $category->name }}</span>
            </nav>

            <div class="flex shrink-0 flex-wrap items-center gap-2 text-xs text-[#6B6459]">
                <label class="inline-flex cursor-pointer select-none items-center gap-1.5">
                    <input type="checkbox" wire:model.live="inStockOnly"
                        class="size-3.5 rounded border-[#E0D6C2] text-[#7A6114] focus:ring-[#8F7218]">
                    {{ __('storefront.in_stock_only') }}
                </label>
                @if (! empty($inStockOnly) || ! empty($selectedTags))
                    <button type="button" wire:click="clearFilters"
                        class="text-xs text-[#7A6114] hover:underline">
                        {{ __('storefront.clear_filters') }}
                    </button>
                @endif
                <div>
                    <label for="sort" class="sr-only">{{ __('storefront.sort_products') }}</label>
                    <select id="sort" wire:model.live="sort"
                        class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-xs focus:border-[#8F7218] focus:outline-none focus:ring-1 focus:ring-[#8F7218]">
                        <option value="featured">{{ __('storefront.sort_featured') }}</option>
                        <option value="newest">{{ __('storefront.sort_newest') }}</option>
                        <option value="price_asc">{{ __('storefront.sort_price_asc') }}</option>
                        <option value="price_desc">{{ __('storefront.sort_price_desc') }}</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="mb-5">
            <h1 class="font-serif text-3xl font-semibold">{{ $category->name }}</h1>
            @if ($category->headline)
                <p class="mt-2 max-w-2xl text-[#6B6459]">{{ $category->headline }}</p>
            @endif
        </div>

        <x-storefront.tag-filter-bar
            :tag-groups="$tagGroups"
            :available-tags-by-group="$availableTagsByGroup"
            :selected-tags="$selectedTags"
        />

        @if ($products->isEmpty())
            <div class="rounded-xl border border-dashed border-[#D8CDB6] p-10 text-center text-[#6B6459]">
                @if (! empty($inStockOnly) || ! empty($selectedTags))
                    {{ __('storefront.no_products_filtered') }}
                @else
                    {{ __('storefront.no_products_category') }}
                @endif
            </div>
        @else
            <div class="grid grid-cols-2 gap-5 md:grid-cols-4">
                @foreach ($products as $product)
                    <div wire:key="category-product-{{ $product->id }}">
                        <x-storefront.product-card :product="$product" />
                    </div>
                @endforeach
            </div>

            @if ($hasMore)
                <div class="mt-8 mb-8 flex flex-col items-center gap-3"
                    wire:intersect="loadMore"
                    data-category-load-more>
                    <button type="button"
                        wire:click="loadMore"
                        wire:loading.attr="disabled"
                        wire:target="loadMore"
                        class="rounded-full border border-[#E0D6C2] bg-white px-4 py-2 text-sm text-[#5C564C] hover:border-[#C9A227] hover:text-[#7A6114] disabled:opacity-60">
                        <span wire:loading.remove wire:target="loadMore">{{ __('storefront.load_more') }}</span>
                        <span wire:loading wire:target="loadMore">{{ __('storefront.loading_more') }}</span>
                    </button>
                </div>
            @endif
        @endif
    </div>
</x-storefront.shell>
