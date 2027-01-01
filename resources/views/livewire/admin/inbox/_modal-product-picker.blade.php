    @if ($composerProductPickerOpen || $pricedSendMessage)
        @php
            $productPickerKey = $pricedSendMessage?->id ?? 'composer';
            $productPickerTitle = $pricedSendMessage
                ? 'Send priced product image'
                : 'Send product';
            $productPickerSubtitle = $pricedSendMessage
                ? 'Filter by category or price, then send catalog options as a reply.'
                : 'Search the catalog, then send images, link, price text, or a priced image.';
        @endphp
        <div x-data="{ open: ! window.__inboxPickerClosed }" wire:key="product-picker-teleport-{{ $productPickerKey }}">
            @teleport('body')
                <div
                    x-show="open"
                    data-inbox-product-picker-modal
                    data-inbox-priced-send-modal
                    data-inbox-priced-image-url="{{ route('admin.inbox.send-priced-image') }}"
                    data-inbox-priced-image-wire="{{ $this->getId() }}"
                    data-inbox-priced-image-conversation="{{ $selectedConversationId ?? '' }}"
                    data-inbox-priced-image-reply-to="{{ $pricedSendMessageId ?: $replyToMessageId }}"
                    wire:key="product-picker-modal-{{ $productPickerKey }}"
                    @click.self="open = false; window.__inboxPickerClosed = true"
                    @keydown.escape.window="if (open) { open = false; window.__inboxPickerClosed = true; $wire.closePricedImageSend(); }"
                    wire:click.self="closePricedImageSend"
                    class="fixed inset-0 flex items-end justify-center overflow-y-auto overscroll-contain bg-black/50 p-0 sm:items-center sm:p-4"
                    style="z-index: 100000;"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="inbox-product-picker-title"
                >
                    <div
                        class="relative flex w-full max-w-xl flex-col overflow-hidden rounded-t-2xl border border-[#E7DFCF] bg-white shadow-2xl sm:rounded-2xl"
                        style="max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); max-height: calc(100svh - 1rem); min-height: 0;"
                        @click.stop
                        @mousedown.stop
                    >
                        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#E7DFCF] px-4 py-3">
                            <div class="min-w-0">
                                <h3 id="inbox-product-picker-title" class="text-base font-semibold text-[#1E1E1E]">{{ $productPickerTitle }}</h3>
                                <p class="mt-0.5 text-xs text-[#8C8474]">{{ $productPickerSubtitle }}</p>
                                @if ($statusMessage)
                                    <p class="mt-1 text-xs text-emerald-700">{{ $statusMessage }}</p>
                                @endif
                                @if ($error)
                                    <p class="mt-1 text-xs text-rose-700">{{ $error }}</p>
                                @endif
                            </div>
                            <button type="button" @click="open = false; window.__inboxPickerClosed = true" wire:click="closePricedImageSend" class="text-2xl leading-none text-[#8C8474] hover:text-[#1E1E1E]" aria-label="Close">&times;</button>
                        </div>

                        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-4" style="-webkit-overflow-scrolling: touch;">
                            @if ($pricedSendCategories->isNotEmpty())
                                <div class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1" data-inbox-category-links>
                                    @foreach ($pricedSendCategories as $category)
                                        @php
                                            $categoryThumb = \App\Support\StorefrontAssets::url($category->thumb_image);
                                        @endphp
                                        <button type="button"
                                            wire:click="sendProductPickerCategoryLink({{ $category->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="sendProductPickerCategoryLink({{ $category->id }})"
                                            title="Send {{ $category->name }} collection link"
                                            aria-label="Send {{ $category->name }} collection link"
                                            class="flex w-16 shrink-0 flex-col items-center gap-1 disabled:opacity-60">
                                            @if ($categoryThumb)
                                                <img src="{{ $categoryThumb }}" alt="" class="h-12 w-12 rounded-full border border-[#E7DFCF] object-cover bg-[#FAF6EF]">
                                            @else
                                                <span class="flex h-12 w-12 items-center justify-center rounded-full border border-[#E7DFCF] bg-[#FAF6EF] text-lg text-[#C9A227]">&#9670;</span>
                                            @endif
                                            <span class="w-full truncate text-center text-[10px] leading-tight text-[#6B6459]">{{ $category->name }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif

                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Search</label>
                                <input type="search"
                                    wire:model.live.debounce.250ms="pricedSendSearch"
                                    placeholder="Name or SKU…"
                                    class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                    aria-label="Search products">
                            </div>

                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Category</label>
                                    <select wire:model.live="pricedSendCategory"
                                        class="w-full rounded-xl border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                        <option value="">All</option>
                                        @foreach ($pricedSendCategories as $category)
                                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Min price</label>
                                    <input type="text"
                                        wire:model.live.debounce.250ms="pricedSendPriceMin"
                                        inputmode="numeric"
                                        placeholder="0"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Max price</label>
                                    <input type="text"
                                        wire:model.live.debounce.250ms="pricedSendPriceMax"
                                        inputmode="numeric"
                                        placeholder="Any"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                </div>
                            </div>

                            <div class="space-y-2">
                                @forelse ($pricedSendResults as $row)
                                    <div wire:key="product-picker-row-{{ $row['id'] }}" class="flex items-center gap-3 rounded-xl border border-[#E7DFCF] p-2.5">
                                        @if (! empty($row['image_url']))
                                            <img src="{{ $row['image_url'] }}" alt="" class="h-24 w-24 shrink-0 rounded-xl object-cover bg-[#FAF6EF]">
                                        @else
                                            <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-xl border border-[#E7DFCF] bg-[#FAF6EF] text-[10px] text-[#8C8474]">No img</div>
                                        @endif
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-medium text-[#1E1E1E]">{{ $row['name'] }}</p>
                                            <p class="truncate text-[11px] text-[#8C8474]">
                                                {{ $row['category'] ?? '—' }}
                                                · ৳{{ number_format($row['price']) }}
                                                @if ($row['sku'])
                                                    · {{ $row['sku'] }}
                                                @endif
                                            </p>
                                            <p class="text-[11px] {{ $row['has_priced_image'] ? 'text-emerald-700' : 'text-[#8C8474]' }}">
                                                {{ $row['has_priced_image'] ? 'Priced image ready' : 'Will generate priced image' }}
                                            </p>
                                            <div class="mt-1.5 flex flex-wrap gap-2">
                                                <button type="button"
                                                    data-inbox-instant-send="album"
                                                    wire:click="sendProductPickerAlbumImages({{ $row['id'] }})"
                                                    title="Send all catalog images"
                                                    class="text-[11px] font-semibold text-[#C9A227] hover:underline">
                                                    A.Img
                                                </button>
                                                <button type="button"
                                                    wire:click="sendProductPickerLink({{ $row['id'] }})"
                                                    title="Send store product link"
                                                    class="text-[11px] font-semibold text-[#C9A227] hover:underline">
                                                    Link
                                                </button>
                                                <button type="button"
                                                    data-inbox-instant-send="price"
                                                    wire:click="sendProductPickerPrice({{ $row['id'] }})"
                                                    title="Send price as text"
                                                    class="text-[11px] font-semibold text-[#C9A227] hover:underline">
                                                    Price
                                                </button>
                                                <button type="button"
                                                    data-inbox-priced-image-send
                                                    data-product-id="{{ $row['id'] }}"
                                                    data-conversation-id="{{ $selectedConversationId }}"
                                                    title="Send priced product image"
                                                    class="text-[11px] font-semibold text-[#C9A227] hover:underline disabled:opacity-60">
                                                    <span data-inbox-priced-image-label>P.img</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-xs text-[#8C8474]">No products match these filters.</p>
                                @endforelse

                                @if ($pricedSendHasMore)
                                    <div class="pt-1" wire:intersect="loadMorePricedSendResults">
                                        <button type="button"
                                            wire:click="loadMorePricedSendResults"
                                            wire:loading.attr="disabled"
                                            wire:target="loadMorePricedSendResults"
                                            class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E] disabled:opacity-60">
                                            <span wire:loading.remove wire:target="loadMorePricedSendResults">Load more</span>
                                            <span wire:loading wire:target="loadMorePricedSendResults">Loading…</span>
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endteleport
        </div>
    @endif
