<div x-data="{
    selected: $wire.entangle('selected'),
    videoModalPending: false,
    seoModalPending: false,
    isSelected(id) { return (this.selected || []).map(Number).includes(Number(id)); },
    toggle(id) {
        const n = Number(id);
        const list = (this.selected || []).map(Number);
        this.selected = list.includes(n) ? list.filter((i) => i !== n) : [...list, n];
    },
    allOnPage(ids) {
        if (!ids || !ids.length) return false;
        const set = new Set((this.selected || []).map(Number));
        return ids.every((id) => set.has(Number(id)));
    },
    togglePage(ids) {
        const page = (ids || []).map(Number);
        const list = (this.selected || []).map(Number);
        if (this.allOnPage(page)) {
            const remove = new Set(page);
            this.selected = list.filter((i) => !remove.has(i));
        } else {
            this.selected = Array.from(new Set([...list, ...page]));
        }
    },
    clearAll() {
        this.selected = [];
    },
    dragId: null,
    dragOverId: null,
    openOrderId: null,
    movingId: null,
    movingDir: null,
    startDrag(id, e) {
        this.dragId = Number(id);
        if (e && e.dataTransfer) {
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', String(id));
        }
    },
    dropOn(targetId, pageIds) {
        const fromId = Number(this.dragId);
        const toId = Number(targetId);
        this.dragId = null;
        this.dragOverId = null;
        if (!fromId || !toId || fromId === toId) return;
        const list = (pageIds || []).map(Number);
        const fromIdx = list.indexOf(fromId);
        const toIdx = list.indexOf(toId);
        if (fromIdx === -1 || toIdx === -1) return;
        list.splice(fromIdx, 1);
        list.splice(toIdx, 0, fromId);
        $wire.reorderProducts(list);
    },
    moveProduct(id, delta, pageIds, cardEl) {
        if (this.movingId !== null) return;

        const container = cardEl ? cardEl.parentElement : null;
        const domCards = container ? Array.from(container.querySelectorAll('[data-product-card]')) : [];
        const list = domCards.length
            ? domCards.map((el) => Number(el.getAttribute('data-product-id')))
            : (pageIds || []).map(Number);

        const idx = list.indexOf(Number(id));
        const nextIdx = idx + delta;
        if (idx === -1 || nextIdx < 0 || nextIdx >= list.length) return;

        this.movingId = Number(id);
        this.movingDir = delta;
        list.splice(idx, 1);
        list.splice(nextIdx, 0, Number(id));

        const neighbor = cardEl
            ? (delta === 1 ? cardEl.nextElementSibling : cardEl.previousElementSibling)
            : null;

        if (!cardEl || !neighbor || !neighbor.hasAttribute('data-product-card')) {
            Promise.resolve($wire.reorderProducts(list)).finally(() => {
                this.movingId = null;
                this.movingDir = null;
            });
            return;
        }

        const cardRect = cardEl.getBoundingClientRect();
        const placeholder = document.createElement('div');
        placeholder.className = 'rounded-xl border-2 border-dashed border-[#C9A227]/70 bg-[#FAF6EF]/70';
        placeholder.style.height = cardRect.height + 'px';

        // Pop card out of flow at its exact screen position
        cardEl.style.position = 'fixed';
        cardEl.style.top = cardRect.top + 'px';
        cardEl.style.left = cardRect.left + 'px';
        cardEl.style.width = cardRect.width + 'px';
        cardEl.style.zIndex = '40';
        cardEl.style.boxShadow = '0 18px 36px rgba(30,30,30,0.16)';
        cardEl.style.borderColor = '#C9A227';
        cardEl.style.transform = 'scale(1.02)';

        // Neighbor fills old spot; placeholder opens at target spot
        if (delta === 1) {
            neighbor.after(placeholder);
        } else {
            neighbor.before(placeholder);
        }

        requestAnimationFrame(() => {
            const targetRect = placeholder.getBoundingClientRect();
            cardEl.style.transition = 'top 280ms cubic-bezier(0.22, 1, 0.36, 1), transform 280ms ease';
            cardEl.style.top = targetRect.top + 'px';
            cardEl.style.transform = 'scale(1)';

            setTimeout(() => {
                placeholder.replaceWith(cardEl);
                cardEl.style.position = '';
                cardEl.style.top = '';
                cardEl.style.left = '';
                cardEl.style.width = '';
                cardEl.style.zIndex = '';
                cardEl.style.boxShadow = '';
                cardEl.style.borderColor = '';
                cardEl.style.transform = '';
                cardEl.style.transition = '';

                // Unlock UI immediately; Renderless save runs silently in the background
                this.movingId = null;
                this.movingDir = null;
                $wire.reorderProducts(list);
            }, 300);
        });
    }
}">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#1E1E1E]">Products</h1>
            <p class="mt-0.5 hidden md:block text-xs text-[#8C8474]">Double-click price, regular price, cost, commission, max discount, or stock to edit inline.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="seoModalPending = true" wire:click="openBulkSeoModal"
                class="rounded-full border border-[#E0D6C2] px-3 py-2 text-xs sm:text-sm font-semibold text-[#6B6459] bg-white hover:border-[#C9A227] hover:text-[#C9A227]">
                Auto-fill SEO
            </button>
            <button type="button" wire:click="openPutPriceModal"
                class="rounded-full border border-[#C9A227] px-3.5 py-2 text-xs sm:text-sm font-semibold text-[#C9A227] bg-white hover:bg-[#FAF6EF]">
                Put price
            </button>
            <a href="{{ route('admin.products.create') }}" wire:navigate
                class="rounded-full bg-[#C9A227] px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-[#b8931f]">
                + Create Product
            </a>
        </div>
    </div>

    {{-- Bulk actions bar (horizontally scrollable on mobile) --}}
    <div
        :class="selected.length > 0 ? 'border-[#C9A227]/50 bg-[#FAF6EF]' : 'border-[#EFE7D6] bg-white'"
        class="mb-4 flex items-center gap-2 overflow-x-auto rounded-xl border px-3 py-2 transition">
        <span
            :class="selected.length > 0 ? 'text-[#7A6114]' : 'text-[#8C8474]'"
            class="shrink-0 text-xs font-semibold">
            <span x-text="selected.length">{{ count($selected) }}</span> selected:
        </span>
        <button type="button" wire:click="openBulkCategory" :disabled="selected.length === 0"
            :class="selected.length === 0 ? 'border-[#E0D6C2] text-[#B0A898] cursor-not-allowed bg-white' : 'border-[#C9A227] text-[#C9A227] bg-white hover:bg-[#FAF6EF]'"
            class="shrink-0 rounded-full px-3 py-1.5 text-xs font-semibold transition border">
            Change category
        </button>
        <button type="button" wire:click="openBulkStock" :disabled="selected.length === 0"
            :class="selected.length === 0 ? 'border-[#E0D6C2] text-[#B0A898] cursor-not-allowed bg-white' : 'border-[#C9A227] text-[#C9A227] bg-white hover:bg-[#FAF6EF]'"
            class="shrink-0 rounded-full px-3 py-1.5 text-xs font-semibold transition border">
            Change stock
        </button>
        <button type="button" wire:click="makePost" :disabled="selected.length === 0"
            :class="selected.length === 0 ? 'bg-[#D8CDB6] cursor-not-allowed' : 'bg-[#C9A227] hover:bg-[#b8931f]'"
            class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold text-white transition">
            Make post
        </button>
        <button type="button" wire:click="openShareCartModal" :disabled="selected.length === 0"
            wire:loading.attr="disabled"
            wire:target="openShareCartModal,confirmShareCart"
            :class="selected.length === 0 ? 'border-[#E0D6C2] text-[#B0A898] cursor-not-allowed bg-white' : 'border-[#C9A227] text-[#C9A227] bg-white hover:bg-[#FAF6EF]'"
            class="shrink-0 rounded-full px-3 py-1.5 text-xs font-semibold transition border">
            +Cart (<span x-text="selected.length">{{ count($selected) }}</span>)
        </button>
        <button type="button" wire:click="openBulkAiGenerateModal" :disabled="selected.length === 0"
            :class="selected.length === 0 ? 'border-[#E0D6C2] text-[#B0A898] cursor-not-allowed bg-white' : 'border-[#C9A227] text-[#C9A227] bg-white hover:bg-[#FAF6EF]'"
            class="shrink-0 rounded-full px-3 py-1.5 text-xs font-semibold transition border">
            Generate image with AI (<span x-text="selected.length">{{ count($selected) }}</span>)
        </button>
        <button type="button" @click="videoModalPending = true" wire:click="openBulkVideoModal" :disabled="selected.length === 0"
            :class="selected.length === 0 ? 'border-[#E0D6C2] text-[#B0A898] cursor-not-allowed bg-white' : 'border-[#C9A227] text-[#C9A227] bg-white hover:bg-[#FAF6EF]'"
            class="shrink-0 rounded-full px-3 py-1.5 text-xs font-semibold transition border">
            Get Video (<span x-text="selected.length">{{ count($selected) }}</span>)
        </button>
    </div>

    @if ($bulkCategoryOpen)
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4 mb-4 flex flex-wrap items-end gap-3"
            role="dialog"
            aria-label="Change category for selected products">
            <div class="min-w-[14rem]">
                <label for="bulk-category-id" class="block text-xs font-medium text-[#6B6459] mb-1">
                    New category for {{ count($selected) }} selected
                </label>
                <select id="bulk-category-id"
                    wire:model="bulkCategoryId"
                    class="w-full min-w-[14rem] rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm">
                    <option value="">Select category…</option>
                    @foreach ($categories as $categoryOption)
                        <option value="{{ $categoryOption->id }}">{{ $categoryOption->name }}</option>
                    @endforeach
                </select>
                @if ($errors->has('bulkCategoryId'))
                    <p class="mt-1 text-[11px] text-rose-600">{{ $errors->first('bulkCategoryId') }}</p>
                @endif
            </div>
            <button type="button" wire:click="applyBulkCategory"
                class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f]">
                Apply
            </button>
            <button type="button" wire:click="closeBulkCategory"
                class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm text-[#6B6459] hover:bg-[#FAF6EF]">
                Cancel
            </button>
        </div>
    @endif

    @if ($bulkStockOpen)
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4 mb-4 flex flex-wrap items-end gap-3"
            role="dialog"
            aria-label="Change stock quantity for selected products">
            <div class="min-w-[10rem]">
                <label for="bulk-stock-quantity" class="block text-xs font-medium text-[#6B6459] mb-1">
                    New stock quantity for {{ count($selected) }} selected
                </label>
                <input id="bulk-stock-quantity"
                    type="number"
                    min="0"
                    step="1"
                    inputmode="numeric"
                    wire:model="bulkStockQuantity"
                    wire:keydown.enter.prevent="applyBulkStock"
                    class="w-36 rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm tabular-nums"
                    placeholder="e.g. 10"
                    autofocus>
                @if ($errors->has('bulkStockQuantity'))
                    <p class="mt-1 text-[11px] text-rose-600">{{ $errors->first('bulkStockQuantity') }}</p>
                @endif
            </div>
            <button type="button" wire:click="applyBulkStock"
                class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f]">
                Apply
            </button>
            <button type="button" wire:click="closeBulkStock"
                class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm text-[#6B6459] hover:bg-[#FAF6EF]">
                Cancel
            </button>
        </div>
    @endif

    @if ($shareCartModalOpen)
        <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-4"
            wire:click.self="closeShareCartModal"
            role="dialog"
            aria-modal="true"
            aria-label="Share cart with customer">
            <div class="flex max-h-[min(90dvh,40rem)] w-full max-w-2xl flex-col overflow-hidden rounded-xl bg-white shadow-xl"
                wire:click.stop>
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-[#EFE7D6] px-4 py-3">
                    <div>
                        <h2 class="font-semibold text-lg">Share cart</h2>
                        <p class="mt-0.5 text-xs text-[#8C8474]">Set quantities, then open the guest cart link.</p>
                    </div>
                    <button type="button" wire:click="closeShareCartModal"
                        class="shrink-0 rounded-full border border-[#E0D6C2] px-3 py-1.5 text-sm font-medium text-[#1E1E1E] hover:bg-[#FAF6EF]">
                        Close
                    </button>
                </div>

                <div class="max-h-[min(24rem,calc(90dvh-11rem))] overflow-y-auto px-4 py-3 space-y-3">
                    @foreach ($shareCartRows as $row)
                        <div wire:key="share-cart-row-{{ $row['id'] }}"
                            class="flex items-center gap-3 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/40 p-3">
                            <div class="h-14 w-14 shrink-0 overflow-hidden rounded-lg border border-[#E7DFCF] bg-[#FAF6EF]">
                                @if ($row['thumb'])
                                    <img src="{{ \App\Support\StorefrontAssets::url($row['thumb']) }}"
                                        alt=""
                                        class="h-full w-full object-cover">
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-[#1E1E1E]" title="{{ $row['name'] }}">{{ $row['name'] }}</p>
                                <p class="text-xs tabular-nums text-[#8C8474]">&#2547; {{ $row['price'] }}</p>
                            </div>
                            <div class="shrink-0">
                                <label for="share-cart-qty-{{ $row['id'] }}" class="sr-only">Quantity for {{ $row['name'] }}</label>
                                <input id="share-cart-qty-{{ $row['id'] }}"
                                    type="number"
                                    min="1"
                                    max="999"
                                    step="1"
                                    inputmode="numeric"
                                    wire:model="shareCartQuantities.{{ $row['id'] }}"
                                    class="w-20 rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm tabular-nums text-center focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                @if ($errors->has('shareCartQuantities.'.$row['id']))
                                    <p class="mt-1 text-[11px] text-rose-600">{{ $errors->first('shareCartQuantities.'.$row['id']) }}</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex shrink-0 items-center justify-end gap-2 border-t border-[#EFE7D6] px-4 py-3">
                    <button type="button" wire:click="closeShareCartModal"
                        class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm text-[#6B6459] hover:bg-[#FAF6EF]">
                        Cancel
                    </button>
                    <button type="button"
                        wire:click="confirmShareCart"
                        wire:loading.attr="disabled"
                        wire:target="confirmShareCart"
                        class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                        <span wire:loading.remove wire:target="confirmShareCart">Create link</span>
                        <span wire:loading wire:target="confirmShareCart">Creating…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if ($message)
        <div class="rounded-lg bg-emerald-50 text-emerald-700 text-sm px-4 py-3 mb-4">{{ $message }}</div>
    @endif
    @error('pricedImage')
        <div class="rounded-lg bg-rose-50 text-rose-700 text-sm px-4 py-3 mb-4">{{ $message }}</div>
    @enderror

    <x-admin.product-list-filters :categories="$categories" />

    @php
        $pageProductIds = $products->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $pageSelectedCount = count(array_intersect($pageProductIds, $selected));
        $allPageSelected = $pageProductIds !== [] && $pageSelectedCount === count($pageProductIds);
    @endphp

    @if ($pageProductIds !== [])
        <div class="mb-3 flex items-center justify-between gap-3 rounded-xl border border-[#EFE7D6] bg-white px-3.5 py-2 text-xs text-[#6B6459]">
            <label class="inline-flex cursor-pointer items-center gap-2 select-none font-medium text-[#2E2922]">
                <input type="checkbox"
                    @change="togglePage(@js($pageProductIds))"
                    :checked="allOnPage(@js($pageProductIds))"
                    aria-label="Select all products on this page"
                    class="h-4 w-4 rounded border-[#D8CEBC] text-[#C9A227] focus:ring-[#C9A227]">
                <span x-text="(allOnPage(@js($pageProductIds)) ? 'Deselect all' : 'Select all') + ' (' + {{ count($pageProductIds) }} + ')'">Select all ({{ count($pageProductIds) }})</span>
            </label>
            <div x-show="selected.length > 0" x-cloak class="flex items-center gap-2">
                <span class="tabular-nums"><span x-text="selected.length"></span> selected</span>
                <button type="button" @click="clearAll()" class="font-medium text-[#C9A227] hover:underline">
                    Clear
                </button>
            </div>
        </div>
    @endif

    {{-- Mobile-first product cards --}}
    <div class="space-y-3 md:hidden">
        @forelse ($products as $product)
            @php $thumb = $product->images->first()?->path; @endphp
            <div wire:key="product-card-{{ $product->id }}"
                data-product-card
                data-product-id="{{ $product->id }}"
                draggable="true"
                @dragstart="startDrag({{ $product->id }}, $event)"
                @dragover.prevent="dragOverId = {{ $product->id }}"
                @dragleave="if (dragOverId === {{ $product->id }}) dragOverId = null"
                @drop.prevent="dropOn({{ $product->id }}, @js($pageProductIds))"
                @dragend="dragId = null; dragOverId = null"
                :class="[
                    isSelected({{ $product->id }}) ? 'border-[#C9A227] ring-1 ring-[#C9A227]/30' : 'border-[#EFE7D6]',
                    dragOverId === {{ $product->id }} && dragId !== {{ $product->id }} ? 'ring-2 ring-[#8F7218] bg-[#FAF6EF]/70' : 'bg-white',
                    dragId === {{ $product->id }} ? 'opacity-50' : ''
                ]"
                class="relative rounded-xl border p-3 transition">
                <div class="flex items-start gap-2.5">
                    <div class="flex flex-col items-center gap-1.5 shrink-0">
                        <input type="checkbox"
                            @change="toggle({{ $product->id }})"
                            :checked="isSelected({{ $product->id }})"
                            aria-label="Select {{ $product->name }}"
                            class="h-4 w-4 rounded border-[#E0D6C2] text-[#C9A227] focus:ring-[#C9A227]/40">
                        @if ($thumb)
                            <button type="button"
                                x-on:click="$dispatch('open-product-image', { loading: true, imageUrl: {{ \Illuminate\Support\Js::from(\App\Support\StorefrontAssets::url($thumb)) }}, productName: {{ \Illuminate\Support\Js::from($product->name) }}, productUrl: {{ \Illuminate\Support\Js::from(route('admin.products.show', $product)) }}, linkLabel: 'View product details', linkTarget: '' })"
                                wire:click="openProductGallery({{ $product->id }})"
                                title="{{ $product->name }} — click to view images"
                                class="h-36 w-36 overflow-hidden rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] p-0">
                                <img src="{{ \App\Support\StorefrontAssets::url($thumb) }}"
                                    alt=""
                                    class="h-full w-full object-cover"
                                    loading="lazy">
                            </button>
                        @else
                            <div class="flex h-36 w-36 items-center justify-center rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] text-xs text-[#8C8474]">No img</div>
                        @endif
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <a href="{{ route('admin.products.show', $product) }}" wire:navigate
                                class="min-w-0 flex-1 text-sm font-semibold text-[#1E1E1E] hover:text-[#C9A227] line-clamp-2">
                                {{ $product->name }}
                            </a>
                            <div class="relative shrink-0" @click.outside="if (openOrderId === {{ $product->id }}) openOrderId = null">
                                <button type="button"
                                    @click="openOrderId = (openOrderId === {{ $product->id }} ? null : {{ $product->id }})"
                                    title="Reorder product"
                                    aria-label="Reorder {{ $product->name }}"
                                    :class="openOrderId === {{ $product->id }} ? 'border-[#8F7218] bg-[#8F7218] text-white' : 'border-[#E0D6C2] bg-[#FAF6EF] text-[#5C564C]'"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border text-sm font-bold transition hover:border-[#8F7218]">
                                    ⇅
                                </button>
                                <div x-show="openOrderId === {{ $product->id }}" x-cloak
                                    x-transition.opacity.duration.150ms
                                    class="absolute right-0 top-9 z-20 flex flex-col gap-1.5 rounded-xl border border-[#E0D6C2] bg-white p-1.5 shadow-lg">
                                    <button type="button"
                                        @click="moveProduct({{ $product->id }}, -1, @js($pageProductIds), $el.closest('[data-product-card]'))"
                                        :disabled="movingId !== null"
                                        title="Move up"
                                        aria-label="Move {{ $product->name }} up"
                                        :class="movingId === {{ $product->id }} && movingDir === -1 ? 'bg-[#C9A227] text-white border-[#C9A227] scale-95 animate-pulse' : 'bg-[#FAF6EF] text-[#1E1E1E] border-[#C9A227]/70 hover:bg-[#C9A227] hover:text-white'"
                                        class="flex h-10 w-10 items-center justify-center rounded-lg border text-base font-bold transition active:scale-95 disabled:opacity-60">
                                        ↑
                                    </button>
                                    <button type="button"
                                        @click="moveProduct({{ $product->id }}, 1, @js($pageProductIds), $el.closest('[data-product-card]'))"
                                        :disabled="movingId !== null"
                                        title="Move down"
                                        aria-label="Move {{ $product->name }} down"
                                        :class="movingId === {{ $product->id }} && movingDir === 1 ? 'bg-[#C9A227] text-white border-[#C9A227] scale-95 animate-pulse' : 'bg-[#FAF6EF] text-[#1E1E1E] border-[#C9A227]/70 hover:bg-[#C9A227] hover:text-white'"
                                        class="flex h-10 w-10 items-center justify-center rounded-lg border text-base font-bold transition active:scale-95 disabled:opacity-60">
                                        ↓
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-[#8C8474]">
                            @if ($product->category?->name)
                                <span class="rounded-full bg-[#FAF6EF] px-2 py-0.5 text-[#6B6459]">{{ $product->category->name }}</span>
                            @endif
                            @if ($product->sku)
                                <span>{{ $product->sku }}</span>
                            @endif
                        </div>

                        <div class="mt-2 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <span class="inline-flex items-baseline gap-0.5">
                                @if ($editingProductId === $product->id && $editingField === 'price')
                                    <input
                                        type="number"
                                        min="0"
                                        step="1"
                                        wire:model="editingValue"
                                        wire:keydown.enter.prevent="saveInlineEdit"
                                        wire:keydown.escape.prevent="cancelInlineEdit"
                                        wire:blur="saveInlineEdit"
                                        x-init="$nextTick(() => { $el.focus(); $el.select() })"
                                        class="w-20 rounded-lg border border-[#C9A227] bg-white px-2 py-0.5 text-sm font-bold tabular-nums shadow-sm focus:outline-none focus:ring-2 focus:ring-[#C9A227]/40"
                                        aria-label="Edit price"
                                    >
                                @else
                                    <span
                                        x-data="{ lastTap: 0 }"
                                        @touchend="const now = Date.now(); if (now - lastTap < 350) { $event.preventDefault(); $wire.startInlineEdit({{ $product->id }}, 'price', '{{ (int) round((float) $product->price) }}'); lastTap = 0; } else { lastTap = now; }"
                                        wire:dblclick="startInlineEdit({{ $product->id }}, 'price', '{{ (int) round((float) $product->price) }}')"
                                        title="Double-tap to edit price"
                                        class="cursor-pointer select-none text-base font-bold tabular-nums text-[#1E1E1E]">&#2547; {{ number_format((float) $product->price, 0) }}</span>
                                @endif
                                <span class="text-xs text-[#8C8474]">/</span>
                                @if ($editingProductId === $product->id && $editingField === 'price_unit')
                                    <select
                                        wire:model="editingValue"
                                        wire:change="saveInlineEdit"
                                        wire:blur="saveInlineEdit"
                                        wire:keydown.escape.prevent="cancelInlineEdit"
                                        x-init="$nextTick(() => $el.focus())"
                                        class="rounded-lg border border-[#C9A227] bg-white px-1.5 py-0.5 text-xs text-[#1E1E1E] shadow-sm focus:outline-none focus:ring-2 focus:ring-[#C9A227]/40"
                                        aria-label="Edit price unit"
                                    >
                                        @php $currentUnit = $product->priceUnitLabel(); @endphp
                                        @foreach (\App\Models\Product::PRICE_UNIT_PRESETS as $preset)
                                            <option value="{{ $preset }}">{{ $preset }}</option>
                                        @endforeach
                                        @if (! in_array($currentUnit, \App\Models\Product::PRICE_UNIT_PRESETS, true))
                                            <option value="{{ $currentUnit }}">{{ $currentUnit }}</option>
                                        @endif
                                    </select>
                                @else
                                    <span
                                        x-data="{ lastTap: 0 }"
                                        @touchend="const now = Date.now(); if (now - lastTap < 350) { $event.preventDefault(); $wire.startInlineEdit({{ $product->id }}, 'price_unit', @js($product->priceUnitLabel())); lastTap = 0; } else { lastTap = now; }"
                                        wire:dblclick="startInlineEdit({{ $product->id }}, 'price_unit', '{{ $product->priceUnitLabel() }}')"
                                        title="Double-tap to edit unit"
                                        class="cursor-pointer select-none text-xs font-medium text-[#6B6459]">{{ $product->priceUnitLabel() }}</span>
                                @endif
                            </span>
                            @if ($product->compare_at_price)
                                <span class="text-xs line-through tabular-nums text-[#8C8474]">&#2547; {{ number_format((float) $product->compare_at_price, 0) }}</span>
                            @endif
                            @if ($editingProductId === $product->id && $editingField === 'purchase_price')
                                <span class="inline-flex items-center gap-1 text-xs text-[#6B6459]">
                                    <span>Cost:</span>
                                    <input
                                        type="number"
                                        min="0"
                                        step="1"
                                        wire:model="editingValue"
                                        wire:keydown.enter.prevent="saveInlineEdit"
                                        wire:keydown.escape.prevent="cancelInlineEdit"
                                        wire:blur="saveInlineEdit"
                                        x-init="$nextTick(() => { $el.focus(); $el.select() })"
                                        class="w-20 rounded-lg border border-[#C9A227] bg-white px-2 py-0.5 text-xs tabular-nums shadow-sm focus:outline-none focus:ring-2 focus:ring-[#C9A227]/40"
                                        aria-label="Edit cost"
                                    >
                                </span>
                            @else
                                <span
                                    x-data="{ lastTap: 0 }"
                                    @touchend="const now = Date.now(); if (now - lastTap < 350) { $event.preventDefault(); $wire.startInlineEdit({{ $product->id }}, 'purchase_price', '{{ (int) round((float) $product->purchase_price) }}'); lastTap = 0; } else { lastTap = now; }"
                                    wire:dblclick="startInlineEdit({{ $product->id }}, 'purchase_price', '{{ (int) round((float) $product->purchase_price) }}')"
                                    title="Double-tap to edit cost"
                                    class="cursor-pointer select-none text-xs tabular-nums text-[#6B6459]">Cost: &#2547; {{ number_format($product->effectiveUnitCost(), 0) }}</span>
                            @endif
                        </div>

                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            <span @class([
                                'rounded-full px-2 py-0.5 text-[11px] font-medium tabular-nums',
                                'bg-rose-50 text-rose-700' => (int) $product->stock_quantity <= 2,
                                'bg-[#FAF6EF] text-[#6B6459]' => (int) $product->stock_quantity > 2,
                            ])>
                                Stock: {{ (int) $product->stock_quantity }}
                            </span>
                            <button type="button"
                                wire:click="togglePublished({{ $product->id }})"
                                class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $product->is_published ? 'bg-emerald-50 text-emerald-700' : 'bg-[#FAF6EF] text-[#8C8474]' }}">
                                {{ $product->is_published ? 'Published' : 'Draft' }}
                            </button>
                            @if ($materials->isNotEmpty())
                                @php $primaryMaterial = $product->materials->first(); @endphp
                                <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                                    <button type="button"
                                        @click="open = ! open"
                                        title="Quick change material"
                                        aria-label="Change material"
                                        class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium transition {{ $primaryMaterial ? 'border-[#E0D6C2] bg-[#FAF6EF] text-[#1E1E1E]' : 'border-dashed border-[#D8CDB6] bg-white text-[#8C8474]' }} hover:border-[#C9A227]">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3 w-3 shrink-0 text-[#C9A227]" aria-hidden="true">
                                            <polygon points="12 2 2 7 12 12 22 7 12 2" />
                                            <polyline points="2 17 12 22 22 17" />
                                            <polyline points="2 12 12 17 22 12" />
                                        </svg>
                                        <span class="max-w-[7rem] truncate">{{ $primaryMaterial?->name ?? 'Material' }}</span>
                                    </button>
                                    <div x-show="open" x-cloak
                                        class="absolute left-0 top-full z-40 mt-1 w-48 rounded-xl border border-[#E7DFCF] bg-white p-1 shadow-lg">
                                        @foreach ($materials as $mat)
                                            <button type="button"
                                                wire:click="setPrimaryMaterial({{ $product->id }}, {{ $mat->id }})"
                                                @click="open = false"
                                                class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs hover:bg-[#FAF6EF] {{ $primaryMaterial && (int) $primaryMaterial->id === (int) $mat->id ? 'font-semibold text-[#7A6114] bg-[#FAF6EF]/70' : 'text-[#1E1E1E]' }}">
                                                <span class="truncate">{{ $mat->name }}</span>
                                                @if ($primaryMaterial && (int) $primaryMaterial->id === (int) $mat->id)
                                                    <span class="text-[#C9A227]">&check;</span>
                                                @endif
                                            </button>
                                        @endforeach
                                        @if ($primaryMaterial)
                                            <button type="button"
                                                wire:click="setPrimaryMaterial({{ $product->id }}, null)"
                                                @click="open = false"
                                                class="mt-0.5 flex w-full items-center rounded-lg border-t border-[#F4EFE4] px-2.5 py-1.5 text-left text-xs text-rose-600 hover:bg-rose-50">
                                                Clear material
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            @if ($tagsByGroup->isNotEmpty())
                                @php
                                    $productTagIds = $product->tags->pluck('id')->map(fn ($id) => (int) $id)->all();
                                    $tagSummary = $product->tags->count() > 0
                                        ? $product->tags->pluck('name')->take(2)->implode(', ').($product->tags->count() > 2 ? ' +'.($product->tags->count() - 2) : '')
                                        : 'Tags';
                                @endphp
                                <div class="relative inline-block" x-data="{ open: false }" @click.outside="open = false">
                                    <button type="button"
                                        @click="open = ! open"
                                        title="Quick manage tags"
                                        aria-label="Manage tags"
                                        class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium transition {{ count($productTagIds) > 0 ? 'border-[#C9A227]/60 bg-[#FFFDF7] text-[#1E1E1E]' : 'border-dashed border-[#D8CDB6] bg-white text-[#8C8474]' }} hover:border-[#C9A227]">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3 w-3 shrink-0 text-[#C9A227]" aria-hidden="true">
                                            <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/>
                                            <line x1="7" y1="7" x2="7.01" y2="7"/>
                                        </svg>
                                        <span class="max-w-[8rem] truncate">{{ $tagSummary }}</span>
                                    </button>
                                    <div x-show="open" x-cloak
                                        class="absolute left-0 top-full z-40 mt-1 max-h-64 w-56 overflow-y-auto rounded-xl border border-[#E7DFCF] bg-white p-2 shadow-lg">
                                        @foreach ($tagGroups as $gKey => $gLabel)
                                            @php
                                                $groupTags = $tagsByGroup->get($gKey, collect());
                                            @endphp
                                            @if ($groupTags->isNotEmpty())
                                                <p class="px-1.5 pt-1 text-[10px] font-semibold uppercase tracking-wide text-[#8C8474]">{{ $gLabel }}</p>
                                                <div class="mt-0.5 space-y-0.5 pb-1">
                                                    @foreach ($groupTags as $t)
                                                        @php
                                                            $hasTag = in_array((int) $t->id, $productTagIds, true);
                                                        @endphp
                                                        <button type="button"
                                                            wire:click="toggleProductTag({{ $product->id }}, {{ $t->id }})"
                                                            class="flex w-full items-center justify-between gap-2 rounded-lg px-2 py-1 text-left text-xs hover:bg-[#FAF6EF] {{ $hasTag ? 'bg-[#FAF6EF]/80 font-semibold text-[#7A6114]' : 'text-[#1E1E1E]' }}">
                                                            <span class="truncate">{{ $t->name }}</span>
                                                            @if ($hasTag)
                                                                <span class="text-[#C9A227]">&check;</span>
                                                            @endif
                                                        </button>
                                                    @endforeach
                                                </div>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-[#F0EBE0] pt-2.5 text-xs font-medium">
                    <div class="flex flex-wrap items-center gap-3">
                        <a href="{{ route('admin.products.edit', $product) }}" wire:navigate class="text-[#C9A227] hover:underline">Edit</a>
                        <a href="{{ route('admin.products.show', $product) }}" wire:navigate class="text-[#6B6459] hover:underline">View</a>
                        <button type="button"
                            x-data="{ copied: false }"
                            data-copy-text="{{ route('product.show', $product) }}"
                            x-on:click="
                                window.sunCopyText($el.dataset.copyText).then((ok) => {
                                    if (! ok) return;
                                    copied = true;
                                    setTimeout(() => copied = false, 2000);
                                })
                            "
                            class="text-[#6B6459] hover:text-[#C9A227]">
                            <span x-text="copied ? 'Copied!' : 'Copy link'">Copy link</span>
                        </button>
                    </div>
                    <button type="button"
                        wire:click="delete({{ $product->id }})"
                        wire:confirm="Delete “{{ $product->name }}”?"
                        class="text-rose-600 hover:underline">Delete</button>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-[#EFE7D6] bg-white p-8 text-center text-sm text-[#8C8474]">
                No products match your filters.
            </div>
        @endforelse
    </div>

    {{-- Desktop inline-editable table --}}
    <div class="hidden md:block rounded-xl border border-[#EFE7D6] bg-white overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[72rem] text-sm">
                <thead class="bg-[#FAF6EF] text-left text-[#6B6459]">
                    <tr>
                        <th class="px-4 py-3 font-medium text-center">Post</th>
                        <th class="px-4 py-3 font-medium">Product</th>
                        <th class="px-4 py-3 font-medium">Category</th>
                        <th class="px-4 py-3 font-medium">Price</th>
                        <th class="px-4 py-3 font-medium">Regular</th>
                        <th class="px-4 py-3 font-medium">Main</th>
                        <th class="px-4 py-3 font-medium">Unit cost</th>
                        <th class="px-4 py-3 font-medium">Commission</th>
                        <th class="px-4 py-3 font-medium">Max disc.</th>
                        <th class="px-4 py-3 font-medium">Stock</th>
                        <th class="px-4 py-3 font-medium">Published</th>
                        <th class="px-4 py-3 font-medium min-w-[9rem]">Priced image</th>
                        <th class="px-4 py-3 font-medium min-w-[9rem]"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E7DFCF]">
                    @forelse ($products as $product)
                        <tr wire:key="product-row-{{ $product->id }}"
                            draggable="true"
                            @dragstart="startDrag({{ $product->id }}, $event)"
                            @dragover.prevent="dragOverId = {{ $product->id }}"
                            @dragleave="if (dragOverId === {{ $product->id }}) dragOverId = null"
                            @drop.prevent="dropOn({{ $product->id }}, @js($pageProductIds))"
                            @dragend="dragId = null; dragOverId = null"
                            :class="[
                                dragOverId === {{ $product->id }} && dragId !== {{ $product->id }} ? 'bg-[#FAF6EF] ring-2 ring-inset ring-[#8F7218]' : 'hover:bg-[#FAF6EF]/60',
                                dragId === {{ $product->id }} ? 'opacity-50' : ''
                            ]"
                            class="transition">
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <span title="Drag to reorder" class="cursor-grab text-[#A09786] hover:text-[#7A6114] select-none" aria-hidden="true">⋮⋮</span>
                                    <input type="checkbox"
                                        @change="toggle({{ $product->id }})"
                                        :checked="isSelected({{ $product->id }})"
                                        class="h-4 w-4 rounded border-[#E0D6C2] text-[#C9A227] focus:ring-[#C9A227]/40">
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    @php $thumb = $product->images->first()?->path @endphp
                                    @if ($thumb)
                                        <button type="button"
                                            x-on:click="$dispatch('open-product-image', { loading: true, imageUrl: {{ \Illuminate\Support\Js::from(\App\Support\StorefrontAssets::url($thumb)) }}, productName: {{ \Illuminate\Support\Js::from($product->name) }}, productUrl: {{ \Illuminate\Support\Js::from(route('admin.products.show', $product)) }}, linkLabel: 'View product details', linkTarget: '' })"
                                            wire:click="openProductGallery({{ $product->id }})"
                                            data-product-gallery-thumb
                                            title="{{ $product->name }} — click to view images"
                                            aria-label="View images for {{ $product->name }}"
                                            class="h-[7.5rem] w-[7.5rem] shrink-0 overflow-hidden rounded bg-[#FAF6EF] p-0 cursor-zoom-in transition hover:ring-2 hover:ring-[#C9A227]/60 focus:outline-none focus:ring-2 focus:ring-[#C9A227]">
                                            <img src="{{ \App\Support\StorefrontAssets::url($thumb) }}"
                                                alt=""
                                                draggable="false"
                                                class="pointer-events-none h-full w-full object-cover select-none">
                                        </button>
                                    @endif
                                    <div>
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                            <a href="{{ route('admin.products.show', $product) }}" wire:navigate
                                                class="font-medium line-clamp-1 text-[#C9A227] hover:underline">
                                                {{ $product->name }}
                                            </a>
                                            <button type="button"
                                                x-data="{ copied: false }"
                                                data-copy-text="{{ route('product.show', $product) }}"
                                                data-copy-public-link
                                                x-on:click="
                                                    window.sunCopyText($el.dataset.copyText).then((ok) => {
                                                        if (! ok) return;
                                                        copied = true;
                                                        setTimeout(() => copied = false, 2000);
                                                    })
                                                "
                                                class="my-0.5 ml-1 shrink-0 rounded-md border border-[#E0D6C2] bg-white px-2 py-1 text-[11px] font-semibold text-[#1E1E1E] hover:border-[#C9A227] hover:text-[#C9A227]"
                                                title="Copy storefront product URL">
                                                <span x-text="copied ? 'Copied' : 'Copy public link'">Copy public link</span>
                                            </button>
                                        </div>
                                        <div class="text-xs text-[#8C8474]">{{ $product->sku ?: $product->slug }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">{{ $product->category?->name ?? '—' }}</td>

                            @foreach ([
                                'price' => ['value' => (string) (int) round((float) $product->price), 'prefix' => '৳ ', 'nullable' => false],
                                'compare_at_price' => [
                                    'value' => $product->compare_at_price !== null ? (string) (int) round((float) $product->compare_at_price) : '',
                                    'prefix' => '৳ ',
                                    'nullable' => true,
                                ],
                                'purchase_price' => ['value' => (string) (int) round((float) $product->purchase_price), 'prefix' => '৳ ', 'nullable' => false],
                            ] as $field => $cell)
                                <td
                                    class="px-4 py-3 tabular-nums {{ $editingProductId === $product->id && $editingField === $field ? '' : 'cursor-pointer select-none' }}"
                                    title="Double-click to edit"
                                    @if (! ($editingProductId === $product->id && $editingField === $field))
                                        wire:dblclick="startInlineEdit({{ $product->id }}, '{{ $field }}', '{{ $cell['value'] }}')"
                                    @endif
                                >
                                    @if ($editingProductId === $product->id && $editingField === $field)
                                        <input
                                            type="number"
                                            min="0"
                                            step="1"
                                            wire:model="editingValue"
                                            wire:keydown.enter.prevent="saveInlineEdit"
                                            wire:keydown.escape.prevent="cancelInlineEdit"
                                            wire:blur="saveInlineEdit"
                                            x-init="$nextTick(() => { $el.focus(); $el.select() })"
                                            class="w-24 rounded-lg border border-[#C9A227] bg-white px-2 py-1 text-sm tabular-nums shadow-sm focus:outline-none focus:ring-2 focus:ring-[#C9A227]/40"
                                            aria-label="Edit {{ str_replace('_', ' ', $field) }}"
                                            @if ($cell['nullable']) placeholder="—" @endif
                                        >
                                        @error('editingValue')
                                            <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
                                        @enderror
                                    @else
                                        <span>{{ $cell['prefix'] }}{{ $cell['value'] !== '' ? number_format((float) $cell['value'], 0) : '—' }}</span>
                                        @if ($field === 'price')
                                            <span class="text-[#8C8474]">/</span>
                                            @if ($editingProductId === $product->id && $editingField === 'price_unit')
                                                <select
                                                    wire:model="editingValue"
                                                    wire:change="saveInlineEdit"
                                                    wire:blur="saveInlineEdit"
                                                    wire:keydown.escape.prevent="cancelInlineEdit"
                                                    x-init="$nextTick(() => $el.focus())"
                                                    @dblclick.stop
                                                    class="rounded-lg border border-[#C9A227] bg-white px-1.5 py-0.5 text-xs text-[#1E1E1E] shadow-sm focus:outline-none focus:ring-2 focus:ring-[#C9A227]/40"
                                                    aria-label="Edit price unit"
                                                >
                                                    @php $currentUnit = $product->priceUnitLabel(); @endphp
                                                    @foreach (\App\Models\Product::PRICE_UNIT_PRESETS as $preset)
                                                        <option value="{{ $preset }}">{{ $preset }}</option>
                                                    @endforeach
                                                    @if (! in_array($currentUnit, \App\Models\Product::PRICE_UNIT_PRESETS, true))
                                                        <option value="{{ $currentUnit }}">{{ $currentUnit }}</option>
                                                    @endif
                                                </select>
                                            @else
                                                <span
                                                    wire:dblclick.stop="startInlineEdit({{ $product->id }}, 'price_unit', '{{ $product->priceUnitLabel() }}')"
                                                    title="Double-click to edit unit"
                                                    class="text-xs text-[#6B6459] hover:text-[#1E1E1E]">{{ $product->priceUnitLabel() }}</span>
                                            @endif
                                        @endif
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-4 py-3 tabular-nums text-[#6B6459]" title="Total unit cost (COGS)">
                                ৳ {{ number_format($product->effectiveUnitCost(), 0) }}
                            </td>
                            @foreach ([
                                'commission' => ['value' => (string) (int) round((float) $product->commission), 'prefix' => '৳ ', 'nullable' => false],
                                'max_discount' => [
                                    'value' => $product->max_discount !== null ? (string) (int) round((float) $product->max_discount) : '',
                                    'prefix' => '৳ ',
                                    'nullable' => true,
                                ],
                            ] as $field => $cell)
                                <td
                                    class="px-4 py-3 tabular-nums {{ $editingProductId === $product->id && $editingField === $field ? '' : 'cursor-pointer select-none' }} {{ $field === 'commission' || $field === 'max_discount' ? 'text-[#6B6459]' : '' }}"
                                    title="Double-click to edit"
                                    @if (! ($editingProductId === $product->id && $editingField === $field))
                                        wire:dblclick="startInlineEdit({{ $product->id }}, '{{ $field }}', '{{ $cell['value'] }}')"
                                    @endif
                                >
                                    @if ($editingProductId === $product->id && $editingField === $field)
                                        <input
                                            type="number"
                                            min="0"
                                            step="1"
                                            wire:model="editingValue"
                                            wire:keydown.enter.prevent="saveInlineEdit"
                                            wire:keydown.escape.prevent="cancelInlineEdit"
                                            wire:blur="saveInlineEdit"
                                            x-init="$nextTick(() => { $el.focus(); $el.select() })"
                                            class="w-24 rounded-lg border border-[#C9A227] bg-white px-2 py-1 text-sm tabular-nums shadow-sm focus:outline-none focus:ring-2 focus:ring-[#C9A227]/40"
                                            aria-label="Edit {{ str_replace('_', ' ', $field) }}"
                                            @if ($cell['nullable']) placeholder="—" @endif
                                        >
                                        @error('editingValue')
                                            <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
                                        @enderror
                                    @elseif ($cell['nullable'] && $cell['value'] === '')
                                        <span class="text-[#8C8474]">—</span>
                                    @else
                                        {{ $cell['prefix'] }}{{ number_format((float) $cell['value'], 0) }}
                                    @endif
                                </td>
                            @endforeach

                            @php $stockCell = ['value' => (string) (int) $product->stock_quantity, 'prefix' => '']; @endphp
                            <td
                                class="px-4 py-3 tabular-nums {{ $editingProductId === $product->id && $editingField === 'stock_quantity' ? '' : 'cursor-pointer select-none' }}"
                                title="Double-click to edit"
                                @if (! ($editingProductId === $product->id && $editingField === 'stock_quantity'))
                                    wire:dblclick="startInlineEdit({{ $product->id }}, 'stock_quantity', '{{ $stockCell['value'] }}')"
                                @endif
                            >
                                @if ($editingProductId === $product->id && $editingField === 'stock_quantity')
                                    <input
                                        type="number"
                                        min="0"
                                        step="1"
                                        wire:model="editingValue"
                                        wire:keydown.enter.prevent="saveInlineEdit"
                                        wire:keydown.escape.prevent="cancelInlineEdit"
                                        wire:blur="saveInlineEdit"
                                        x-init="$nextTick(() => { $el.focus(); $el.select() })"
                                        class="w-24 rounded-lg border border-[#C9A227] bg-white px-2 py-1 text-sm tabular-nums shadow-sm focus:outline-none focus:ring-2 focus:ring-[#C9A227]/40"
                                        aria-label="Edit stock quantity"
                                    >
                                    @error('editingValue')
                                        <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
                                    @enderror
                                @else
                                    {{ $stockCell['prefix'] }}{{ number_format((float) $stockCell['value'], 0) }}
                                @endif
                            </td>

                            <td class="px-4 py-3">
                                <button type="button" wire:click="togglePublished({{ $product->id }})"
                                    class="text-xs rounded-full px-2.5 py-1 {{ $product->is_published ? 'bg-emerald-50 text-emerald-700' : 'bg-[#FAF6EF] text-[#8C8474]' }}">
                                    {{ $product->is_published ? 'Yes' : 'No' }}
                                </button>
                            </td>
                            <td class="px-4 py-3 align-middle">
                                <div class="flex flex-col items-start gap-2 min-w-[7.5rem]">
                                    @if ($product->priced_image_path)
                                        <a href="{{ route('admin.products.edit', $product) }}" wire:navigate
                                            class="shrink-0"
                                            title="View priced image">
                                            <img src="{{ \App\Support\StorefrontAssets::url($product->priced_image_path) }}"
                                                alt="Priced image for {{ $product->name }}"
                                                class="h-[7.5rem] w-[7.5rem] shrink-0 rounded object-cover border border-[#E7DFCF] bg-[#FAF6EF]">
                                        </a>
                                    @endif
                                    <button type="button"
                                        wire:click="generatePricedImage({{ $product->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="generatePricedImage({{ $product->id }})"
                                        class="rounded border border-[#C9A227] px-2 py-1 text-xs text-[#C9A227] hover:bg-[#FAF6EF] disabled:opacity-60 whitespace-nowrap">
                                        <span wire:loading.remove wire:target="generatePricedImage({{ $product->id }})">
                                            {{ $product->priced_image_path ? 'Rebuild' : 'Put price on image' }}
                                        </span>
                                        <span wire:loading wire:target="generatePricedImage({{ $product->id }})">Working…</span>
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right align-middle whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-3">
                                    <a href="{{ route('admin.products.show', $product) }}" wire:navigate
                                        class="text-[#6B6459] hover:text-[#C9A227] hover:underline">View</a>
                                    <a href="{{ route('admin.products.edit', $product) }}" wire:navigate class="text-[#C9A227] hover:underline">Edit</a>
                                    <button type="button"
                                        wire:click="delete({{ $product->id }})"
                                        wire:confirm="Delete “{{ $product->name }}”? This cannot be undone."
                                        class="text-rose-600 hover:underline">Delete</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="px-4 py-8 text-center text-[#8C8474]">No products found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($pageProductIds !== [])
        <div class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-[#EFE7D6] bg-white px-3.5 py-2 text-xs text-[#6B6459]">
            <label class="inline-flex cursor-pointer items-center gap-2 select-none font-medium text-[#2E2922]">
                <input type="checkbox"
                    @change="togglePage(@js($pageProductIds))"
                    :checked="allOnPage(@js($pageProductIds))"
                    aria-label="Select all products on this page"
                    class="h-4 w-4 rounded border-[#D8CEBC] text-[#C9A227] focus:ring-[#C9A227]">
                <span x-text="(allOnPage(@js($pageProductIds)) ? 'Deselect all' : 'Select all') + ' (' + {{ count($pageProductIds) }} + ')'">Select all ({{ count($pageProductIds) }})</span>
            </label>
            <div x-show="selected.length > 0" x-cloak class="flex items-center gap-2">
                <span class="tabular-nums"><span x-text="selected.length"></span> selected</span>
                <button type="button" @click="clearAll()" class="font-medium text-[#C9A227] hover:underline">
                    Clear
                </button>
            </div>
        </div>
    @endif

    @if ($products->hasPages())
        <div class="mt-4 rounded-2xl border border-[#E7DFCF] bg-white px-4 py-3">{{ $products->links() }}</div>
    @endif

    @teleport('body')
        <div wire:key="admin-products-modals">
        <div wire:key="put-price-modal-host">
            @if ($putPriceModalOpen)
                <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-4"
                    wire:click.self="closePutPriceModal"
                    wire:key="put-price-modal"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Put price on images">
                    <div class="flex max-h-[min(90dvh,40rem)] w-full max-w-3xl flex-col overflow-hidden rounded-xl bg-white shadow-xl"
                        wire:click.stop>
                        <div class="flex shrink-0 items-center justify-between gap-3 border-b border-[#EFE7D6] px-4 py-3">
                            <div>
                                <h2 class="font-semibold text-lg">Put price</h2>
                                <p class="mt-0.5 text-xs text-[#8C8474]">
                                    Centered, semi-blur overlay at 20% of the primary image. Rebuild later to tweak.
                                </p>
                            </div>
                            <button type="button" wire:click="closePutPriceModal"
                                class="shrink-0 rounded-full border border-[#E0D6C2] px-3 py-1.5 text-sm font-medium text-[#1E1E1E] hover:bg-[#FAF6EF]">
                                Close
                            </button>
                        </div>

                        <div class="max-h-[min(22rem,calc(90dvh-11rem))] overflow-y-auto px-4 py-3 space-y-3">
                            @if ($putPriceMessage)
                                <div class="rounded-lg bg-emerald-50 text-emerald-700 text-sm px-4 py-3">{{ $putPriceMessage }}</div>
                            @endif
                            @if ($putPriceErrors !== [])
                                <div class="rounded-lg bg-rose-50 text-rose-700 text-sm px-4 py-3 space-y-1">
                                    @foreach ($putPriceErrors as $error)
                                        <p>{{ $error }}</p>
                                    @endforeach
                                </div>
                            @endif

                            @if ($putPriceBatch === [])
                                <p class="text-sm text-[#6B6459]">
                                    {{ $putPriceTotalSaved > 0
                                        ? 'Finished pricing the selected products.'
                                        : 'No products with photos to price in the current selection or filters.' }}
                                </p>
                            @else
                                <p class="text-sm text-[#6B6459]">
                                    Showing {{ count($putPriceBatch) }} of {{ $putPriceRemaining }} selected
                                    (replaces existing priced images).
                                </p>
                                <ul class="grid grid-cols-5 gap-2">
                                    @foreach ($putPriceBatch as $row)
                                        <li wire:key="put-price-{{ $row['id'] }}" class="min-w-0">
                                            @if ($row['thumb'])
                                                <img src="{{ \App\Support\StorefrontAssets::url($row['thumb']) }}"
                                                    alt=""
                                                    class="aspect-square w-full rounded object-cover border border-[#E7DFCF] bg-[#FAF6EF]">
                                            @else
                                                <div class="aspect-square w-full rounded border border-[#E7DFCF] bg-[#FAF6EF]"></div>
                                            @endif
                                            <p class="mt-1 truncate text-xs font-medium text-[#1E1E1E]" title="{{ $row['name'] }}">{{ $row['name'] }}</p>
                                            <p class="text-[11px] tabular-nums text-[#8C8474]">Tk {{ $row['price'] }}</p>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>

                        <div class="flex shrink-0 items-center justify-end gap-2 border-t border-[#EFE7D6] px-4 py-3">
                            <button type="button" wire:click="closePutPriceModal"
                                class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm text-[#6B6459] hover:bg-[#FAF6EF]">
                                {{ $putPriceBatch === [] ? 'Done' : 'Cancel' }}
                            </button>
                            @if ($putPriceBatch !== [])
                                <button type="button"
                                    wire:click="applyPutPriceBatch"
                                    wire:loading.attr="disabled"
                                    wire:target="applyPutPriceBatch"
                                    @disabled($putPriceRunning)
                                    class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                                    <span wire:loading.remove wire:target="applyPutPriceBatch">
                                        {{ $putPriceRunning ? 'Saving next…' : 'Put price & next' }}
                                    </span>
                                    <span wire:loading wire:target="applyPutPriceBatch">Saving…</span>
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        </div>
        </div>
    @endteleport

    <div wire:key="bulk-ai-generate-modal-host">
        @if ($bulkAiModalOpen)
            <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-4"
                @unless ($bulkAiRunning) wire:click.self="closeBulkAiGenerateModal" @endunless
                wire:key="bulk-ai-generate-modal"
                role="dialog"
                aria-modal="true"
                aria-label="Generate images with AI">
                <div class="flex max-h-[min(90dvh,42rem)] w-full max-w-lg flex-col overflow-hidden rounded-xl bg-white shadow-xl"
                    wire:click.stop>
                    <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#EFE7D6] px-4 py-3">
                        <div>
                            <h2 class="font-semibold text-lg">Generate image with AI</h2>
                            <p class="mt-0.5 text-xs text-[#8C8474]">
                                Runs the selected prompt sequence on each product’s photo, one at a time.
                                Every step is saved as an admin-only image.
                            </p>
                        </div>
                        @unless ($bulkAiRunning)
                            <button type="button" wire:click="closeBulkAiGenerateModal"
                                class="shrink-0 rounded-full border border-[#E0D6C2] px-3 py-1.5 text-sm font-medium text-[#1E1E1E] hover:bg-[#FAF6EF]">
                                Close
                            </button>
                        @endunless
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto px-4 py-3 space-y-3">
                        @unless ($geminiConfigured)
                            <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                                Gemini is not configured. Set <code class="text-xs">GEMINI_API_KEY</code> before running.
                            </div>
                        @endunless

                        @if ($bulkAiMessage)
                            <div @class([
                                'rounded-lg text-sm px-4 py-3',
                                'bg-emerald-50 text-emerald-700' => ! $bulkAiRunning && str_starts_with($bulkAiMessage, 'Finished'),
                                'bg-[#FAF6EF] text-[#6B6459]' => $bulkAiRunning || ! str_starts_with($bulkAiMessage, 'Finished'),
                            ])>{{ $bulkAiMessage }}</div>
                        @endif

                        @if ($bulkAiRows === [])
                            <div>
                                <label class="block text-sm font-medium mb-1">AI prompt sequence</label>
                                @if ($aiPromptGroups->isEmpty())
                                    <p class="text-sm text-[#6B6459]">
                                        No prompt sequences yet.
                                        <a href="{{ route('admin.ai-prompts') }}" wire:navigate class="font-medium text-[#C9A227] hover:underline">Create one</a>
                                        first.
                                    </p>
                                @else
                                    <ul class="space-y-2">
                                        @foreach ($aiPromptGroups as $group)
                                            @php $stepCount = (int) ($group->prompts_count ?? $group->prompts->count()); @endphp
                                            <li>
                                                <label class="flex cursor-pointer items-start gap-3 rounded-lg border px-3 py-2.5 transition
                                                    {{ (int) $bulkAiPromptGroupId === $group->id
                                                        ? 'border-[#C9A227] bg-[#FAF6EF]'
                                                        : 'border-[#EFE7D6] hover:border-[#C9A227]/60' }}">
                                                    <input type="radio"
                                                        wire:model.live="bulkAiPromptGroupId"
                                                        value="{{ $group->id }}"
                                                        class="mt-1 border-[#C9A227] text-[#C9A227] focus:ring-[#C9A227]"
                                                        @disabled($bulkAiRunning)>
                                                    <span class="min-w-0">
                                                        <span class="block text-sm font-medium text-[#1E1E1E]">{{ $group->name }}</span>
                                                        <span class="mt-0.5 block text-xs text-[#8C8474]">
                                                            {{ $stepCount }} {{ $stepCount === 1 ? 'step' : 'steps' }}
                                                            @if ($group->prompts->isNotEmpty())
                                                                · {{ \Illuminate\Support\Str::limit($group->prompts->first()->prompt, 72) }}
                                                            @endif
                                                        </span>
                                                    </span>
                                                </label>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                @error('bulkAiPromptGroupId')
                                    <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                <p class="mt-3 text-xs text-[#8C8474]">
                                    {{ count($selected) }} selected product{{ count($selected) === 1 ? '' : 's' }}.
                                    Uses each product’s primary photo as the source.
                                </p>
                            </div>
                        @else
                            <ul class="space-y-2">
                                @foreach ($bulkAiRows as $row)
                                    <li wire:key="bulk-ai-{{ $row['id'] }}-{{ $row['status'] }}-{{ $row['step_current'] ?? 0 }}"
                                        class="rounded-lg border border-[#EFE7D6] px-3 py-2.5 space-y-2">
                                        <div class="flex items-start gap-3">
                                            <a href="{{ route('admin.products.edit', $row['id']) }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="shrink-0"
                                                title="Open product">
                                                @if ($row['thumb'])
                                                    <img src="{{ \App\Support\StorefrontAssets::url($row['thumb']) }}"
                                                        alt=""
                                                        class="h-12 w-12 rounded object-cover border border-[#E7DFCF] bg-[#FAF6EF]">
                                                @else
                                                    <div class="h-12 w-12 rounded border border-[#E7DFCF] bg-[#FAF6EF]"></div>
                                                @endif
                                            </a>
                                            <div class="min-w-0 flex-1">
                                                <a href="{{ route('admin.products.edit', $row['id']) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="block truncate text-sm font-medium text-[#C9A227] hover:underline"
                                                    title="{{ $row['name'] }}">
                                                    {{ $row['name'] }}
                                                </a>
                                                @if ($row['message'])
                                                    <p @class([
                                                        'mt-0.5 text-xs',
                                                        'text-rose-600' => $row['status'] === 'failed',
                                                        'text-[#6B6459]' => $row['status'] !== 'failed',
                                                    ])>{{ $row['message'] }}</p>
                                                @endif
                                            </div>
                                            <span @class([
                                                'shrink-0 text-[11px] font-semibold uppercase tracking-wide',
                                                'text-[#8C8474]' => $row['status'] === 'pending',
                                                'text-amber-700' => $row['status'] === 'generating',
                                                'text-emerald-700' => $row['status'] === 'success',
                                                'text-rose-600' => $row['status'] === 'failed',
                                            ])>
                                                @switch($row['status'])
                                                    @case('pending') Queued @break
                                                    @case('generating') Running @break
                                                    @case('success') Done @break
                                                    @case('failed') Failed @break
                                                    @default {{ $row['status'] }}
                                                @endswitch
                                            </span>
                                        </div>
                                        @if (in_array($row['status'], ['generating', 'success', 'failed'], true) && (int) ($row['step_total'] ?? 0) > 0)
                                            <div class="space-y-1">
                                                <div class="flex items-center justify-between gap-2 text-[11px] tabular-nums text-[#8C8474]">
                                                    <span>
                                                        @if ($row['status'] === 'generating')
                                                            Step {{ min((int) ($row['step_current'] ?? 0) + 1, (int) $row['step_total']) }}/{{ $row['step_total'] }}
                                                        @elseif ($row['status'] === 'success')
                                                            {{ $row['steps_saved'] }}/{{ $row['step_total'] }} saved
                                                        @else
                                                            {{ $row['steps_saved'] }}/{{ $row['step_total'] }}
                                                        @endif
                                                    </span>
                                                    <span>{{ (int) ($row['progress'] ?? 0) }}%</span>
                                                </div>
                                                <div class="h-1.5 overflow-hidden rounded-full bg-[#EFE7D6]" role="progressbar"
                                                    aria-valuenow="{{ (int) ($row['progress'] ?? 0) }}" aria-valuemin="0" aria-valuemax="100"
                                                    aria-label="AI progress for {{ $row['name'] }}">
                                                    <div @class([
                                                        'h-full rounded-full transition-[width] duration-300',
                                                        'bg-[#C9A227]' => $row['status'] === 'generating',
                                                        'bg-emerald-500' => $row['status'] === 'success',
                                                        'bg-rose-400' => $row['status'] === 'failed',
                                                    ]) style="width: {{ max(0, min(100, (int) ($row['progress'] ?? 0))) }}%"></div>
                                                </div>
                                            </div>
                                        @elseif ($row['status'] === 'pending')
                                            <div class="h-1.5 overflow-hidden rounded-full bg-[#EFE7D6]">
                                                <div class="h-full w-0 rounded-full bg-[#C9A227]"></div>
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-[#EFE7D6] px-4 py-3">
                        @unless ($bulkAiRunning)
                            <button type="button" wire:click="closeBulkAiGenerateModal"
                                class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm text-[#6B6459] hover:bg-[#FAF6EF]">
                                {{ $bulkAiRows === [] ? 'Cancel' : 'Done' }}
                            </button>
                        @endunless
                        @if ($bulkAiRows === [])
                            <button type="button"
                                wire:click="startBulkAiGenerate"
                                wire:loading.attr="disabled"
                                wire:target="startBulkAiGenerate"
                                @disabled(! $geminiConfigured || $aiPromptGroups->isEmpty())
                                class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                                <span wire:loading.remove wire:target="startBulkAiGenerate">Run on {{ count($selected) }} product{{ count($selected) === 1 ? '' : 's' }}</span>
                                <span wire:loading wire:target="startBulkAiGenerate">Starting…</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if (! $bulkVideoModalOpen)
            <div x-show="videoModalPending" x-cloak
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3 sm:p-4"
                role="dialog"
                aria-modal="true"
                aria-label="Loading video generator">
                <div class="w-full max-w-md rounded-2xl border border-[#EFE7D6] bg-white p-5 shadow-xl space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-[#2E2922]">Generate Product Videos (Veo)</h3>
                        <button type="button" @click="videoModalPending = false"
                            class="rounded-full p-1 text-[#8C8474] hover:bg-[#FAF6EF]" aria-label="Close">✕</button>
                    </div>
                    <p class="text-xs text-[#8C8474]">Preparing selected product(s)…</p>
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#EFE7D6]">
                        <div class="h-full w-1/2 animate-pulse rounded-full bg-[#C9A227]"></div>
                    </div>
                </div>
            </div>
        @endif

        @if ($bulkVideoModalOpen)
            @php
                $videoTotal = count($bulkVideoRows);
                $videoDone = collect($bulkVideoRows)->where('status', 'success')->count();
                $videoPolling = collect($bulkVideoRows)->firstWhere('status', 'polling');
                $videoPct = $videoTotal > 0
                    ? min(100, (int) round((($videoDone + ($videoPolling ? min(0.85, ((int) ($videoPolling['poll_count'] ?? 0) + 1) * 0.12) : 0)) / $videoTotal) * 100))
                    : 0;
            @endphp
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3 sm:p-4"
                x-init="videoModalPending = false"
                @if ($bulkVideoRunning) wire:poll.4s="stepBulkVideo" @endif
                role="dialog"
                aria-modal="true"
                aria-label="Generate product videos">
                <div class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-[#EFE7D6] bg-white shadow-xl">
                    <div class="flex shrink-0 items-center justify-between gap-2 border-b border-[#EFE7D6] px-4 py-3">
                        <div>
                            <h3 class="text-base font-semibold text-[#2E2922]">Generate Product Videos (Veo)</h3>
                            <p class="text-xs text-[#8C8474]">
                                Processes 1 product at a time and stops immediately on any error. Videos stay admin-only until you publish them.
                            </p>
                        </div>
                        @unless ($bulkVideoRunning)
                            <button type="button" wire:click="closeBulkVideoModal"
                                class="rounded-full p-1.5 text-[#8C8474] hover:bg-[#FAF6EF]" aria-label="Close">
                                ✕
                            </button>
                        @endunless
                    </div>

                    @if ($bulkVideoRunning || $videoDone > 0)
                        <div class="shrink-0 border-b border-[#EFE7D6] bg-[#FAF6EF]/60 px-4 py-2.5 space-y-1">
                            <div class="flex items-center justify-between text-[11px] font-medium text-[#6B6459] tabular-nums">
                                <span>{{ $videoDone }} / {{ $videoTotal }} completed</span>
                                <span>{{ $videoPct }}%</span>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#EFE7D6]">
                                <div class="h-full rounded-full bg-[#C9A227] transition-all duration-300" style="width: {{ $videoPct }}%"></div>
                            </div>
                        </div>
                    @endif

                    <div class="flex-1 space-y-4 overflow-y-auto px-4 py-4">
                        @if ($bulkVideoError)
                            <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2.5 text-xs text-rose-700">
                                <span class="font-semibold">Stopped:</span> {{ $bulkVideoError }}
                            </div>
                        @endif

                        @if ($bulkVideoMessage && ! $bulkVideoError)
                            <div class="rounded-lg border border-[#EFE7D6] bg-[#FAF6EF] px-3 py-2 text-xs text-[#6B6459]">
                                {{ $bulkVideoMessage }}
                            </div>
                        @endif

                        <div>
                            <label for="bulk-video-prompt" class="mb-1 block text-xs font-medium text-[#6B6459]">
                                Video instruction prompt
                            </label>
                            <textarea id="bulk-video-prompt"
                                rows="3"
                                wire:model="bulkVideoPrompt"
                                @disabled($bulkVideoRunning)
                                class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-xs text-[#2E2922] disabled:bg-[#FAF6EF]"></textarea>
                        </div>

                        <ul class="space-y-2.5">
                            @foreach ($bulkVideoRows as $row)
                                <li wire:key="bulk-video-row-{{ $row['id'] }}"
                                    class="rounded-lg border border-[#EFE7D6] px-3 py-2.5 space-y-2">
                                    <div class="flex items-start gap-3">
                                        @if ($row['thumb'])
                                            <img src="{{ $row['thumb'] }}"
                                                alt=""
                                                class="h-12 w-12 shrink-0 rounded border border-[#E7DFCF] bg-[#FAF6EF] object-cover">
                                        @else
                                            <div class="h-12 w-12 shrink-0 rounded border border-[#E7DFCF] bg-[#FAF6EF]"></div>
                                        @endif

                                        <div class="min-w-0 flex-1">
                                            <a href="{{ route('admin.products.edit', $row['id']) }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="block truncate text-sm font-medium text-[#C9A227] hover:underline">
                                                {{ $row['name'] }}
                                            </a>
                                            @if ($row['message'])
                                                <p @class([
                                                    'mt-0.5 text-xs',
                                                    'text-rose-600' => $row['status'] === 'failed',
                                                    'text-[#6B6459]' => $row['status'] !== 'failed',
                                                ])>{{ $row['message'] }}</p>
                                            @endif
                                        </div>

                                        <span @class([
                                            'shrink-0 text-[11px] font-semibold uppercase tracking-wide',
                                            'text-[#8C8474]' => $row['status'] === 'queued',
                                            'text-amber-700' => $row['status'] === 'polling',
                                            'text-emerald-700' => $row['status'] === 'success',
                                            'text-rose-600' => $row['status'] === 'failed',
                                        ])>
                                            @switch($row['status'])
                                                @case('queued') Queued @break
                                                @case('polling') Generating @break
                                                @case('success') Saved @break
                                                @case('failed') Error @break
                                                @default {{ $row['status'] }}
                                            @endswitch
                                        </span>
                                    </div>

                                    @if ($row['video_path'])
                                        <div class="flex flex-wrap items-center gap-3 pt-1">
                                            <video
                                                src="{{ $row['video_path'] }}"
                                                controls
                                                muted
                                                loop
                                                playsinline
                                                class="max-h-40 rounded-lg border border-[#E7DFCF] bg-black"></video>
                                            @unless ($bulkVideoRunning)
                                                <button type="button"
                                                    wire:click="deleteGeneratedVideo({{ $row['id'] }})"
                                                    class="rounded-full border border-rose-200 px-3 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50">
                                                    Delete video
                                                </button>
                                            @endunless
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-[#EFE7D6] px-4 py-3">
                        @if ($bulkVideoRunning)
                            <button type="button" wire:click="stopBulkVideo"
                                class="rounded-full border border-rose-200 px-4 py-2 text-sm font-medium text-rose-600 hover:bg-rose-50">
                                Stop
                            </button>
                        @else
                            <button type="button" wire:click="closeBulkVideoModal"
                                class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm text-[#6B6459] hover:bg-[#FAF6EF]">
                                Close
                            </button>
                            <button type="button"
                                wire:click="startBulkVideo"
                                wire:loading.attr="disabled"
                                wire:target="startBulkVideo"
                                class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                                <span wire:loading.remove wire:target="startBulkVideo">
                                    Start ({{ count($bulkVideoRows) }})
                                </span>
                                <span wire:loading wire:target="startBulkVideo">Starting…</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if (! $bulkSeoModalOpen)
            <div x-show="seoModalPending" x-cloak
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3 sm:p-4"
                role="dialog"
                aria-modal="true"
                aria-label="Loading SEO auto-fill">
                <div class="w-full max-w-md rounded-2xl border border-[#EFE7D6] bg-white p-5 shadow-xl space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-[#2E2922]">Auto-fill Product SEO</h3>
                        <button type="button" @click="seoModalPending = false"
                            class="rounded-full p-1 text-[#8C8474] hover:bg-[#FAF6EF]" aria-label="Close">✕</button>
                    </div>
                    <p class="text-xs text-[#8C8474]">Counting products…</p>
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#EFE7D6]">
                        <div class="h-full w-1/2 animate-pulse rounded-full bg-[#C9A227]"></div>
                    </div>
                </div>
            </div>
        @endif

        @if ($bulkSeoModalOpen)
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3 sm:p-4"
                x-data="{
                    running: {{ $bulkSeoRunning ? 'true' : 'false' }},
                    total: {{ (int) $bulkSeoTotal }},
                    processed: {{ (int) $bulkSeoProcessed }},
                    updated: {{ (int) $bulkSeoUpdated }},
                    error: @js($bulkSeoError),
                    statusText: @js($bulkSeoMessage),
                    timer: null,
                    get pct() {
                        return this.total > 0 ? Math.min(100, Math.round((this.processed / this.total) * 100)) : 0;
                    },
                    init() {
                        seoModalPending = false;
                        if (this.running) {
                            this.startPolling();
                        }
                    },
                    destroy() {
                        this.stopPolling();
                    },
                    startPolling() {
                        this.stopPolling();
                        this.timer = setInterval(async () => {
                            if (!this.running) {
                                this.stopPolling();
                                return;
                            }
                            try {
                                const res = await $wire.pollBulkSeoState();
                                this.applyState(res);
                            } catch (e) {}
                        }, 5000);
                    },
                    stopPolling() {
                        if (this.timer) {
                            clearInterval(this.timer);
                            this.timer = null;
                        }
                    },
                    async start() {
                        if (this.running) return;
                        this.error = null;
                        const res = await $wire.startBulkSeo();
                        this.applyState(res);
                        if (this.running) {
                            this.startPolling();
                        }
                    },
                    async stop() {
                        this.stopPolling();
                        const res = await $wire.stopBulkSeo();
                        this.applyState(res);
                        this.statusText = `Stopped. ${this.updated} updated out of ${this.total}.`;
                    },
                    applyState(res) {
                        if (!res) return;
                        this.running = Boolean(res.running);
                        this.total = Number(res.total ?? this.total);
                        this.processed = Number(res.processed ?? this.processed);
                        this.updated = Number(res.updated ?? this.updated);
                        this.error = res.error || null;
                        if (this.running) {
                            this.statusText = 'Running in background via cron (5/min). You can safely close this window.';
                        } else if (!this.error && res.finished_at) {
                            this.stopPolling();
                            this.statusText = `Finished! Updated SEO for ${this.updated} product(s).`;
                        } else if (this.error) {
                            this.stopPolling();
                            this.statusText = null;
                        }
                    }
                }"
                role="dialog"
                aria-modal="true"
                aria-label="Auto-fill product SEO">
                <div class="flex max-h-[90dvh] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-[#EFE7D6] bg-white shadow-xl">
                    <div class="flex shrink-0 items-center justify-between gap-2 border-b border-[#EFE7D6] px-4 py-3">
                        <div>
                            <h3 class="text-base font-semibold text-[#2E2922]">Auto-fill Product SEO (Cron)</h3>
                            <p class="text-xs text-[#8C8474]">Runs in background via server cron — closing browser won't stop it.</p>
                        </div>
                        <button type="button" @click="stopPolling()" wire:click="closeBulkSeoModal"
                            class="rounded-full p-1.5 text-[#8C8474] hover:bg-[#FAF6EF]" aria-label="Close">✕</button>
                    </div>

                    <div class="space-y-4 px-4 py-4">
                        <div x-show="error" x-cloak class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2.5 text-xs text-rose-700" x-text="error"></div>

                        <div x-show="statusText && !error" x-cloak class="rounded-lg border border-[#EFE7D6] bg-[#FAF6EF] px-3 py-2 text-xs text-[#6B6459]" x-text="statusText"></div>

                        <div class="space-y-2">
                            <p class="text-xs font-medium text-[#6B6459]">Scope</p>
                            <div class="flex flex-wrap gap-2">
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs {{ $bulkSeoScope === 'missing' ? 'border-[#C9A227] bg-[#FAF6EF] font-semibold text-[#2E2922]' : 'border-[#E0D6C2] text-[#6B6459]' }}">
                                    <input type="radio" wire:model.live="bulkSeoScope" value="missing" :disabled="running" class="text-[#C9A227] focus:ring-[#C9A227]">
                                    All missing SEO
                                </label>
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs {{ $bulkSeoScope === 'selected' ? 'border-[#C9A227] bg-[#FAF6EF] font-semibold text-[#2E2922]' : 'border-[#E0D6C2] text-[#6B6459]' }}">
                                    <input type="radio" wire:model.live="bulkSeoScope" value="selected" :disabled="running || selected.length === 0" class="text-[#C9A227] focus:ring-[#C9A227]">
                                    Selected (<span x-text="selected.length">{{ count($selected) }}</span>)
                                </label>
                            </div>
                            <p class="text-xs text-[#8C8474]">
                                Matching products: <span class="font-semibold text-[#2E2922] tabular-nums" x-text="total">{{ $bulkSeoTotal }}</span>
                            </p>
                        </div>

                        <div x-show="running || processed > 0" x-cloak class="space-y-1.5 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/50 p-3">
                            <div class="flex items-center justify-between text-xs font-medium text-[#6B6459] tabular-nums">
                                <span><span x-text="processed"></span> / <span x-text="total"></span> completed</span>
                                <span x-text="pct + '%'"></span>
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-[#EFE7D6]">
                                <div class="h-full rounded-full bg-[#C9A227] transition-all duration-300" :style="'width: ' + pct + '%'"></div>
                            </div>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-[#EFE7D6] px-4 py-3">
                        <button type="button" @click="stopPolling()" wire:click="closeBulkSeoModal"
                            class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm text-[#6B6459] hover:bg-[#FAF6EF]">
                            Close
                        </button>
                        <button type="button" x-show="running" x-cloak @click="stop()"
                            class="rounded-full border border-rose-200 px-4 py-2 text-sm font-medium text-rose-600 hover:bg-rose-50">
                            Stop
                        </button>
                        <button type="button" x-show="!running" @click="start()" :disabled="total === 0"
                            class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-50">
                            Start (<span x-text="total">{{ $bulkSeoTotal }}</span>)
                        </button>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
