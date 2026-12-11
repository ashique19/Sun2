<div>
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#1E1E1E]">Product Catalog &amp; Share Kit</h1>
            <p class="mt-0.5 text-xs sm:text-sm text-[#8C8474]">Download product photos and copy captions to post on your page.</p>
        </div>
        <a href="{{ route('reseller.orders.create') }}" wire:navigate
            class="rounded-full bg-[#C9A227] px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-[#b8931f]">
            + Create Order
        </a>
    </div>

    <div class="mb-5 flex flex-col gap-2 sm:flex-row sm:items-center">
        <input type="search"
            wire:model.live.debounce.300ms="search"
            placeholder="Search product name or SKU…"
            class="w-full sm:max-w-xs rounded-xl border border-[#E0D6C2] bg-white px-4 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
        <select wire:model.live="categoryId"
            class="w-full sm:w-56 rounded-xl border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
            <option value="">All categories</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
            @endforeach
        </select>
    </div>

    <div class="grid gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($products as $product)
            @php
                $thumb = $product->images->first()?->path;
                $photoUrl = $thumb ? \App\Support\StorefrontAssets::url($thumb) : null;
                $plainDesc = trim(strip_tags((string) ($product->description_bn ?: $product->description ?: '')));
                $shareCopy = $product->name
                    ."\nদাম: ৳".number_format((float) $product->price, 0)
                    .($plainDesc !== '' ? "\n\n".\Illuminate\Support\Str::limit($plainDesc, 240) : '');
            @endphp
            <div wire:key="reseller-cat-{{ $product->id }}" class="flex flex-col overflow-hidden rounded-xl border border-[#EFE7D6] bg-white">
                <div class="aspect-square bg-[#FAF6EF] overflow-hidden">
                    @if ($photoUrl)
                        <img src="{{ $photoUrl }}" alt="{{ $product->name }}" class="h-full w-full object-cover" loading="lazy">
                    @else
                        <div class="flex h-full w-full items-center justify-center text-xs text-[#8C8474]">No image</div>
                    @endif
                </div>
                <div class="flex flex-1 flex-col p-4">
                    <div class="text-sm font-semibold text-[#1E1E1E] line-clamp-2">{{ $product->name }}</div>
                    <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-bold tabular-nums text-[#1E1E1E]">&#2547; {{ number_format((float) $product->price, 0) }}</span>
                        @if ((float) $product->commission > 0)
                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                                Commission: &#2547; {{ number_format((float) $product->commission, 0) }}
                            </span>
                        @endif
                        <span class="text-[#8C8474]">Stock: {{ (int) $product->stock_quantity }}</span>
                    </div>

                    <div class="mt-auto pt-3 flex flex-wrap items-center gap-2 border-t border-[#F0EBE0]">
                        @if ($photoUrl)
                            <a href="{{ $photoUrl }}" download="{{ \Illuminate\Support\Str::slug($product->name) }}.jpg"
                                class="rounded-full border border-[#E0D6C2] px-3 py-1.5 text-xs font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]">
                                Download photo
                            </a>
                        @endif
                        <button type="button"
                            x-data="{ copied: false }"
                            data-copy-text="{{ $shareCopy }}"
                            x-on:click="
                                navigator.clipboard?.writeText($el.dataset.copyText).then(() => {
                                    copied = true;
                                    setTimeout(() => copied = false, 2000);
                                });
                            "
                            class="rounded-full border border-[#E0D6C2] px-3 py-1.5 text-xs font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]">
                            <span x-text="copied ? 'Copied!' : 'Copy caption'">Copy caption</span>
                        </button>
                    </div>
                </div>
            </div>
        @empty
            <div class="sm:col-span-2 lg:col-span-3 rounded-xl border border-[#EFE7D6] bg-white p-8 text-center text-sm text-[#8C8474]">
                No in-stock products found.
            </div>
        @endforelse
    </div>

    <div class="mt-5">{{ $products->links() }}</div>
</div>
