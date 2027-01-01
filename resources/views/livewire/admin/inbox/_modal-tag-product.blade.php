    @if ($mappingField === 'product' && $mappingMessage)
        {{-- x-data required so Livewire @teleport (Alpine x-teleport) actually mounts to body --}}
        <div x-data="{ open: true }" wire:key="product-map-teleport-{{ $mappingMessage->id }}">
            @teleport('body')
                <div
                    x-show="open"
                    data-inbox-product-map-modal
                    wire:key="product-map-modal-{{ $mappingMessage->id }}"
                    @click.self="open = false"
                    @keydown.escape.window="if (open) { open = false; $wire.closeMessageMapMenu(); }"
                    wire:click.self="closeMessageMapMenu"
                    class="fixed inset-0 flex items-end justify-center overflow-y-auto overscroll-contain bg-black/50 p-0 sm:items-center sm:p-4"
                    style="z-index: 100000;"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="inbox-product-map-title"
                >
                    <div
                        class="relative flex w-full max-w-xl flex-col overflow-hidden rounded-t-2xl border border-[#E7DFCF] bg-white shadow-2xl sm:rounded-2xl"
                        style="max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); max-height: calc(100svh - 1rem); min-height: 0;"
                        @click.stop
                    >
                        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#E7DFCF] px-4 py-3">
                            <div class="min-w-0">
                                <h3 id="inbox-product-map-title" class="text-base font-semibold text-[#1E1E1E]">
                                    {{ $mappingMode === 'tag' ? 'Tag product on photo' : 'Add product to order' }}
                                </h3>
                                <p class="mt-0.5 text-xs text-[#8C8474]">
                                    @if ($mappingMode === 'tag')
                                        Search the catalog{{ $mappingMessage->isImageAttachment() ? ', or crop the chat image to match' : '' }}. You can send a priced image or add it to the order after tagging.
                                    @else
                                        Search the catalog{{ $mappingMessage->isImageAttachment() ? ', or crop the chat image to match' : '' }}.
                                    @endif
                                </p>
                            </div>
                            <button type="button" @click="open = false" wire:click="closeMessageMapMenu" class="text-2xl leading-none text-[#8C8474] hover:text-[#1E1E1E]" aria-label="Close">&times;</button>
                        </div>

                        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-4" style="-webkit-overflow-scrolling: touch;">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Search products</label>
                                <input type="search"
                                    wire:model.live.debounce.250ms="mappingProductSearch"
                                    placeholder="Name, SKU, or price…"
                                    class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                    aria-label="Search products">
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    <select wire:model.live="mappingProductCategory"
                                        class="w-full rounded-xl border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                        aria-label="Filter by category">
                                        <option value="">All categories</option>
                                        @foreach ($mappingProductCategories as $category)
                                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                    <select wire:model.live="mappingProductStock"
                                        class="w-full rounded-xl border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                        aria-label="Filter by stock">
                                        <option value="">Any stock</option>
                                        <option value="in">In stock</option>
                                        <option value="out">Out of stock</option>
                                    </select>
                                    <input type="text"
                                        wire:model.live.debounce.250ms="mappingProductPriceMin"
                                        inputmode="numeric"
                                        placeholder="Min price"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                        aria-label="Minimum price">
                                    <input type="text"
                                        wire:model.live.debounce.250ms="mappingProductPriceMax"
                                        inputmode="numeric"
                                        placeholder="Max price"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                        aria-label="Maximum price">
                                </div>
                                @if ($mappingProductSuggestions !== [])
                                    <p class="mt-2 text-[11px] font-medium text-[#8C8474]">
                                        {{ count($mappingProductSuggestions) }} {{ count($mappingProductSuggestions) === 1 ? 'product' : 'products' }} found
                                    </p>
                                @endif
                                <div class="mt-1.5 max-h-60 space-y-1.5 overflow-y-auto overscroll-contain sm:max-h-64">
                                    @forelse ($mappingProductSuggestions as $suggestion)
                                        <button type="button"
                                            wire:click="chooseMappingProduct({{ $suggestion['id'] }})"
                                            class="flex w-full items-center gap-2.5 rounded-xl border border-[#EFE7D6] px-2.5 py-2 text-left hover:border-[#C9A227] hover:bg-[#FAF6EF]">
                                            @if (! empty($suggestion['image_url']))
                                                <img src="{{ $suggestion['image_url'] }}" alt="" class="h-11 w-11 shrink-0 rounded-lg object-cover bg-[#FAF6EF]">
                                            @else
                                                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] text-[10px] text-[#8C8474]">No img</div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-medium text-[#1E1E1E]">{{ $suggestion['name'] }}</p>
                                                <p class="truncate text-[11px] text-[#8C8474]">
                                                    {{ $suggestion['sku'] ?? '—' }}
                                                    · ৳{{ number_format($suggestion['price']) }}
                                                    @if (isset($suggestion['stock_quantity']))
                                                        · Stock {{ $suggestion['stock_quantity'] }}
                                                    @endif
                                                </p>
                                            </div>
                                        </button>
                                    @empty
                                        @if ($this->mappingProductSearchIsActive())
                                            <p class="text-xs text-[#8C8474]">No products match that search.</p>
                                        @elseif ($mappingMode !== 'tag' && ! $mappingMessage->isImageAttachment())
                                            <button type="button"
                                                wire:click="applyMapField('product')"
                                                class="w-full rounded-xl border border-dashed border-[#E0D6C2] px-3 py-2 text-left text-xs text-[#6B6459] hover:border-[#C9A227]">
                                                Use message text as unmatched product
                                            </button>
                                        @else
                                            <p class="text-xs text-[#8C8474]">Type at least 2 characters, pick a category, filter by stock, or set a price range.</p>
                                        @endif
                                    @endforelse
                                </div>
                            </div>

                            @if ($mappingMessage->isImageAttachment())
                                <div
                                    wire:ignore
                                    x-data="inboxProductCrop(@js(route('admin.inbox.media', $mappingMessage)), @js(route('admin.inbox.crop-suggestion', $mappingMessage)))"
                                    class="rounded-xl border border-[#E7DFCF] bg-[#FAF6EF] p-3"
                                >
                                    <p class="mb-2 text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Crop chat image</p>
                                    <div
                                        data-inbox-cropper-stage
                                        class="relative overflow-hidden rounded-lg bg-black/5 p-2"
                                        style="height: min(52vh, 26rem); max-height: min(52vh, 26rem); touch-action: none; overscroll-behavior: none;"
                                    >
                                        <img
                                            x-ref="cropImage"
                                            src="{{ route('admin.inbox.media', $mappingMessage) }}"
                                            alt="Chat image"
                                            class="block max-w-full"
                                            draggable="false"
                                        >
                                    </div>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <button type="button" @click="rotate(-90)" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">↺</button>
                                        <button type="button" @click="rotate(90)" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">↻</button>
                                        <button type="button" @click="resetCrop()" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">Reset</button>
                                        <button type="button"
                                            x-show="suggestion"
                                            x-cloak
                                            @click="applyAutoCrop()"
                                            class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">
                                            Auto-detect
                                        </button>
                                        <button type="button"
                                            @click="findMatch()"
                                            :disabled="busy"
                                            class="ml-auto rounded-full bg-[#C9A227] px-3 py-1 text-[11px] font-semibold text-white hover:bg-[#b89220] disabled:opacity-60">
                                            <span x-show="!busy">Find match</span>
                                            <span x-show="busy" x-cloak>Matching…</span>
                                        </button>
                                    </div>
                                    <p x-show="error" x-text="error" class="mt-2 text-xs text-rose-600" x-cloak></p>
                                </div>
                            @endif

                            @if ($mappingImageMatchError)
                                <p class="text-xs text-rose-600">{{ $mappingImageMatchError }}</p>
                            @endif

                            @if ($mappingImageMatches !== [])
                                <div class="space-y-2">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Image matches</p>
                                    @foreach ($mappingImageMatches as $match)
                                        <div wire:key="inbox-image-match-{{ $match['product_id'] }}" class="flex items-center gap-2.5 rounded-xl border border-[#E7DFCF] p-2.5">
                                            @if ($match['image_url'])
                                                <img src="{{ $match['image_url'] }}" alt="" class="h-12 w-12 shrink-0 rounded-lg object-cover bg-[#FAF6EF]">
                                            @else
                                                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] text-[10px] text-[#8C8474]">No img</div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-medium">{{ $match['name'] }}</p>
                                                <p class="text-[11px] text-[#8C8474]">
                                                    {{ $match['sku'] ?: '—' }} · ৳{{ number_format($match['price']) }}
                                                </p>
                                                <p class="text-[11px] font-semibold text-emerald-700">{{ number_format($match['match_percent'], 1) }}% match</p>
                                            </div>
                                            <button type="button"
                                                wire:click="selectMappingImageMatch({{ $match['product_id'] }})"
                                                class="shrink-0 rounded-lg bg-[#C9A227] px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-[#b89220]">
                                                {{ $mappingMode === 'tag' ? 'Tag' : 'Add' }}
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endteleport
        </div>
    @endif
