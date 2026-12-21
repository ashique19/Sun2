@php
    $thumb = $product->images->first()?->path;
    $thumbPreview = $thumb
        ? (\App\Support\StorefrontAssets::mediumUrl($thumb) ?? \App\Support\StorefrontAssets::url($thumb))
        : null;
    $thumbLarge = $thumb
        ? (\App\Support\StorefrontAssets::largestAvailableUrl($thumb) ?? \App\Support\StorefrontAssets::url($thumb))
        : null;

    $sellingPrice = (float) $product->price;
    $unitCost = (float) $product->effectiveUnitCost();
    $netProfit = $sellingPrice - $unitCost;
    $marginPct = $sellingPrice > 0 ? round(($netProfit / $sellingPrice) * 100, 1) : null;

    $hasActiveMonths = collect($rows)->contains(
        fn (array $row): bool => $row['sales_volume'] > 0 || $row['delivered_volume'] > 0
    );
@endphp

<div
    x-data="{
        lightboxSrc: null,
        lightboxAlt: '',
        filtersOpen: false,
        mediaTab: 'photos',
        monthRange: @js($hasActiveMonths ? 'active' : '12m')
    }"
    @keydown.escape.window="lightboxSrc = null; filtersOpen = false">

    {{-- Compact Header --}}
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="flex items-start gap-3 min-w-0">
            @if ($thumbPreview && $thumbLarge)
                <button type="button"
                    @click="lightboxSrc = @js($thumbLarge); lightboxAlt = @js($product->name)"
                    class="shrink-0 rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] p-0 overflow-hidden hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#C9A227]"
                    aria-label="View product image larger">
                    <img src="{{ $thumbPreview }}" alt="" class="h-14 w-14 sm:h-16 sm:w-16 object-cover">
                </button>
            @endif
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('admin.products', $listFilters->queryParameters()) }}" wire:navigate class="text-xs font-medium text-[#C9A227] hover:underline">&larr; Products</a>
                    <span @class([
                        'inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium',
                        'bg-emerald-50 text-emerald-700' => $product->is_published,
                        'bg-[#FAF6EF] text-[#8C8474]' => ! $product->is_published,
                    ])>
                        {{ $product->is_published ? 'Published' : 'Draft' }}
                    </span>
                </div>
                <h1 class="font-serif text-xl sm:text-2xl font-semibold mt-0.5 truncate">{{ $product->name }}</h1>
                <p class="mt-0.5 text-xs sm:text-sm text-[#6B6459] truncate">
                    {{ $product->sku ?: $product->slug }}
                    @if ($product->category)
                        · {{ $product->category->name }}
                    @endif
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 shrink-0">
            <x-admin.product-neighbor-nav :product="$product" route-name="admin.products.show" />
            <x-admin.product-list-filters-toggle :filters="$listFilters" />
            <a href="{{ route('product.show', $product) }}"
                target="_blank"
                rel="noopener noreferrer"
                data-storefront-product-link
                class="rounded-lg border border-[#C9A227] px-2.5 py-1.5 sm:px-3.5 sm:py-2 text-xs sm:text-sm font-medium text-[#C9A227] hover:bg-[#FAF6EF]"
                title="Open this product on the storefront">
                <span class="hidden sm:inline">View on store</span><span class="sm:hidden">Store</span> ↗
            </a>
            <button type="button"
                wire:click="duplicateProduct"
                wire:loading.attr="disabled"
                wire:target="duplicateProduct"
                class="rounded-lg border border-[#E0D6C2] bg-white px-2.5 py-1.5 sm:px-3.5 sm:py-2 text-xs sm:text-sm font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E] disabled:opacity-60">
                <span wire:loading.remove wire:target="duplicateProduct">Duplicate</span>
                <span wire:loading wire:target="duplicateProduct">…</span>
            </button>
            <a href="{{ route('admin.products.edit', $product) }}" wire:navigate
                title="Edit product"
                aria-label="Edit product"
                class="inline-flex h-8 w-8 sm:h-9 sm:w-9 items-center justify-center rounded-lg bg-[#C9A227] text-white hover:bg-[#b89220]">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                    <path d="M2.695 14.763l-1.262 3.154a.5.5 0 00.65.65l3.155-1.262a4 4 0 001.343-.885L17.5 5.5a2.121 2.121 0 00-3-3L3.58 13.42a4 4 0 00-.885 1.343z" />
                </svg>
            </a>
        </div>
    </div>

    <x-admin.product-list-filters
        :categories="$categories"
        :filters="$listFilters"
        collapsible
        icon-toggle
    />

    {{-- Overview: Pricing & Catalog + Tabbed Media Hub --}}
    <div class="grid items-start gap-4 sm:gap-5 xl:grid-cols-3 mb-6">
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-5 xl:col-span-2 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-semibold text-[#2E2922]">Pricing &amp; Catalog</h2>
                <span class="text-xs text-[#8C8474]">ID #{{ $product->id }}</span>
            </div>

            {{-- Primary 4-stat highlight strip --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <div class="rounded-lg border border-[#EFE7D6] bg-[#FAF6EF]/60 px-3 py-2.5">
                    <p class="text-[11px] uppercase tracking-wide text-[#8C8474]">Price</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-[#2E2922]">&#2547; {{ number_format($sellingPrice, 0) }}</p>
                </div>
                <div class="rounded-lg border border-[#EFE7D6] bg-[#FAF6EF]/60 px-3 py-2.5">
                    <p class="text-[11px] uppercase tracking-wide text-[#8C8474]">Unit cost</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-[#2E2922]">&#2547; {{ number_format($unitCost, 0) }}</p>
                </div>
                <div class="rounded-lg border border-[#EFE7D6] bg-[#FAF6EF]/60 px-3 py-2.5">
                    <p class="text-[11px] uppercase tracking-wide text-[#8C8474]">Est. profit</p>
                    <p @class([
                        'mt-0.5 text-lg font-semibold tabular-nums',
                        'text-emerald-700' => $netProfit > 0,
                        'text-rose-600' => $netProfit < 0,
                        'text-[#2E2922]' => $netProfit == 0,
                    ])>
                        &#2547; {{ number_format($netProfit, 0) }}
                        @if ($marginPct !== null)
                            <span class="text-xs font-normal text-[#8C8474]">({{ $marginPct }}%)</span>
                        @endif
                    </p>
                </div>
                <div class="rounded-lg border border-[#EFE7D6] bg-[#FAF6EF]/60 px-3 py-2.5">
                    <p class="text-[11px] uppercase tracking-wide text-[#8C8474]">Stock</p>
                    <p @class([
                        'mt-0.5 text-lg font-semibold tabular-nums',
                        'text-rose-600' => (int) $product->stock_quantity <= 0,
                        'text-[#2E2922]' => (int) $product->stock_quantity > 0,
                    ])>{{ number_format((int) $product->stock_quantity) }}</p>
                </div>
            </div>

            {{-- Secondary details --}}
            <dl class="grid grid-cols-2 sm:grid-cols-3 gap-x-4 gap-y-3 text-sm pt-1">
                <div>
                    <dt class="text-xs text-[#8C8474]">Regular price</dt>
                    <dd class="mt-0.5 font-medium tabular-nums">
                        @if ($product->compare_at_price !== null)
                            &#2547; {{ number_format((float) $product->compare_at_price, 0) }}
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-[#8C8474]">Main cost</dt>
                    <dd class="mt-0.5 font-medium tabular-nums">&#2547; {{ number_format((float) $product->purchase_price, 0) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-[#8C8474]">Reseller commission</dt>
                    <dd class="mt-0.5 font-medium tabular-nums">&#2547; {{ number_format((float) $product->commission, 0) }} / unit</dd>
                </div>
                <div>
                    <dt class="text-xs text-[#8C8474]">Max discount</dt>
                    <dd class="mt-0.5 font-medium tabular-nums">
                        @if ($product->max_discount !== null)
                            &#2547; {{ number_format((float) $product->max_discount, 0) }}
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-[#8C8474]">Category</dt>
                    <dd class="mt-0.5 font-medium">{{ $product->category?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-[#8C8474]">SKU</dt>
                    <dd class="mt-0.5 font-medium">{{ $product->sku ?: '—' }}</dd>
                </div>
            </dl>

            @if ($product->tags->isNotEmpty())
                <div class="border-t border-[#EFE7D6] pt-3">
                    <p class="text-xs text-[#8C8474] mb-1.5">Tags</p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($product->tags as $tag)
                            <span class="inline-flex items-center rounded-full border border-[#E7DFCF] bg-[#FAF6EF] px-2.5 py-0.5 text-xs font-medium text-[#6B6459]">
                                {{ $tag->name }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        {{-- Tabbed Media Hub --}}
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-5">
            <div class="mb-3 flex items-center justify-between gap-2">
                <div class="inline-flex rounded-lg border border-[#EFE7D6] bg-[#FAF6EF] p-0.5 text-xs font-medium">
                    <button type="button"
                        @click="mediaTab = 'photos'"
                        :class="mediaTab === 'photos' ? 'bg-white text-[#2E2922] shadow-xs' : 'text-[#8C8474] hover:text-[#2E2922]'"
                        class="rounded-md px-2.5 py-1 transition">
                        Photos ({{ $product->images->count() }})
                    </button>
                    <button type="button"
                        @click="mediaTab = 'priced'"
                        :class="mediaTab === 'priced' ? 'bg-white text-[#2E2922] shadow-xs' : 'text-[#8C8474] hover:text-[#2E2922]'"
                        class="rounded-md px-2.5 py-1 transition">
                        Priced image
                    </button>
                    @if ($product->video_path)
                        <button type="button"
                            @click="mediaTab = 'video'"
                            :class="mediaTab === 'video' ? 'bg-white text-[#2E2922] shadow-xs' : 'text-[#8C8474] hover:text-[#2E2922]'"
                            class="rounded-md px-2.5 py-1 transition">
                            Video
                        </button>
                    @endif
                </div>
                <a href="{{ route('admin.products.edit', $product) }}" wire:navigate
                    class="text-xs font-medium text-[#C9A227] hover:underline">
                    Manage
                </a>
            </div>

            <div x-show="mediaTab === 'photos'">
                @if ($product->images->isEmpty())
                    <p class="text-sm text-[#8C8474]">No images.</p>
                @else
                    <div class="grid grid-cols-3 gap-2">
                        @foreach ($product->images as $image)
                            @php
                                $preview = \App\Support\StorefrontAssets::mediumUrl($image->path)
                                    ?? \App\Support\StorefrontAssets::url($image->path);
                                $large = \App\Support\StorefrontAssets::largestAvailableUrl($image->path)
                                    ?? \App\Support\StorefrontAssets::url($image->path);
                            @endphp
                            @if ($preview && $large)
                                <button type="button"
                                    @click="lightboxSrc = @js($large); lightboxAlt = @js($image->alt ?: $product->name)"
                                    class="aspect-square w-full overflow-hidden rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] p-0 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#C9A227]"
                                    aria-label="View image larger">
                                    <img src="{{ $preview }}" alt="{{ $image->alt }}"
                                        class="h-full w-full object-cover">
                                </button>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>

            <div x-show="mediaTab === 'priced'" x-cloak>
                @if ($product->priced_image_path)
                    @php
                        $pricedUrl = \App\Support\StorefrontAssets::url($product->priced_image_path);
                    @endphp
                    @if ($pricedUrl)
                        <button type="button"
                            @click="lightboxSrc = @js($pricedUrl); lightboxAlt = @js('Priced image for '.$product->name)"
                            class="w-full overflow-hidden rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] p-0 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#C9A227]"
                            aria-label="View priced image larger">
                            <img src="{{ $pricedUrl }}"
                                alt="Priced image for {{ $product->name }}"
                                class="max-h-64 w-full object-contain">
                        </button>
                    @endif
                @else
                    <p class="text-sm text-[#8C8474]">None yet. Create one from Edit product.</p>
                @endif
            </div>

            @if ($product->video_path)
                <div x-show="mediaTab === 'video'" x-cloak>
                    <video
                        src="{{ asset(ltrim((string) $product->video_path, '/')) }}"
                        controls
                        muted
                        loop
                        playsinline
                        class="max-h-64 w-full rounded-lg border border-[#E7DFCF] bg-black"></video>
                </div>
            @endif
        </div>
    </div>

    {{-- Analytics KPIs --}}
    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="font-semibold text-[#2E2922]">Analytics</h2>
        <p class="text-xs text-[#8C8474]">Reseller sales, delivery, and placement channel mix.</p>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4">
            <p class="text-[11px] uppercase tracking-wide text-[#8C8474]">Orders</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($summary['order_count']) }}</p>
        </div>
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4">
            <p class="text-[11px] uppercase tracking-wide text-[#8C8474]">Units sold</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($summary['sales_volume']) }}</p>
            <p class="mt-0.5 text-xs text-[#8C8474]">&#2547; {{ number_format($summary['sales_value'], 0) }}</p>
        </div>
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4">
            <p class="text-[11px] uppercase tracking-wide text-[#8C8474]">Delivered</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($summary['delivered_volume']) }}</p>
            <p class="mt-0.5 text-xs text-[#8C8474]">
                Kept units
                · {{ $summary['delivered_pct'] === null ? '—' : number_format($summary['delivered_pct'], 1).'%' }}
                · &#2547; {{ number_format($summary['delivered_value'], 0) }}
            </p>
        </div>
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4">
            <p class="text-[11px] uppercase tracking-wide text-[#8C8474]">Commission paid</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">&#2547; {{ number_format($summary['commission_earned'], 0) }}</p>
            <p class="mt-0.5 text-xs text-[#8C8474]">Returned {{ number_format($summary['returned_volume']) }} units</p>
        </div>
    </div>

    @if ($channels !== [])
        <div class="rounded-xl border border-[#EFE7D6] bg-white overflow-hidden mb-5">
            <div class="px-4 py-3 border-b border-[#E7DFCF]">
                <h3 class="font-medium text-sm">By placement channel</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-[#FAF6EF] text-left text-[#6B6459]">
                        <tr>
                            <th class="px-4 py-2.5 font-medium">Channel</th>
                            <th class="px-4 py-2.5 font-medium text-right">Units</th>
                            <th class="px-4 py-2.5 font-medium text-right">Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E7DFCF]">
                        @foreach ($channels as $channel)
                            <tr class="hover:bg-[#FAF6EF]/50">
                                <td class="px-4 py-2.5">{{ $channel['label'] }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ number_format($channel['volume']) }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">&#2547; {{ number_format($channel['value'], 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Monthly Performance with Active / 12m / 48m filter --}}
    <div class="rounded-xl border border-[#EFE7D6] bg-white overflow-hidden">
        <div class="px-4 py-3 border-b border-[#E7DFCF] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="font-medium text-sm">Monthly performance</h3>
                <p class="text-xs text-[#8C8474]">Filter between active months, last 12 months, or all 48 months</p>
            </div>
            <div class="inline-flex rounded-lg border border-[#EFE7D6] bg-[#FAF6EF] p-0.5 text-xs font-medium">
                <button type="button"
                    @click="monthRange = 'active'"
                    :class="monthRange === 'active' ? 'bg-white text-[#2E2922] shadow-xs' : 'text-[#8C8474] hover:text-[#2E2922]'"
                    class="rounded-md px-2.5 py-1 transition">
                    Active
                </button>
                <button type="button"
                    @click="monthRange = '12m'"
                    :class="monthRange === '12m' ? 'bg-white text-[#2E2922] shadow-xs' : 'text-[#8C8474] hover:text-[#2E2922]'"
                    class="rounded-md px-2.5 py-1 transition">
                    12m
                </button>
                <button type="button"
                    @click="monthRange = '48m'"
                    :class="monthRange === '48m' ? 'bg-white text-[#2E2922] shadow-xs' : 'text-[#8C8474] hover:text-[#2E2922]'"
                    class="rounded-md px-2.5 py-1 transition">
                    48m
                </button>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-[#FAF6EF] text-left text-[#6B6459]">
                    <tr>
                        <th class="px-4 py-2.5 font-medium">Month</th>
                        <th class="px-4 py-2.5 font-medium text-right">Sales volume</th>
                        <th class="px-4 py-2.5 font-medium text-right">Sales value</th>
                        <th class="px-4 py-2.5 font-medium text-right">Delivered volume</th>
                        <th class="px-4 py-2.5 font-medium text-right">Delivered value</th>
                        <th class="px-4 py-2.5 font-medium text-right">Delivered %</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E7DFCF]">
                    @if (! $hasActiveMonths)
                        <tr x-show="monthRange === 'active'">
                            <td colspan="6" class="px-4 py-6 text-center text-xs text-[#8C8474]">
                                No monthly sales recorded yet. Switch to 12m or 48m to view the full timeline.
                            </td>
                        </tr>
                    @endif
                    @foreach ($rows as $index => $row)
                        @php
                            $isActiveRow = $row['sales_volume'] > 0 || $row['delivered_volume'] > 0;
                            $isWithin12m = $index < 12;
                        @endphp
                        <tr
                            x-show="monthRange === '48m' || (monthRange === '12m' && @js($isWithin12m)) || (monthRange === 'active' && @js($isActiveRow))"
                            @class(['hover:bg-[#FAF6EF]/50', 'bg-[#FAF6EF]/30' => ! $isActiveRow])>
                            <td class="px-4 py-2.5 font-medium whitespace-nowrap">{{ $row['label'] }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums">{{ number_format($row['sales_volume']) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums">&#2547; {{ number_format($row['sales_value'], 0) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums">{{ number_format($row['delivered_volume']) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums">&#2547; {{ number_format($row['delivered_value'], 0) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums">
                                {{ $row['delivered_pct'] === null ? '—' : number_format($row['delivered_pct'], 1).'%' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-[#FAF6EF] font-semibold">
                    <tr>
                        <td class="px-4 py-3">48-month total</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ number_format($monthTotals['sales_volume']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">&#2547; {{ number_format($monthTotals['sales_value'], 0) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ number_format($monthTotals['delivered_volume']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">&#2547; {{ number_format($monthTotals['delivered_value'], 0) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ $monthTotals['delivered_pct'] === null ? '—' : number_format($monthTotals['delivered_pct'], 1).'%' }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div wire:ignore>
        <template x-teleport="body">
            <div
                x-show="lightboxSrc"
                x-cloak
                class="fixed inset-0 z-[90] flex items-center justify-center bg-black/75 p-4"
                @click.self="lightboxSrc = null"
                role="dialog"
                aria-modal="true"
                aria-label="Enlarged product image">
                <button type="button"
                    @click="lightboxSrc = null"
                    class="absolute right-4 top-4 rounded-full bg-white/95 px-3 py-1.5 text-sm font-medium text-[#1E1E1E] hover:bg-white"
                    aria-label="Close enlarged image">
                    Close
                </button>
                <img
                    x-show="lightboxSrc"
                    :src="lightboxSrc"
                    :alt="lightboxAlt"
                    class="max-h-[90vh] max-w-[95vw] rounded-lg object-contain shadow-2xl"
                    @click.stop>
            </div>
        </template>
    </div>
</div>
