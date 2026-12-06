<div class="share-print-root mx-auto max-w-3xl px-4 py-6 sm:px-6" @if (! $expired) wire:poll.3s.visible="refreshShare" @endif>
    <header class="mb-6 flex items-center justify-between gap-3 border-b border-[#E7DFCF] pb-4">
        <a href="{{ route('home') }}" class="flex items-center gap-2 min-w-0">
            <img src="/img/settings/logo.png" alt="Sundoritoma" class="h-10 w-auto object-contain">
            <span class="font-serif text-lg font-semibold truncate">Sundoritoma</span>
        </a>
        <a href="{{ config('seo.whatsapp_url') }}" target="_blank" rel="noopener noreferrer" class="shrink-0 text-sm font-medium text-[#7A6114] hover:underline">
            {{ __('storefront.helpline_label') }}: {{ config('seo.whatsapp_display') }}
        </a>
    </header>

    @if ($expired)
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-8 text-center">
            <h1 class="font-serif text-2xl font-semibold">{{ __('storefront.share_expired_title') }}</h1>
            <p class="mt-2 text-sm text-[#6B6459]">{{ __('storefront.share_expired_body') }}</p>
            <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                <a href="{{ route('home') }}"
                   class="inline-block rounded-full bg-[#8F7218] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#7A6114]">
                    {{ __('storefront.go_home') }}
                </a>
                <a href="{{ config('seo.whatsapp_url') }}" target="_blank" rel="noopener noreferrer"
                   class="inline-block rounded-full border border-[#C9A227] px-6 py-2.5 text-sm font-semibold text-[#7A6114] hover:bg-[#FAF6EF]">
                    {{ __('storefront.call_us') }}
                </a>
            </div>
        </div>
    @else
        <div class="mb-4">
            <h1 class="font-serif text-2xl font-semibold">{{ __('storefront.share_title') }}</h1>
            <p class="mt-1 text-sm text-[#6B6459]">{{ __('storefront.share_purpose') }}</p>
            @if ($share?->expires_at)
                <p class="mt-1 text-sm text-[#5C564C]">
                    {{ __('storefront.share_valid_until', ['date' => $share->expires_at->timezone('Asia/Dhaka')->format('d M Y, h:i A')]) }}
                </p>
            @endif
        </div>

        @if ($items === [])
            <div class="rounded-xl border border-[#EFE7D6] bg-white p-8 text-center">
                <p class="text-sm text-[#5C564C]">{{ __('storefront.share_empty') }}</p>
                <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                    <a href="{{ route('home') }}"
                       class="inline-block rounded-full bg-[#8F7218] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#7A6114]">
                        {{ __('storefront.go_home') }}
                    </a>
                    <a href="{{ config('seo.whatsapp_url') }}" target="_blank" rel="noopener noreferrer"
                       class="inline-block rounded-full border border-[#C9A227] px-6 py-2.5 text-sm font-semibold text-[#7A6114] hover:bg-[#FAF6EF]">
                        {{ __('storefront.call_us') }}
                    </a>
                </div>
            </div>
        @else
            @php
                $lineCount = count($items);
                $pcsCount = (int) collect($items)->sum('quantity');
            @endphp

            <div class="sticky top-0 z-10 -mx-4 mb-4 border-b border-[#E7DFCF] bg-[#FAF6EF]/95 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-xl sm:border sm:border-[#EFE7D6] sm:bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm font-medium tabular-nums text-[#1E1E1E]">
                        {{ __('storefront.share_lines_pcs', ['lines' => number_format($lineCount), 'pcs' => number_format($pcsCount)]) }}
                    </p>
                    <button type="button" onclick="window.print()"
                        class="share-no-print rounded-full border border-[#E0D6C2] bg-white px-4 py-1.5 text-xs font-semibold hover:bg-[#FAF6EF]">
                        {{ __('storefront.print_list') }}
                    </button>
                </div>
            </div>

            @if ($canManage)
                <div class="share-no-print mb-4 rounded-xl border border-[#EFE7D6] bg-white p-3 sm:p-4">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <select
                            wire:model.live="filterCategoryId"
                            aria-label="Category"
                            class="w-full sm:min-w-[160px] sm:flex-1 rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none"
                        >
                            <option value="">All categories</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                        <div class="flex items-center gap-2">
                            <input
                                type="number"
                                min="0"
                                wire:model.live.debounce.250ms="minPrice"
                                placeholder="Min ৳"
                                aria-label="Minimum price"
                                class="min-w-0 flex-1 sm:w-24 sm:flex-none rounded-lg border border-[#E0D6C2] px-2.5 py-2 text-sm tabular-nums focus:border-[#C9A227] focus:outline-none"
                            >
                            <input
                                type="number"
                                min="0"
                                wire:model.live.debounce.250ms="maxPrice"
                                placeholder="Max ৳"
                                aria-label="Maximum price"
                                class="min-w-0 flex-1 sm:w-24 sm:flex-none rounded-lg border border-[#E0D6C2] px-2.5 py-2 text-sm tabular-nums focus:border-[#C9A227] focus:outline-none"
                            >
                            <div class="flex shrink-0 items-center gap-1.5">
                                <label class="text-xs text-[#6B6459]">Qty</label>
                                <input
                                    type="number"
                                    min="1"
                                    max="999"
                                    wire:model="addQuantity"
                                    class="w-14 rounded-lg border border-[#E0D6C2] px-2 py-2 text-center text-sm tabular-nums focus:border-[#C9A227] focus:outline-none"
                                >
                            </div>
                        </div>
                    </div>
                    @if ($searchResults->isNotEmpty())
                        <div class="mt-2 max-h-72 overflow-y-auto divide-y divide-[#F1EADB] rounded-lg border border-[#E7DFCF] bg-[#FAF6EF]/50">
                            @foreach ($searchResults as $product)
                                @php
                                    $pImg = $product->primaryImagePath();
                                @endphp
                                <div wire:key="share-search-{{ $product->id }}" class="flex items-center justify-between gap-2 px-3 py-2">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        @if ($pImg)
                                            <img src="{{ \App\Support\StorefrontAssets::smallUrl($pImg) ?? \App\Support\StorefrontAssets::url($pImg) }}"
                                                alt="" class="h-10 w-10 shrink-0 rounded object-cover bg-[#FAF6EF]">
                                        @endif
                                        <div class="min-w-0">
                                            <div class="truncate text-xs font-semibold text-[#1E1E1E]">{{ $product->name }}</div>
                                            <div class="text-[11px] font-medium text-[#8C8474]">
                                                ৳{{ number_format((float) $product->price, 0) }}
                                            </div>
                                        </div>
                                    </div>
                                    <button type="button"
                                        wire:click="addProduct({{ $product->id }})"
                                        class="shrink-0 rounded-full bg-[#C9A227] px-3 py-1 text-xs font-semibold text-white hover:bg-[#b59020]">
                                        + Add
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    @elseif ($hasFilter)
                        <p class="mt-2 text-xs text-[#8C8474]">No matching products found.</p>
                    @endif
                </div>
            @endif

            <div class="space-y-3">
                @foreach ($items as $item)
                    @php
                        $sourceImage = $item['image'] ?? null;
                        $thumb = ! empty($sourceImage)
                            ? (\App\Support\StorefrontAssets::smallUrl($sourceImage)
                                ?? \App\Support\StorefrontAssets::variantUrl($sourceImage, 'xs')
                                ?? $sourceImage)
                            : null;
                        $large = ! empty($sourceImage)
                            ? (\App\Support\StorefrontAssets::largestAvailableUrl($sourceImage)
                                ?? \App\Support\StorefrontAssets::url($sourceImage)
                                ?? $sourceImage)
                            : null;
                        $isTaken = (bool) ($item['taken'] ?? false);
                    @endphp
                    <div wire:key="share-item-{{ $item['key'] }}"
                        class="flex {{ $canManage ? 'items-start' : 'items-center' }} gap-3 rounded-xl border p-3 sm:gap-4 sm:p-4 {{ $isTaken ? 'border-emerald-300 bg-emerald-50/40' : 'border-[#EFE7D6] bg-white' }}">
                        <div class="{{ $canManage ? 'h-20 w-20 sm:h-24 sm:w-24' : 'h-28 w-28 sm:h-32 sm:w-32' }} shrink-0 overflow-hidden rounded-lg border border-[#E7DFCF] bg-[#FAF6EF]">
                            @if ($thumb && $large)
                                <button type="button"
                                    class="h-full w-full cursor-zoom-in p-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#C9A227]"
                                    title="{{ __('storefront.share_enlarge_image') }}"
                                    aria-label="{{ __('storefront.share_enlarge_image') }}"
                                    @click="$dispatch('open-product-image', {
                                        imageUrl: @js($large),
                                        productName: @js($item['name'] ?? ''),
                                        productUrl: ''
                                    })">
                                    <img src="{{ $thumb }}"
                                        alt="{{ $item['name'] ?? '' }}"
                                        class="pointer-events-none h-full w-full object-cover"
                                        loading="lazy"
                                        decoding="async">
                                </button>
                            @elseif ($thumb)
                                <img src="{{ $thumb }}"
                                    alt="{{ $item['name'] ?? '' }}"
                                    class="h-full w-full object-cover"
                                    loading="lazy"
                                    decoding="async">
                            @else
                                <div class="flex h-full w-full items-center justify-center text-[10px] text-[#5C564C]">
                                    {{ __('storefront.share_no_img') }}
                                </div>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1">
                            @if ($canManage)
                                <p class="line-clamp-3 text-sm font-medium text-[#1E1E1E]" title="{{ $item['name'] ?? '' }}">
                                    {{ $item['name'] ?? '' }}
                                </p>
                                <div class="share-no-print mt-2 inline-flex items-center overflow-hidden rounded-lg border border-[#E0D6C2] bg-[#FAF6EF]">
                                    <button type="button"
                                        wire:click="adjustQuantity('{{ $item['key'] }}', -1)"
                                        class="px-2.5 py-1 text-sm font-semibold text-[#1E1E1E] hover:bg-[#EFE7D6]"
                                        aria-label="Decrease quantity">−</button>
                                    <input
                                        type="number"
                                        min="1"
                                        max="999"
                                        value="{{ (int) ($item['quantity'] ?? 1) }}"
                                        x-on:change="$wire.setQuantity('{{ $item['key'] }}', Math.max(1, parseInt($event.target.value || '1', 10)))"
                                        class="w-12 border-x border-[#E0D6C2] bg-white py-1 text-center text-sm font-semibold tabular-nums text-[#1E1E1E] focus:outline-none"
                                    >
                                    <button type="button"
                                        wire:click="adjustQuantity('{{ $item['key'] }}', 1)"
                                        class="px-2.5 py-1 text-sm font-semibold text-[#1E1E1E] hover:bg-[#EFE7D6]"
                                        aria-label="Increase quantity">+</button>
                                </div>
                                <p class="hidden print:block mt-1 text-xl font-semibold tabular-nums text-[#1E1E1E]">
                                    &times;{{ number_format((int) ($item['quantity'] ?? 0)) }}
                                </p>
                            @else
                                <p class="text-3xl font-bold tabular-nums text-[#1E1E1E] sm:text-4xl">
                                    &times;{{ number_format((int) ($item['quantity'] ?? 0)) }}
                                </p>
                            @endif
                        </div>

                        <div class="flex shrink-0 flex-col items-end gap-2">
                            @if ($isTaken)
                                <span class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-bold text-white shadow-xs">
                                    <span>নেয়া হয়েছে</span>
                                    <button type="button"
                                        wire:click="toggleTaken('{{ $item['key'] }}')"
                                        class="share-no-print inline-flex h-4 w-4 items-center justify-center rounded-full bg-emerald-800/70 text-[10px] leading-none text-white hover:bg-emerald-900"
                                        title="Undo"
                                        aria-label="Undo taken">&times;</button>
                                </span>
                            @else
                                <button type="button"
                                    wire:click="toggleTaken('{{ $item['key'] }}')"
                                    class="share-no-print inline-flex h-9 w-9 items-center justify-center rounded-lg border border-emerald-300 bg-emerald-50 text-base font-bold text-emerald-700 hover:bg-emerald-600 hover:text-white transition"
                                    title="Mark as taken"
                                    aria-label="Mark as taken">✓</button>
                            @endif

                            @if ($canManage)
                                <button type="button"
                                    wire:click="removeRow('{{ $item['key'] }}')"
                                    wire:confirm="{{ __('storefront.share_remove_confirm') }}"
                                    class="share-no-print rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                    {{ __('storefront.delete') }}
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    @endif
</div>
