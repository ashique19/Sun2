<div x-data="productImageUploader(@js($this->getId()))">
    @assets
        @vite(['resources/js/admin-product-images.js', 'resources/js/admin-rich-text-editor.js'])
    @endassets

    @php
        $primaryThumbPath = $product?->catalogImagesExcludingPriced()->first()?->path
            ?? $product?->images->first()?->path;
        $primaryThumbUrl = $primaryThumbPath
            ? (\App\Support\StorefrontAssets::mediumUrl($primaryThumbPath) ?? \App\Support\StorefrontAssets::url($primaryThumbPath))
            : null;
        $primaryThumbLargeUrl = $primaryThumbPath
            ? (\App\Support\StorefrontAssets::largestAvailableUrl($primaryThumbPath) ?? \App\Support\StorefrontAssets::url($primaryThumbPath))
            : null;
    @endphp

    @if ($message)
        <x-admin.toast
            :message="$message"
            :type="str_starts_with((string) $message, 'Warning:') ? 'warning' : 'success'"
            dismiss-method="dismissMessage"
            :ms="3500"
            data-product-edit-toast
        />
    @endif

    @if ($errors->isNotEmpty())
        <x-admin.toast
            :message="$errors->count() > 1
                ? $errors->first().' (+'.($errors->count() - 1).' more)'
                : $errors->first()"
            type="error"
            :ms="5500"
            data-product-edit-error-toast
        />
    @endif

    <form
        @submit.prevent="submitProduct()"
        x-data="{ activeTab: @js($product ? 'basics' : 'media'), filtersOpen: false, headerThumbOpen: false }"
        @product-autofilled.window="activeTab = 'basics'"
        @keydown.escape.window="headerThumbOpen = false"
        class="flex flex-col gap-3 pb-24 md:pb-6"
        data-product-edit-form>

        {{-- Sticky Product Name + Thumb + 4-Tab Bar (floats cleanly below #admin-mobile-top-bar on mobile) --}}
        <div class="sticky top-[65px] z-10 -mx-4 border-b border-[#EFE7D6] bg-[#FAF8F4]/95 px-4 py-2 backdrop-blur md:static md:mx-0 md:border-0 md:bg-transparent md:p-0 md:backdrop-blur-none space-y-2">
            <div class="flex items-center justify-between gap-2.5">
                <div class="flex min-w-0 flex-1 items-center gap-2">
                    <a href="{{ route('admin.products', ($listFilters ?? \App\Support\AdminProductListFilters::recall())->queryParameters()) }}"
                        wire:navigate
                        title="Back to Products"
                        aria-label="Back to Products"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                            <path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.612l4.158 3.96a.75.75 0 1 1-1.04 1.08l-5.5-5.25a.75.75 0 0 1 0-1.08l5.5-5.25a.75.75 0 1 1 1.04 1.08L5.612 9.25H16.25A.75.75 0 0 1 17 10Z" clip-rule="evenodd" />
                        </svg>
                    </a>
                    <h1 class="font-serif text-lg sm:text-2xl font-semibold truncate text-[#1E1E1E]">
                        {{ $product?->name ?? 'Create Product' }}
                    </h1>
                </div>
                @if ($primaryThumbUrl && $primaryThumbLargeUrl)
                    <button type="button"
                        @click="headerThumbOpen = true"
                        title="View product image larger"
                        aria-label="View product image larger"
                        class="shrink-0 overflow-hidden rounded-lg border border-[#E0D6C2] bg-[#FAF6EF] p-0 cursor-zoom-in hover:ring-2 hover:ring-[#C9A227]/60 focus:outline-none focus:ring-2 focus:ring-[#C9A227]">
                        <img src="{{ $primaryThumbUrl }}"
                            alt="{{ $product?->name }}"
                            class="h-9 w-9 object-cover">
                    </button>
                    <template x-teleport="body">
                        <div x-show="headerThumbOpen" x-cloak
                            @click.self="headerThumbOpen = false"
                            class="fixed inset-0 z-[95] flex items-center justify-center bg-black/85 p-4"
                            role="dialog"
                            aria-modal="true"
                            aria-label="Enlarged product image">
                            <button type="button"
                                @click="headerThumbOpen = false"
                                class="absolute right-4 top-4 rounded-full bg-white/95 px-3.5 py-1.5 text-xs font-semibold text-[#1E1E1E] hover:bg-white">
                                Close
                            </button>
                            <img src="{{ $primaryThumbLargeUrl }}"
                                alt="{{ $product?->name }}"
                                class="max-h-[90vh] max-w-[95vw] rounded-lg object-contain shadow-2xl"
                                @click.stop>
                        </div>
                    </template>
                @endif
            </div>

            {{-- 4-Tab Bar (4-col grid so it never scrolls horizontally or triggers swipe nav) --}}
            <div class="rounded-xl border border-[#EFE7D6] bg-white p-1 shadow-xs">
                <div class="grid grid-cols-4 gap-1 text-[11px] sm:text-sm font-medium">
                    <button type="button"
                        @click="activeTab = 'media'"
                        :class="activeTab === 'media' ? 'bg-[#C9A227] text-white shadow-xs' : 'text-[#6B6459] hover:bg-[#FAF6EF] hover:text-[#1E1E1E]'"
                        class="truncate rounded-lg px-1.5 py-1.5 text-center transition">
                        Media ({{ $product?->images?->count() ?? 0 }})
                    </button>
                    <button type="button"
                        @click="activeTab = 'basics'"
                        :class="activeTab === 'basics' ? 'bg-[#C9A227] text-white shadow-xs' : 'text-[#6B6459] hover:bg-[#FAF6EF] hover:text-[#1E1E1E]'"
                        class="truncate rounded-lg px-1.5 py-1.5 text-center transition">
                        Basics
                    </button>
                    <button type="button"
                        @click="activeTab = 'tags'"
                        :class="activeTab === 'tags' ? 'bg-[#C9A227] text-white shadow-xs' : 'text-[#6B6459] hover:bg-[#FAF6EF] hover:text-[#1E1E1E]'"
                        class="truncate rounded-lg px-1.5 py-1.5 text-center transition">
                        Tags ({{ count($selectedTagIds) }})
                    </button>
                    <button type="button"
                        @click="activeTab = 'costs'"
                        :class="activeTab === 'costs' ? 'bg-[#C9A227] text-white shadow-xs' : 'text-[#6B6459] hover:bg-[#FAF6EF] hover:text-[#1E1E1E]'"
                        class="truncate rounded-lg px-1.5 py-1.5 text-center transition">
                        Costs
                    </button>
                </div>
            </div>
        </div>

        @if ($product)
            <div class="flex flex-wrap items-center gap-2">
                <x-admin.product-neighbor-nav :product="$product" route-name="admin.products.edit" />
                <x-admin.product-list-filters-toggle :filters="$listFilters" />
                <a href="{{ route('product.show', $product) }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-storefront-product-link
                    class="rounded-lg border border-[#C9A227] px-3 py-1.5 text-xs sm:text-sm font-medium text-[#C9A227] hover:bg-[#FAF6EF]"
                    title="{{ $product->is_published ? 'Open this product on the storefront' : 'Storefront URL (unpublished products return 404)' }}">
                    <span class="hidden sm:inline">View on store</span><span class="sm:hidden">Store</span> ↗
                </a>
                <button type="button"
                    wire:click="duplicateProduct"
                    wire:loading.attr="disabled"
                    wire:target="duplicateProduct"
                    class="rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs sm:text-sm font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E] disabled:opacity-60">
                    <span wire:loading.remove wire:target="duplicateProduct">Duplicate</span>
                    <span wire:loading wire:target="duplicateProduct">Duplicating…</span>
                </button>
            </div>

            <x-admin.product-list-filters
                :categories="$categories"
                :filters="$listFilters"
                collapsible
                icon-toggle
            />
        @endif

        <div x-show="activeTab === 'basics'" class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6 space-y-4" data-product-edit-details>
            <h2 class="font-semibold text-lg">Product details</h2>
            <div class="grid sm:grid-cols-2 gap-4 max-w-4xl">
                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium mb-1">Name</label>
                    <input type="text" wire:model.live="name" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                    @error('name') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium mb-1">Category</label>
                    <div class="flex flex-wrap items-center gap-2">
                        <select wire:model.live="category_id" class="min-w-0 flex-1 rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                            <option value="">— None —</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @php
                            $selectedCategory = $categories->firstWhere('id', (int) $this->category_id);
                        @endphp
                        @if ($selectedCategory)
                            <a href="{{ route('admin.categories.edit', $selectedCategory) }}" wire:navigate
                                class="shrink-0 text-sm font-medium text-[#C9A227] hover:underline">
                                Edit category
                            </a>
                        @endif
                    </div>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <input type="text" wire:model="newCategoryName" placeholder="New category name"
                            class="min-w-0 flex-1 rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                        <button type="button" wire:click="createCategory"
                            class="shrink-0 rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm font-medium text-[#6B6459] hover:border-[#C9A227] hover:bg-[#FAF6EF] hover:text-[#C9A227]">
                            Create category
                        </button>
                    </div>
                    @error('newCategoryName') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Price (&#2547;)</label>
                    <input type="number" min="0" step="1" wire:model.live="price" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                    @error('price') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Stock quantity</label>
                    <input type="number" wire:model.live="stock_quantity" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Main cost / purchase price (&#2547;)</label>
                    <input type="number" min="0" step="1" wire:model.live="purchase_price"
                        class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                    <p class="mt-1 text-xs text-[#8C8474]">
                        Supplier buy price or main material. Total unit cost can include packaging heads in Costs.
                    </p>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Price unit</label>
                    <div class="flex flex-wrap gap-2 mb-2">
                        @foreach (\App\Models\Product::PRICE_UNIT_PRESETS as $preset)
                            <button type="button"
                                wire:click="$set('price_unit', '{{ $preset }}')"
                                @class([
                                    'rounded-full border px-3 py-1 text-sm',
                                    'border-[#C9A227] bg-[#FAF6EF] font-semibold text-[#C9A227]' => $price_unit === $preset,
                                    'border-[#E0D6C2] text-[#6B6459] hover:border-[#C9A227] hover:bg-[#FAF6EF]' => $price_unit !== $preset,
                                ])>
                                {{ $preset }}
                            </button>
                        @endforeach
                    </div>
                    <input type="text" wire:model.live="price_unit" maxlength="40" placeholder="পিস"
                        class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                    <p class="mt-1 text-xs text-[#8C8474]">Shown on priced images as ৳price/unit (e.g. পিস, জোড়া, সেট, মালা+দুল).</p>
                    @error('price_unit') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>

                {{-- Collapsed Advanced & SEO Accordion --}}
                <div class="sm:col-span-2 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/40" x-data="{ advancedOpen: false }">
                    <button type="button"
                        @click="advancedOpen = ! advancedOpen"
                        :aria-expanded="advancedOpen.toString()"
                        class="flex w-full items-center justify-between gap-2 px-4 py-2.5 text-left text-xs font-semibold text-[#6B6459] hover:text-[#1E1E1E]">
                        <span>Advanced &amp; SEO (Slug, SKU, SEO, Video URL, Discounts)</span>
                        <span x-text="advancedOpen ? '▲' : '▼'" class="text-[10px]">▼</span>
                    </button>
                    <div x-show="advancedOpen" x-cloak class="grid sm:grid-cols-2 gap-4 border-t border-[#EFE7D6] p-4">
                        <div>
                            <label class="block text-sm font-medium mb-1">Slug</label>
                            <input type="text" wire:model.live="slug" class="w-full rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm">
                            @error('slug') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">SKU</label>
                            <input type="text" wire:model.live="sku" class="w-full rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm">
                        </div>
                        <div class="sm:col-span-2">
                            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                                <label class="block text-sm font-medium">SEO title</label>
                                <button type="button"
                                    wire:click="generateSeoWithAi"
                                    wire:loading.attr="disabled"
                                    wire:target="generateSeoWithAi"
                                    @disabled(! $geminiConfigured)
                                    class="rounded-full border border-[#C9A227] bg-white px-3 py-1 text-xs font-semibold text-[#C9A227] hover:bg-[#FAF6EF] disabled:cursor-not-allowed disabled:opacity-50">
                                    <span wire:loading.remove wire:target="generateSeoWithAi">
                                        {{ trim((string) $meta_title) !== '' || trim((string) $meta_description) !== '' ? 'Re-phrase SEO with AI' : 'Generate SEO with AI' }}
                                    </span>
                                    <span wire:loading wire:target="generateSeoWithAi">Generating…</span>
                                </button>
                            </div>
                            <input type="text" wire:model="meta_title" maxlength="255"
                                placeholder="Optional — defaults to product name"
                                class="w-full rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm">
                            @error('meta_title') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium mb-1">SEO description</label>
                            <textarea wire:model="meta_description" rows="3" maxlength="500"
                                placeholder="Optional — used for search snippets and social previews"
                                class="w-full rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm"></textarea>
                            @error('meta_description') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium mb-1">Video URL (Facebook Reel / Instagram Reel / YouTube Shorts)</label>
                            <input type="url" wire:model="video_url" maxlength="500"
                                placeholder="https://www.facebook.com/reel/... or https://youtube.com/shorts/..."
                                class="w-full rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm">
                            <p class="mt-1 text-xs text-[#8C8474]">Auto-filled when you publish a video post for this product, or paste a social Reel/Shorts link manually.</p>
                            @error('video_url') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">Display order</label>
                            <input type="number" wire:model.live="display_order" class="w-full rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">Regular price (&#2547;)</label>
                            <input type="number" min="0" step="1" wire:model.live="compare_at_price" placeholder="Optional 'was' price"
                                class="w-full rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm">
                            <p class="mt-1 text-xs text-[#8C8474]">Optional "was" price shown with strikethrough. Must be greater than selling price.</p>
                            @error('compare_at_price') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">Total unit cost (&#2547;)</label>
                            <input type="text" value="{{ $unit_cost_display }}" readonly
                                class="w-full rounded-lg border border-[#E0D6C2] bg-[#FAF6EF] px-4 py-2 text-sm text-[#6B6459]">
                            <p class="mt-1 text-xs text-[#8C8474]">Used for COGS on orders. Main + other materials + cost heads.</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">Reseller commission (&#2547; / unit)</label>
                            <input type="number" min="0" step="1" wire:model.live="commission" class="w-full rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm">
                            <p class="mt-1 text-xs text-[#8C8474]">Base commission at catalog price. Reseller markup above price is added on top.</p>
                            @error('commission') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">Max coupon discount (&#2547; / unit)</label>
                            <input type="number" min="0" step="1" wire:model.live="max_discount" placeholder="Uncapped"
                                class="w-full rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm">
                            <p class="mt-1 text-xs text-[#8C8474]">Caps stacked coupon discounts per unit. Leave blank for no cap.</p>
                            @error('max_discount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
                <div class="sm:col-span-2 space-y-3">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-medium text-[#1E1E1E]">Descriptions</h3>
                            <p class="mt-0.5 text-xs text-[#8C8474]">
                                Storefront prefers Bangla when present, rendered as formatted HTML.
                            </p>
                        </div>
                        <button type="button"
                            wire:click="generateDescriptionsFromImage"
                            wire:loading.attr="disabled"
                            wire:target="generateDescriptionsFromImage"
                            @disabled(! $geminiConfigured)
                            class="rounded-lg border border-[#1F4E79] bg-white px-3 py-1.5 text-sm font-medium text-[#1F4E79] hover:bg-[#FAF6EF] disabled:cursor-not-allowed disabled:opacity-50"
                            title="{{ $geminiConfigured ? 'Send the primary product image to Gemini' : 'Set GEMINI_API_KEY to enable' }}">
                            <span wire:loading.remove wire:target="generateDescriptionsFromImage">
                                Generate EN + BN from image
                            </span>
                            <span wire:loading wire:target="generateDescriptionsFromImage">
                                Generating…
                            </span>
                        </button>
                    </div>

                    @if ($aiDescriptionError)
                        <p class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700" data-ai-description-error>
                            {{ $aiDescriptionError }}
                        </p>
                    @endif
                    @if ($aiDescriptionMessage)
                        <p class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800" data-ai-description-message>
                            {{ $aiDescriptionMessage }}
                        </p>
                    @endif
                    @unless ($geminiConfigured)
                        <p class="text-xs text-[#8C8474]">Gemini is not configured (<code class="text-[11px]">GEMINI_API_KEY</code>).</p>
                    @endunless

                    <x-admin.rich-text-editor label="English description" property="description" />
                    <x-admin.rich-text-editor label="Bangla description" property="description_bn" />
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model.live="is_published" class="rounded border-[#E0D6C2] text-[#C9A227]">
                    Published on storefront
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model.live="is_featured" class="rounded border-[#E0D6C2] text-[#C9A227]">
                    Featured
                </label>
            </div>
        </div>

        <section x-show="activeTab === 'costs'" x-cloak class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6 space-y-5" data-product-edit-costs>
            <div>
                <h2 class="font-semibold text-lg">Cost breakdown (BOM)</h2>
                <p class="mt-1 text-xs text-[#8C8474]">
                    Link materials and other per-piece heads. Totals save into main cost + unit cost (used for COGS).
                    Manage the catalog under <a href="{{ route('admin.materials') }}" wire:navigate class="text-[#C9A227] hover:underline">Materials</a>.
                </p>
            </div>

            @if ($product)
                <div class="overflow-hidden rounded-lg border border-[#EFE7D6]">
                    <table class="w-full text-sm">
                        <thead class="bg-[#FAF6EF] text-left text-[#6B6459]">
                            <tr>
                                <th class="px-3 py-2 font-medium">Material</th>
                                <th class="px-3 py-2 font-medium">Qty / piece</th>
                                <th class="px-3 py-2 font-medium">Line cost</th>
                                <th class="px-3 py-2 font-medium">Primary</th>
                                <th class="px-3 py-2 font-medium"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E7DFCF]">
                            @forelse ($product->materials as $material)
                                @php
                                    $lineCost = round((float) $material->pivot->quantity * (float) $material->unit_cost, 2);
                                @endphp
                                <tr wire:key="bom-material-{{ $material->id }}">
                                    <td class="px-3 py-2">
                                        <div class="font-medium">{{ $material->name }}</div>
                                        <div class="text-xs text-[#8C8474]">৳{{ number_format((float) $material->unit_cost, 2) }} / {{ $material->unit }}</div>
                                    </td>
                                    <td class="px-3 py-2">
                                        <input type="number" min="0.001" step="0.001" value="{{ $material->pivot->quantity }}"
                                            wire:change="updateBomQuantity({{ $material->id }}, $event.target.value)"
                                            class="w-24 rounded-lg border border-[#E0D6C2] px-2 py-1 text-sm">
                                    </td>
                                    <td class="px-3 py-2 tabular-nums">৳{{ number_format($lineCost, 2) }}</td>
                                    <td class="px-3 py-2">
                                        @if ($material->pivot->is_primary)
                                            <span class="text-xs font-semibold text-emerald-700">Main</span>
                                        @else
                                            <button type="button" wire:click="setBomPrimary({{ $material->id }})"
                                                class="text-xs text-[#C9A227] hover:underline">Make main</button>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <button type="button" wire:click="removeBomMaterial({{ $material->id }})"
                                            class="text-xs text-rose-600 hover:underline">Remove</button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-3 py-4 text-center text-[#8C8474]">No materials linked yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="grid gap-3 sm:grid-cols-4">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-[#6B6459]">Add material</label>
                        <select wire:model="bomMaterialId" class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm">
                            <option value="">Select…</option>
                            @foreach ($materialsForBom as $materialOption)
                                <option value="{{ $materialOption->id }}">{{ $materialOption->name }} (৳{{ number_format((float) $materialOption->unit_cost, 2) }})</option>
                            @endforeach
                        </select>
                        @error('bomMaterialId') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-[#6B6459]">Qty / piece</label>
                        <input type="number" min="0.001" step="0.001" wire:model="bomQuantity" class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm">
                        @error('bomQuantity') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col justify-end gap-2">
                        <label class="inline-flex items-center gap-2 text-xs">
                            <input type="checkbox" wire:model="bomIsPrimary" class="rounded border-[#E0D6C2] text-[#C9A227]">
                            Primary (main cost)
                        </label>
                        <button type="button" wire:click="addBomMaterial"
                            class="rounded-full border border-[#C9A227] px-4 py-2 text-sm font-semibold text-[#C9A227] hover:bg-[#FAF6EF]">
                            Add
                        </button>
                    </div>
                </div>

                <div>
                    <h3 class="mb-2 text-sm font-semibold">Other cost heads / piece</h3>
                    <ul class="mb-3 space-y-1 text-sm">
                        @forelse ($product->costHeads as $head)
                            <li wire:key="cost-head-{{ $head->id }}" class="flex items-center justify-between rounded-lg border border-[#EFE7D6] px-3 py-2">
                                <span>{{ $head->name }} — ৳{{ number_format((float) $head->amount, 2) }}</span>
                                <button type="button" wire:click="removeCostHead({{ $head->id }})" class="text-xs text-rose-600 hover:underline">Remove</button>
                            </li>
                        @empty
                            <li class="text-xs text-[#8C8474]">e.g. packaging labour, electricity share</li>
                        @endforelse
                    </ul>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <input type="text" wire:model="costHeadName" placeholder="Head name" class="rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm sm:col-span-1">
                        <input type="number" min="0" step="0.01" wire:model="costHeadAmount" placeholder="Amount" class="rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm">
                        <button type="button" wire:click="addCostHead"
                            class="rounded-full border border-[#C9A227] px-4 py-2 text-sm font-semibold text-[#C9A227] hover:bg-[#FAF6EF]">
                            Add head
                        </button>
                    </div>
                    @error('costHeadName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    @error('costHeadAmount') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            @else
                <p class="text-sm text-[#8C8474]">Save the product first, then link materials and cost heads.</p>
            @endif
        </section>

        <section x-show="activeTab === 'media'" x-cloak class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6 space-y-6" data-product-edit-images>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-lg">Product images</h2>
                    <p class="text-xs text-[#8C8474] mt-1">
                        Choose images below, then tap <strong>{{ $product ? 'Save Product' : 'Create Product' }}</strong> to save them with the product.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($product?->images->count() >= 2)
                        <button type="button"
                            data-make-collage
                            @click="openCollage()"
                            :disabled="collageSelected.length < 2 || collageSaving"
                            class="rounded-full border border-[#C9A227] px-4 py-2 text-sm font-medium text-[#C9A227] hover:bg-[#FAF6EF] disabled:cursor-not-allowed disabled:opacity-50">
                            Make collage
                            <span x-show="collageSelected.length > 0" x-text="'(' + collageSelected.length + ')'"></span>
                        </button>
                    @endif
                    <button type="button"
                        data-product-autofill-btn
                        @click="autofillFromQueue()"
                        :disabled="autofilling || (queue.length === 0 && {{ ($product?->images->count() ?? 0) === 0 ? 'true' : 'false' }})"
                        class="rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b89220] disabled:cursor-not-allowed disabled:opacity-50">
                        <span x-show="!autofilling">Autofill from photos</span>
                        <span x-show="autofilling" x-cloak>Autofilling…</span>
                    </button>
                    <button type="button" wire:click="openAiGenerateModal"
                        class="rounded-full border border-[#C9A227] px-4 py-2 text-sm font-medium text-[#C9A227] hover:bg-[#FAF6EF]">
                        Generate with AI
                    </button>
                    <p class="text-xs text-[#8C8474]">{{ $product?->images->count() ?? 0 }} saved · <span x-text="queue.length"></span> pending</p>
                </div>
            </div>
            @if ($autofillMessage)
                <p class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800">{{ $autofillMessage }}</p>
            @endif
            @if ($autofillError)
                <p class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ $autofillError }}</p>
            @endif

            @if ($product?->images->isNotEmpty())
                @php
                    $publicImages = $product->images->where('is_admin_only', false)->values();
                    $adminOnlyImages = $product->images->where('is_admin_only', true)->values();
                    $publicLightboxItems = $publicImages->map(fn ($img): array => [
                        'url' => route('admin.products.images.raw', [$product, $img]).'?v='.rawurlencode(md5((string) $img->path).'-'.$imagesEpoch),
                        'alt' => (string) ($img->alt ?: $product->name),
                    ])->values()->all();
                    $adminLightboxItems = $adminOnlyImages->map(fn ($img): array => [
                        'url' => route('admin.products.images.raw', [$product, $img]).'?v='.rawurlencode(md5((string) $img->path).'-'.$imagesEpoch),
                        'alt' => (string) ($img->alt ?: $product->name),
                    ])->values()->all();
                @endphp
                <div class="space-y-6"
                    x-data="{
                        lbOpen: false,
                        lbItems: [],
                        lbIndex: 0,
                        lbTouchX: 0,
                        openLb(items, idx) {
                            this.lbItems = items || [];
                            this.lbIndex = idx;
                            this.lbOpen = true;
                        },
                        prevLb() {
                            if (!this.lbItems.length) return;
                            this.lbIndex = (this.lbIndex - 1 + this.lbItems.length) % this.lbItems.length;
                        },
                        nextLb() {
                            if (!this.lbItems.length) return;
                            this.lbIndex = (this.lbIndex + 1) % this.lbItems.length;
                        },
                        onLbTouchEnd(e) {
                            const dx = (e.changedTouches[0]?.clientX ?? 0) - this.lbTouchX;
                            if (Math.abs(dx) > 40) {
                                dx < 0 ? this.nextLb() : this.prevLb();
                            }
                        }
                    }"
                    @keydown.escape.window="lbOpen = false"
                    @keydown.arrow-left.window="if (lbOpen) prevLb()"
                    @keydown.arrow-right.window="if (lbOpen) nextLb()">

                    {{-- Storefront Gallery (public images) --}}
                    <div>
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-sm font-medium">Saved images ({{ $publicImages->count() }})</h3>
                            @if ($product->images->count() >= 2)
                                <p class="text-xs text-[#8C8474]">Tap image for fullscreen · Select 2+ for Collage.</p>
                            @endif
                        </div>
                        @if ($publicImages->isEmpty())
                            <p class="text-xs text-[#8C8474]">No public storefront images yet.</p>
                        @else
                            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                @foreach ($publicImages as $pubIdx => $image)
                                    @php
                                        $galleryPreviewUrl = route('admin.products.images.raw', [$product, $image])
                                            .'?v='.rawurlencode(md5((string) $image->path).'-'.$imagesEpoch);
                                    @endphp
                                    <li wire:key="product-image-{{ $image->id }}-{{ md5((string) $image->path) }}-{{ $imagesEpoch }}"
                                        class="rounded-xl border border-[#EFE7D6] p-3 space-y-3">
                                        <div class="relative aspect-square rounded-lg overflow-hidden bg-[#FAF6EF]">
                                            <img src="{{ $galleryPreviewUrl }}" alt="{{ $image->alt }}"
                                                @click="openLb(@js($publicLightboxItems), {{ $pubIdx }})"
                                                class="w-full h-full object-cover cursor-zoom-in" loading="eager">
                                            @if ($image->is_primary)
                                                <span class="pointer-events-none absolute top-2 left-2 rounded bg-[#C9A227] px-2 py-0.5 text-[10px] font-semibold text-white">Primary</span>
                                            @endif
                                            <label @click.stop class="absolute bottom-2 left-2 inline-flex items-center gap-1.5 rounded-full bg-white/95 px-2 py-1 text-[11px] font-medium text-[#1E1E1E] shadow-sm ring-1 ring-[#E0D6C2]"
                                                data-collage-select>
                                                <input type="checkbox"
                                                    class="rounded border-[#E0D6C2] text-[#C9A227] focus:ring-[#C9A227]/40"
                                                    :checked="isCollageSelected({{ $image->id }})"
                                                    @change="toggleCollageImage({{ $image->id }}, @js($galleryPreviewUrl), @js($image->alt ?: $product->name))"
                                                    aria-label="Select {{ $image->alt ?: $product->name }} for collage">
                                                Collage
                                            </label>
                                            <button type="button"
                                                @click.stop="openSavedEditor({{ $image->id }}, @js($galleryPreviewUrl))"
                                                class="absolute top-2 right-2 inline-flex h-8 w-8 items-center justify-center rounded-full bg-white/95 text-[#1E1E1E] shadow-sm ring-1 ring-[#E0D6C2] hover:bg-[#FAF6EF]"
                                                title="Edit image"
                                                aria-label="Edit image">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                                    <path d="M2.695 14.763l-1.262 3.154a.5.5 0 00.65.65l3.155-1.262a4 4 0 001.343-.885L17.5 5.5a2.121 2.121 0 00-3-3L3.58 13.42a4 4 0 00-.885 1.343z" />
                                                </svg>
                                            </button>
                                        </div>
                                        @php
                                            $imageMeta = $image->fileMeta();
                                        @endphp
                                        @if ($imageMeta && $imageMeta['label'] !== '')
                                            <p class="text-[11px] tabular-nums text-[#8C8474]" title="Image dimensions and file size">{{ $imageMeta['label'] }}</p>
                                        @endif
                                        <div>
                                            <label class="block text-xs font-medium text-[#6B6459] mb-1">Alt text</label>
                                            <input type="text"
                                                wire:model.blur="imageAlts.{{ $image->id }}"
                                                wire:change="persistImageAlt({{ $image->id }})"
                                                class="w-full rounded-lg border border-[#E0D6C2] px-3 py-1.5 text-xs">
                                        </div>
                                        <div class="flex flex-wrap gap-1">
                                            @if (! $image->is_primary)
                                                <button type="button" wire:click="setPrimaryImage({{ $image->id }})"
                                                    class="rounded border border-[#E0D6C2] px-2 py-1 text-xs hover:bg-[#FAF6EF]">
                                                    Set primary
                                                </button>
                                            @endif
                                            <button type="button" wire:click="moveImageEarlier({{ $image->id }})"
                                                class="rounded border border-[#E0D6C2] px-2 py-1 text-xs hover:bg-[#FAF6EF]">↑</button>
                                            <button type="button" wire:click="moveImageLater({{ $image->id }})"
                                                class="rounded border border-[#E0D6C2] px-2 py-1 text-xs hover:bg-[#FAF6EF]">↓</button>
                                            <button type="button" wire:click="deleteImage({{ $image->id }})"
                                                wire:confirm="Remove this image?"
                                                class="rounded border border-rose-200 px-2 py-1 text-xs text-rose-700 hover:bg-rose-50">
                                                Delete
                                            </button>
                                        </div>
                                        <div class="border-t border-[#EFE7D6] pt-3 space-y-2">
                                            <p class="text-[11px] font-medium text-[#6B6459]">Resize (max size, keeps aspect)</p>
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label class="block text-[10px] text-[#8C8474] mb-0.5">Max width</label>
                                                    <input type="number" min="1" max="4000"
                                                        wire:model="resizeMaxWidths.{{ $image->id }}"
                                                        class="w-full rounded-lg border border-[#E0D6C2] px-2 py-1.5 text-xs tabular-nums">
                                                </div>
                                                <div>
                                                    <label class="block text-[10px] text-[#8C8474] mb-0.5">Max height</label>
                                                    <input type="number" min="1" max="4000"
                                                        wire:model="resizeMaxHeights.{{ $image->id }}"
                                                        class="w-full rounded-lg border border-[#E0D6C2] px-2 py-1.5 text-xs tabular-nums">
                                                </div>
                                            </div>
                                            @error('resizeMaxWidths.'.$image->id)
                                                <p class="text-[11px] text-rose-600">{{ $message }}</p>
                                            @enderror
                                            @error('resizeMaxHeights.'.$image->id)
                                                <p class="text-[11px] text-rose-600">{{ $message }}</p>
                                            @enderror
                                            <button type="button"
                                                wire:click="resizeImage({{ $image->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="resizeImage({{ $image->id }})"
                                                class="rounded border border-[#1E1E1E] px-2 py-1 text-xs font-medium text-[#1E1E1E] hover:bg-[#FAF6EF] disabled:opacity-60">
                                                <span wire:loading.remove wire:target="resizeImage({{ $image->id }})">Resize</span>
                                                <span wire:loading wire:target="resizeImage({{ $image->id }})">Resizing…</span>
                                            </button>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    {{-- Dedicated AI / Admin-only images section --}}
                    @if ($adminOnlyImages->isNotEmpty())
                        <div class="border-t border-[#EFE7D6] pt-5">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-medium text-[#1E1E1E]">AI &amp; Admin-only images ({{ $adminOnlyImages->count() }})</h3>
                                    <p class="text-xs text-[#8C8474]">Hidden from storefront &amp; inbox send-all. Tap any image to view fullscreen.</p>
                                </div>
                            </div>
                            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                                @foreach ($adminOnlyImages as $adminIdx => $image)
                                    @php
                                        $adminPreviewUrl = route('admin.products.images.raw', [$product, $image])
                                            .'?v='.rawurlencode(md5((string) $image->path).'-'.$imagesEpoch);
                                    @endphp
                                    <li wire:key="admin-image-{{ $image->id }}-{{ md5((string) $image->path) }}-{{ $imagesEpoch }}"
                                        class="rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/40 p-2.5 space-y-2.5">
                                        <div class="relative aspect-square rounded-lg overflow-hidden bg-[#FAF6EF]">
                                            <img src="{{ $adminPreviewUrl }}" alt="{{ $image->alt }}"
                                                @click="openLb(@js($adminLightboxItems), {{ $adminIdx }})"
                                                class="w-full h-full object-cover cursor-zoom-in" loading="lazy">
                                            <span class="pointer-events-none absolute top-2 left-2 rounded bg-[#1E1E1E]/90 px-1.5 py-0.5 text-[10px] font-semibold text-white">Admin only</span>
                                            <label @click.stop class="absolute bottom-2 left-2 inline-flex items-center gap-1 rounded-full bg-white/95 px-2 py-0.5 text-[10px] font-medium text-[#1E1E1E] shadow-sm ring-1 ring-[#E0D6C2]"
                                                data-collage-select>
                                                <input type="checkbox"
                                                    class="rounded border-[#E0D6C2] text-[#C9A227] focus:ring-[#C9A227]/40"
                                                    :checked="isCollageSelected({{ $image->id }})"
                                                    @change="toggleCollageImage({{ $image->id }}, @js($adminPreviewUrl), @js($image->alt ?: $product->name))"
                                                    aria-label="Select {{ $image->alt ?: $product->name }} for collage">
                                                Collage
                                            </label>
                                            <button type="button"
                                                @click.stop="openSavedEditor({{ $image->id }}, @js($adminPreviewUrl))"
                                                class="absolute top-2 right-2 inline-flex h-7 w-7 items-center justify-center rounded-full bg-white/95 text-[#1E1E1E] shadow-sm ring-1 ring-[#E0D6C2] hover:bg-[#FAF6EF]"
                                                title="Edit image"
                                                aria-label="Edit image">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
                                                    <path d="M2.695 14.763l-1.262 3.154a.5.5 0 00.65.65l3.155-1.262a4 4 0 001.343-.885L17.5 5.5a2.121 2.121 0 00-3-3L3.58 13.42a4 4 0 00-.885 1.343z" />
                                                </svg>
                                            </button>
                                        </div>
                                        <div class="flex flex-wrap gap-1">
                                            <button type="button"
                                                wire:click="makeImagePublic({{ $image->id }})"
                                                class="rounded border border-emerald-300 bg-white px-2 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-50">
                                                Make public
                                            </button>
                                            <button type="button"
                                                wire:click="deleteImage({{ $image->id }})"
                                                wire:confirm="Remove this image?"
                                                class="rounded border border-rose-200 bg-white px-2 py-1 text-[11px] text-rose-700 hover:bg-rose-50">
                                                Delete
                                            </button>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Fullscreen swipeable lightbox --}}
                    <template x-teleport="body">
                        <div x-show="lbOpen" x-cloak
                            class="fixed inset-0 z-[95] flex flex-col bg-black/95 text-white"
                            @touchstart.passive="lbTouchX = $event.touches[0]?.clientX ?? 0"
                            @touchend="onLbTouchEnd($event)"
                            role="dialog"
                            aria-modal="true"
                            aria-label="Fullscreen product image viewer">
                            <div class="flex shrink-0 items-center justify-between gap-3 px-4 py-3">
                                <span class="text-xs font-medium text-white/80 tabular-nums"
                                    x-text="(lbIndex + 1) + ' / ' + lbItems.length"></span>
                                <button type="button"
                                    @click="lbOpen = false"
                                    class="rounded-full bg-white/15 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-white/25">
                                    Close
                                </button>
                            </div>
                            <div class="relative flex min-h-0 flex-1 items-center justify-center px-2 sm:px-12">
                                <button type="button"
                                    x-show="lbItems.length > 1"
                                    @click="prevLb()"
                                    class="absolute left-2 sm:left-4 z-10 rounded-full bg-white/15 p-2.5 text-white hover:bg-white/25"
                                    aria-label="Previous image">
                                    &#8592;
                                </button>
                                <img
                                    :src="lbItems[lbIndex]?.url"
                                    :alt="lbItems[lbIndex]?.alt"
                                    class="max-h-full max-w-full rounded-lg object-contain select-none">
                                <button type="button"
                                    x-show="lbItems.length > 1"
                                    @click="nextLb()"
                                    class="absolute right-2 sm:right-4 z-10 rounded-full bg-white/15 p-2.5 text-white hover:bg-white/25"
                                    aria-label="Next image">
                                    &#8594;
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            @endif

            <div class="border-t border-[#EFE7D6] pt-6 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-medium">Priced image</h3>
                        <p class="mt-1 text-xs text-[#8C8474]">Shareable photo with price stamped on it. Gallery images stay clean.</p>
                    </div>
                    <button type="button" wire:click="openPricedImageModal"
                        class="rounded-full border border-[#1E1E1E] px-4 py-2 text-sm font-medium text-[#1E1E1E] hover:bg-[#FAF6EF]">
                        {{ $product?->priced_image_path ? 'Edit priced image' : 'Put price on image' }}
                    </button>
                </div>
                @if ($product?->priced_image_path)
                    <div class="max-w-sm space-y-2">
                        <div class="overflow-hidden rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]">
                            <img src="{{ \App\Support\StorefrontAssets::url($product->priced_image_path) }}"
                                alt="Priced image for {{ $product->name }}"
                                class="w-full object-contain">
                        </div>
                        @php
                            $pricedMeta = \App\Support\ImageFileMeta::forPublicPath($product->priced_image_path);
                        @endphp
                        @if ($pricedMeta && $pricedMeta['label'] !== '')
                            <p class="text-[11px] tabular-nums text-[#8C8474]" title="Priced image dimensions and file size">{{ $pricedMeta['label'] }}</p>
                        @endif
                    </div>
                @else
                    <p class="rounded-lg bg-[#FAF6EF] px-4 py-6 text-center text-sm text-[#8C8474]">
                        No priced image yet. Use Put price on image to create one.
                    </p>
                @endif
            </div>

            <div class="border-t border-[#EFE7D6] pt-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-medium">Add images</h3>
                        <p class="text-xs text-[#8C8474] mt-1">JPG, PNG, or WebP. Large photos are resized in your browser before upload (max 1600px).</p>
                    </div>
                    <label class="cursor-pointer rounded-full bg-[#FAF6EF] px-4 py-2 text-sm font-medium text-[#C9A227] hover:bg-[#EFE7D6]">
                        Choose files
                        <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" multiple @change="addFiles($event)">
                    </label>
                </div>

                @error('newImages') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                @error('newImages.*') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

                <template x-if="queue.length > 0">
                    <div class="space-y-4">
                        <h4 class="text-sm font-medium">Review before upload</h4>
                        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            <template x-for="(item, index) in queue" :key="item.id">
                                <li class="rounded-xl border border-[#EFE7D6] p-3 space-y-3">
                                    <div class="relative aspect-square rounded-lg overflow-hidden bg-[#FAF6EF]">
                                        <img :src="item.previewUrl" :alt="item.name" class="w-full h-full object-cover">
                                        <span x-show="item.edited" class="absolute top-2 right-2 rounded bg-[#1E1E1E] px-2 py-0.5 text-[10px] font-semibold text-white">Edited</span>
                                    </div>
                                    <p class="text-xs text-[#8C8474] truncate" :title="item.name" x-text="item.name"></p>
                                    <p class="text-[11px] tabular-nums text-[#8C8474]" x-show="item.metaLabel" x-text="item.metaLabel" title="Image dimensions and file size"></p>
                                    <div>
                                        <label class="block text-xs font-medium text-[#6B6459] mb-1">Alt text</label>
                                        <input type="text" x-model="item.alt" class="w-full rounded-lg border border-[#E0D6C2] px-3 py-1.5 text-xs" placeholder="Optional description">
                                    </div>
                                    <div class="flex flex-wrap gap-1">
                                        <button type="button" @click.stop="openEditor(index)"
                                            class="rounded border border-[#C9A227] px-2 py-1 text-xs text-[#C9A227] hover:bg-[#FAF6EF]">
                                            Edit
                                        </button>
                                        <button type="button" @click.stop="removeFromQueue(index)"
                                            class="rounded border border-rose-200 px-2 py-1 text-xs text-rose-700 hover:bg-rose-50">
                                            Remove
                                        </button>
                                    </div>
                                </li>
                            </template>
                        </ul>
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="button"
                                @click="autofillFromQueue()"
                                :disabled="autofilling || uploading"
                                class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                                <span x-show="!autofilling">Autofill from photos</span>
                                <span x-show="autofilling" x-cloak>Autofilling…</span>
                            </button>
                            <button type="button"
                                @click="uploadAll()"
                                :disabled="uploading || autofilling"
                                class="rounded-full border border-[#C9A227] px-5 py-2 text-sm font-semibold text-[#C9A227] hover:bg-[#FAF6EF] disabled:opacity-60">
                                <span x-show="!uploading" x-text="`Upload ${queue.length} image(s)`"></span>
                                <span x-show="uploading" x-cloak>Uploading…</span>
                            </button>
                            <p class="text-xs text-[#8C8474]" x-show="!uploading" x-text="`${queue.length} image(s) ready — or use Save Product below`"></p>
                        </div>
                        <div x-show="uploading" x-cloak class="max-w-md space-y-1.5">
                            <div class="flex items-center justify-between gap-2 text-xs text-[#8C8474]">
                                <span x-text="uploadStatus || 'Uploading…'"></span>
                                <span class="tabular-nums" x-text="`${uploadProgress}%`"></span>
                            </div>
                            <div class="h-1.5 overflow-hidden rounded-full bg-[#EFE7D6]" role="progressbar"
                                :aria-valuenow="uploadProgress" aria-valuemin="0" aria-valuemax="100"
                                :aria-label="uploadStatus || 'Upload progress'">
                                <div class="h-full rounded-full bg-[#C9A227] transition-[width] duration-150"
                                    :style="`width: ${uploadProgress}%`"></div>
                            </div>
                        </div>
                        <p x-show="uploadError" x-text="uploadError" class="text-xs text-rose-600" x-cloak></p>
                    </div>
                </template>

                <template x-if="queue.length === 0 && {{ ($product?->images->isEmpty() ?? true) ? 'true' : 'false' }}">
                    <p class="text-sm text-[#8C8474] rounded-lg bg-[#FAF6EF] px-4 py-8 text-center">No images yet. Choose files to get started.</p>
                </template>
            </div>

            {{-- Keep Alpine modal out of Livewire morphs: x-show styles were stripped on re-render, leaving the dialog stuck open. --}}
            <div wire:ignore>
                <template x-teleport="body">
                    <template x-if="editorOpen">
                        <div
                            class="fixed inset-0 z-[80] flex items-center justify-center bg-black/60 p-4"
                            @keydown.escape.window="closeEditor()"
                            @click.self="onEditorOutside()"
                            role="dialog"
                            aria-modal="true"
                            aria-label="Edit image">
                            <div class="w-full max-w-3xl rounded-xl bg-white shadow-xl overflow-hidden" @click.stop>
                                <div class="flex items-center justify-between border-b border-[#EFE7D6] px-4 py-3">
                                    <h3 class="font-semibold">Edit image</h3>
                                    <button type="button" @click="closeEditor()" class="text-sm text-[#6B6459] hover:text-[#1E1E1E]">Close</button>
                                </div>
                                <div class="max-h-[60vh] bg-[#FAF6EF]">
                                    <img x-ref="cropImage" :src="queue[editorIndex]?.previewUrl" alt="" class="block max-w-full max-h-[60vh] mx-auto">
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[#EFE7D6] px-4 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" @click="rotate(-90)" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF]">Rotate left</button>
                                        <button type="button" @click="rotate(90)" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF]">Rotate right</button>
                                        <button type="button" @click="resetCrop()" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF]">Reset</button>
                                    </div>
                                    <div class="flex gap-2">
                                        <button type="button" @click="closeEditor()" class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm">Cancel</button>
                                        <button type="button" @click="applyCrop()" class="rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b8931f]">Apply</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </template>

                <template x-teleport="body">
                    <template x-if="savedEditorOpen">
                        <div
                            class="fixed inset-0 z-[85] flex items-stretch justify-center bg-black/60 sm:items-center sm:p-4"
                            @keydown.escape.window="if (! savedSaving) closeSavedEditor()"
                            @click.self="onSavedEditorOutside()"
                            role="dialog"
                            aria-modal="true"
                            aria-label="Edit saved image">
                            <div class="flex h-full max-h-[100dvh] w-full max-w-6xl flex-col overflow-hidden bg-white shadow-xl sm:h-auto sm:max-h-[94vh] sm:rounded-xl" @click.stop>
                                <div class="shrink-0 space-y-2 border-b border-[#EFE7D6] px-4 py-3" data-saved-editor-header>
                                    <div class="flex items-center justify-between gap-3">
                                        <h3 class="text-base font-semibold leading-tight">Edit image</h3>
                                        <button type="button" @click="closeSavedEditor()" :disabled="savedSaving" class="shrink-0 text-sm text-[#6B6459] hover:text-[#1E1E1E] disabled:opacity-60">Close</button>
                                    </div>
                                    <p class="text-xs leading-relaxed text-[#8C8474]">Rotate, crop, then drag/resize text, logo, or image overlay on the live preview.</p>
                                    <div class="flex flex-wrap items-center gap-2" data-saved-rotate>
                                        <button type="button" @click="rotateSaved(-90)" :disabled="savedSaving"
                                            data-saved-rotate-left
                                            class="rounded-full border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs font-semibold text-[#1E1E1E] hover:bg-[#FAF6EF] disabled:opacity-60"
                                            aria-label="Rotate left 90 degrees"
                                            title="Rotate left 90°">
                                            ↺ Rotate left
                                        </button>
                                        <span class="min-w-[2.5rem] text-center text-xs tabular-nums text-[#6B6459]" x-text="savedRotation + '°'">0°</span>
                                        <button type="button" @click="rotateSaved(90)" :disabled="savedSaving"
                                            data-saved-rotate-right
                                            class="rounded-full border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs font-semibold text-[#1E1E1E] hover:bg-[#FAF6EF] disabled:opacity-60"
                                            aria-label="Rotate right 90 degrees"
                                            title="Rotate right 90°">
                                            Rotate right ↻
                                        </button>
                                    </div>
                                </div>

                                <div class="min-h-0 flex-1 overflow-y-auto">
                                    <div class="grid gap-0 lg:grid-cols-2">
                                        <div class="border-b border-[#EFE7D6] lg:border-b-0 lg:border-r">
                                            <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 border-b border-[#EFE7D6] bg-[#FAF6EF] px-4 py-2">
                                                <p class="text-xs font-medium text-[#6B6459]">Crop</p>
                                                <p class="text-[11px] leading-relaxed text-[#8C8474]">Drag corners to crop · scroll to zoom</p>
                                            </div>
                                            <div class="saved-cropper-wrap relative min-h-[280px] bg-[#2A2A2A]" data-saved-editor>
                                                <img data-saved-crop-image :src="savedEditorSrc" alt=""
                                                    class="block max-h-[46vh] max-w-full mx-auto"
                                                    crossorigin="anonymous">
                                            </div>
                                            <div class="space-y-3 border-t border-[#EFE7D6] px-4 py-3">
                                                <div>
                                                    <p class="mb-1.5 text-[11px] font-medium text-[#6B6459]">Rotate</p>
                                                    <div class="flex flex-wrap gap-2">
                                                        <button type="button" @click="rotateSaved(-90)" :disabled="savedSaving" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF] disabled:opacity-60">Rotate left 90°</button>
                                                        <button type="button" @click="rotateSaved(90)" :disabled="savedSaving" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF] disabled:opacity-60">Rotate right 90°</button>
                                                        <button type="button" @click="resetSavedCrop()" :disabled="savedSaving" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF] disabled:opacity-60">Reset crop</button>
                                                    </div>
                                                </div>
                                                <div>
                                                    <p class="mb-1.5 text-[11px] text-[#8C8474]">Aspect ratio</p>
                                                    <div class="flex flex-wrap gap-2">
                                                        <button type="button" @click="setSavedAspect('free')" :disabled="savedSaving"
                                                            class="rounded border px-2.5 py-1 text-xs disabled:opacity-60"
                                                            :class="savedAspect === 'free' ? 'border-[#C9A227] bg-[#FAF6EF] text-[#C9A227]' : 'border-[#E0D6C2] hover:bg-[#FAF6EF]'">Free</button>
                                                        <button type="button" @click="setSavedAspect(1)" :disabled="savedSaving"
                                                            class="rounded border px-2.5 py-1 text-xs disabled:opacity-60"
                                                            :class="savedAspect === 1 ? 'border-[#C9A227] bg-[#FAF6EF] text-[#C9A227]' : 'border-[#E0D6C2] hover:bg-[#FAF6EF]'">1:1</button>
                                                        <button type="button" @click="setSavedAspect(4/3)" :disabled="savedSaving"
                                                            class="rounded border px-2.5 py-1 text-xs disabled:opacity-60"
                                                            :class="savedAspect === 4/3 ? 'border-[#C9A227] bg-[#FAF6EF] text-[#C9A227]' : 'border-[#E0D6C2] hover:bg-[#FAF6EF]'">4:3</button>
                                                        <button type="button" @click="setSavedAspect(3/4)" :disabled="savedSaving"
                                                            class="rounded border px-2.5 py-1 text-xs disabled:opacity-60"
                                                            :class="savedAspect === 3/4 ? 'border-[#C9A227] bg-[#FAF6EF] text-[#C9A227]' : 'border-[#E0D6C2] hover:bg-[#FAF6EF]'">3:4</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between gap-2 border-b border-[#EFE7D6] bg-[#FAF6EF] px-4 py-2">
                                                <p class="text-xs font-medium text-[#6B6459]">Live preview</p>
                                                <p class="text-[11px] text-[#8C8474]" x-show="savedPreviewPending" x-cloak>Updating…</p>
                                            </div>
                                            <div class="flex min-h-[280px] items-center justify-center bg-[#FAF6EF] px-4 py-4">
                                                <template x-if="savedPreviewUrl">
                                                    {{-- Outer stage keeps padding so resize handles stay tappable; overlays must be positioned against the image frame only (same 0–1 space as canvas bake). --}}
                                                    <div class="inline-block max-h-[46vh] max-w-full touch-none p-8 sm:p-4" data-text-overlay-stage>
                                                        <div class="relative inline-block max-h-[46vh] max-w-full" data-overlay-image-frame>
                                                            <img :src="savedPreviewUrl" alt="Edited image preview"
                                                                @load="onPreviewImageLoad($event)"
                                                                class="pointer-events-none block max-h-[46vh] max-w-full rounded-lg border border-[#E0D6C2] object-contain shadow-sm"
                                                                draggable="false">
                                                            <div
                                                                x-show="overlayText.trim() !== ''"
                                                                x-cloak
                                                                class="absolute z-10 cursor-move select-none touch-none rounded-sm shadow-sm outline outline-1 outline-[#C9A227]/70"
                                                                :class="{ 'ring-2 ring-[#C9A227]/40': overlayGestureActive('text-drag') || overlayGestureActive('text-resize') }"
                                                                :style="overlayTextBoxStyle()"
                                                                @pointerdown="startOverlayTextDrag($event)"
                                                                title="Drag to move · resize from the corner handle"
                                                                role="slider"
                                                                aria-label="Overlay text position"
                                                            >
                                                                <span class="pointer-events-none" x-text="overlayText.trim()"></span>
                                                                <button type="button"
                                                                    class="absolute left-full top-full z-30 ml-1 mt-1 flex h-10 w-10 touch-none cursor-nwse-resize items-center justify-center sm:ml-0.5 sm:mt-0.5 sm:h-7 sm:w-7"
                                                                    aria-label="Resize overlay text"
                                                                    title="Drag to resize"
                                                                    @pointerdown.stop.prevent="startOverlayTextResize($event)"
                                                                >
                                                                    <span class="pointer-events-none h-4 w-4 rounded-sm border-2 border-[#C9A227] bg-white shadow sm:h-3 sm:w-3 sm:border"></span>
                                                                </button>
                                                            </div>
                                                            <div
                                                                x-show="overlayLogoEnabled"
                                                                x-cloak
                                                                class="absolute z-10 cursor-move select-none touch-none outline outline-1 outline-[#C9A227]/70"
                                                                :class="{ 'ring-2 ring-[#C9A227]/40': overlayGestureActive('logo-drag') || overlayGestureActive('logo-resize') }"
                                                                :style="overlayLogoBoxStyle()"
                                                                @pointerdown="startOverlayLogoDrag($event)"
                                                                title="Drag to move · resize from the corner handle"
                                                                role="slider"
                                                                aria-label="Logo position"
                                                            >
                                                                <img :src="logoUrl" alt="" class="pointer-events-none h-full w-full object-contain" draggable="false">
                                                                <button type="button"
                                                                    class="absolute left-full top-full z-30 ml-1 mt-1 flex h-10 w-10 touch-none cursor-nwse-resize items-center justify-center sm:ml-0.5 sm:mt-0.5 sm:h-7 sm:w-7"
                                                                    aria-label="Resize logo"
                                                                    title="Drag to resize"
                                                                    @pointerdown.stop.prevent="startOverlayLogoResize($event)"
                                                                >
                                                                    <span class="pointer-events-none h-4 w-4 rounded-sm border-2 border-[#C9A227] bg-white shadow sm:h-3 sm:w-3 sm:border"></span>
                                                                </button>
                                                            </div>
                                                            <div
                                                                x-show="overlayImageUrl"
                                                                x-cloak
                                                                class="absolute z-20 cursor-move select-none touch-none outline outline-1 outline-[#C9A227]/70"
                                                                :class="{ 'ring-2 ring-[#C9A227]/40': overlayGestureActive('image-drag') || overlayGestureActive('image-resize') }"
                                                                :style="overlayImageBoxStyle()"
                                                                @pointerdown="startOverlayImageDrag($event)"
                                                                title="Drag to move · resize from the corner · remove with ×"
                                                                role="slider"
                                                                aria-label="Image overlay position"
                                                            >
                                                                <img :src="overlayImageUrl" alt="" class="pointer-events-none h-full w-full object-contain" draggable="false">
                                                                <button type="button"
                                                                    class="absolute bottom-full left-full z-30 mb-1 ml-1 flex h-10 w-10 touch-none items-center justify-center sm:mb-0.5 sm:ml-0.5 sm:h-7 sm:w-7"
                                                                    aria-label="Remove image overlay"
                                                                    title="Remove overlay"
                                                                    @pointerdown.stop.prevent
                                                                    @click.stop="clearOverlayImage()"
                                                                >
                                                                    <span class="pointer-events-none flex h-6 w-6 items-center justify-center rounded-full border border-rose-300 bg-white text-sm font-bold leading-none text-rose-700 shadow sm:h-5 sm:w-5 sm:text-xs">×</span>
                                                                </button>
                                                                <button type="button"
                                                                    class="absolute left-full top-full z-30 ml-1 mt-1 flex h-10 w-10 touch-none cursor-nwse-resize items-center justify-center sm:ml-0.5 sm:mt-0.5 sm:h-7 sm:w-7"
                                                                    aria-label="Resize image overlay"
                                                                    title="Drag to resize"
                                                                    @pointerdown.stop.prevent="startOverlayImageResize($event)"
                                                                >
                                                                    <span class="pointer-events-none h-4 w-4 rounded-sm border-2 border-[#C9A227] bg-white shadow sm:h-3 sm:w-3 sm:border"></span>
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </template>
                                                <p x-show="! savedPreviewUrl" class="text-sm text-[#8C8474]" x-cloak>Preview will appear here.</p>
                                            </div>
                                            <p class="border-t border-[#EFE7D6] px-4 py-2 text-[11px] text-[#8C8474]"
                                                x-show="overlayText.trim() !== '' || overlayLogoEnabled || overlayImageUrl" x-cloak>
                                                Drag overlays to move (finger stays under the grab point). Large corner handles resize · × removes the uploaded image.
                                            </p>
                                        </div>
                                    </div>

                                    <div class="space-y-5 border-t border-[#EFE7D6] px-4 py-4">
                                        <div class="space-y-3 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/px-4 py-3">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <p class="text-xs font-medium text-[#6B6459]">Adjust tone</p>
                                                <button type="button" @click="resetToneAdjustments()" :disabled="savedSaving || (editBrightness === 0 && editRedTone === 0)"
                                                    class="text-[11px] text-[#C9A227] hover:underline disabled:opacity-40 disabled:no-underline">
                                                    Reset
                                                </button>
                                            </div>
                                            <div>
                                                <label class="mb-1 flex items-center justify-between gap-2 text-[11px] text-[#8C8474]" for="saved-edit-brightness">
                                                    <span>Brightness</span>
                                                    <span class="tabular-nums text-[#6B6459]" x-text="editBrightness === 0 ? '0' : (editBrightness > 0 ? `+${editBrightness}` : `${editBrightness}`)"></span>
                                                </label>
                                                <input id="saved-edit-brightness" type="range" min="-40" max="40" step="1" x-model.number="editBrightness" :disabled="savedSaving"
                                                    class="w-full accent-[#C9A227] disabled:opacity-60">
                                            </div>
                                            <div>
                                                <label class="mb-1 flex items-center justify-between gap-2 text-[11px] text-[#8C8474]" for="saved-edit-red-tone">
                                                    <span>Red tone</span>
                                                    <span class="tabular-nums text-[#6B6459]" x-text="editRedTone === 0 ? 'Neutral' : (editRedTone > 0 ? `Warm +${editRedTone}` : `Cool ${editRedTone}`)"></span>
                                                </label>
                                                <input id="saved-edit-red-tone" type="range" min="-40" max="40" step="1" x-model.number="editRedTone" :disabled="savedSaving"
                                                    class="w-full accent-[#C9A227] disabled:opacity-60">
                                                <p class="mt-1 text-[10px] text-[#8C8474]">Positive warms toward red · negative cools.</p>
                                            </div>
                                        </div>

                                        <div class="grid gap-4 sm:grid-cols-2">
                                            <div class="space-y-3">
                                                <p class="text-xs font-medium text-[#6B6459]">Put text on image</p>
                                                <div>
                                                    <label class="mb-1 block text-[11px] text-[#8C8474]" for="saved-overlay-text">Text</label>
                                                    <input id="saved-overlay-text" type="text" x-model="overlayText" :disabled="savedSaving"
                                                        placeholder="Optional overlay text"
                                                        class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm disabled:opacity-60">
                                                </div>
                                                <div>
                                                    <label class="mb-1 flex items-center justify-between gap-2 text-[11px] text-[#8C8474]" for="saved-overlay-text-size">
                                                        <span>Text size</span>
                                                        <span class="tabular-nums" x-text="`${overlayTextSize}px`"></span>
                                                    </label>
                                                    <input id="saved-overlay-text-size" type="range" min="12" max="200" step="1" x-model.number="overlayTextSize" :disabled="savedSaving"
                                                        class="w-full accent-[#C9A227] disabled:opacity-60"
                                                        aria-label="Text size">
                                                    <input type="number" min="12" max="200" step="1" x-model.number="overlayTextSize" :disabled="savedSaving"
                                                        class="mt-1.5 w-24 rounded-lg border border-[#E0D6C2] px-2 py-1 text-sm tabular-nums disabled:opacity-60"
                                                        aria-label="Text size in pixels">
                                                </div>
                                                <div>
                                                    <p class="mb-1 text-[11px] text-[#8C8474]">Snap position</p>
                                                    <div class="flex gap-1.5" role="group" aria-label="Text position">
                                                        <template x-for="option in overlayPositions()" :key="`text-${option.value}`">
                                                            <button type="button"
                                                                @click="snapOverlayTextPosition(option.value)"
                                                                :title="option.label"
                                                                :aria-label="option.label"
                                                                :aria-pressed="overlayTextPosition === option.value ? 'true' : 'false'"
                                                                :disabled="savedSaving"
                                                                :class="overlayTextPosition === option.value
                                                                    ? 'border-[#1E1E1E] bg-[#1E1E1E] text-white'
                                                                    : 'border-[#E0D6C2] bg-white text-[#1E1E1E] hover:bg-[#FAF6EF]'"
                                                                class="inline-flex h-9 flex-1 items-center justify-center rounded-lg border transition disabled:opacity-60">
                                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                                                    <rect x="2.5" y="2.5" width="15" height="15" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5" opacity="0.45"/>
                                                                    <rect :x="option.icon.x" :y="option.icon.y" :width="option.icon.w" :height="option.icon.h" rx="0.75"/>
                                                                </svg>
                                                                <span class="sr-only" x-text="option.label"></span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="space-y-3">
                                                <div class="flex items-center justify-between gap-2">
                                                    <p class="text-xs font-medium text-[#6B6459]">Put logo on image</p>
                                                    <label class="flex items-center gap-2 text-xs text-[#6B6459]">
                                                        <input type="checkbox" x-model="overlayLogoEnabled" :disabled="savedSaving" class="rounded border-[#E0D6C2] text-[#C9A227]">
                                                        Enable
                                                    </label>
                                                </div>
                                                <div class="overflow-hidden rounded-lg border border-[#EFE7D6] bg-[#FAF6EF] px-3 py-2">
                                                    <img :src="logoUrl" alt="Brand logo" class="mx-auto h-8 w-auto object-contain opacity-90">
                                                </div>
                                                <div>
                                                    <label class="mb-1 block text-[11px] text-[#8C8474]" for="saved-overlay-logo-size">
                                                        Logo size <span class="tabular-nums" x-text="`${overlayLogoSize}%`"></span>
                                                    </label>
                                                    <input id="saved-overlay-logo-size" type="range" min="8" max="50" step="1" x-model.number="overlayLogoSize"
                                                        :disabled="savedSaving || ! overlayLogoEnabled"
                                                        class="w-full accent-[#C9A227] disabled:opacity-60">
                                                </div>
                                                <div>
                                                    <p class="mb-1 text-[11px] text-[#8C8474]">Snap position</p>
                                                    <div class="flex gap-1.5" role="group" aria-label="Logo position"
                                                        :class="{ 'opacity-60': ! overlayLogoEnabled }">
                                                        <template x-for="option in overlayPositions()" :key="`logo-${option.value}`">
                                                            <button type="button"
                                                                @click="snapOverlayLogoPosition(option.value)"
                                                                :title="option.label"
                                                                :aria-label="`Logo ${option.label}`"
                                                                :aria-pressed="overlayLogoPosition === option.value ? 'true' : 'false'"
                                                                :disabled="savedSaving || ! overlayLogoEnabled"
                                                                :class="overlayLogoPosition === option.value
                                                                    ? 'border-[#1E1E1E] bg-[#1E1E1E] text-white'
                                                                    : 'border-[#E0D6C2] bg-white text-[#1E1E1E] hover:bg-[#FAF6EF]'"
                                                                class="inline-flex h-9 flex-1 items-center justify-center rounded-lg border transition disabled:opacity-60">
                                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                                                    <rect x="2.5" y="2.5" width="15" height="15" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5" opacity="0.45"/>
                                                                    <rect :x="option.icon.x" :y="option.icon.y" :width="option.icon.w" :height="option.icon.h" rx="0.75"/>
                                                                </svg>
                                                                <span class="sr-only" x-text="`Logo ${option.label}`"></span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="space-y-3 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/px-4 py-3" data-overlay-image-controls>
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <p class="text-xs font-medium text-[#6B6459]">Put image overlay</p>
                                                    <p class="mt-0.5 text-[11px] text-[#8C8474]">Upload any image, then drag / resize it on the live preview.</p>
                                                </div>
                                                <label class="cursor-pointer rounded-full border border-[#C9A227] px-3 py-1.5 text-xs font-medium text-[#C9A227] hover:bg-[#FAF6EF]"
                                                    :class="{ 'pointer-events-none opacity-60': savedSaving }">
                                                    {{-- Keep input enabled so the native file picker can open; gate via label opacity when saving. --}}
                                                    Choose image
                                                    <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp,image/gif"
                                                        :disabled="savedSaving"
                                                        @change="onOverlayImageSelected($event)">
                                                </label>
                                            </div>
                                            <template x-if="overlayImageUrl">
                                                <div class="flex flex-wrap items-center gap-3">
                                                    <div class="overflow-hidden rounded-lg border border-[#EFE7D6] bg-white px-2 py-1.5">
                                                        <img :src="overlayImageUrl" alt="" class="mx-auto h-12 w-auto max-w-[7rem] object-contain">
                                                    </div>
                                                    <div class="min-w-0 flex-1 space-y-1.5">
                                                        <p class="truncate text-[11px] text-[#6B6459]" x-text="overlayImageName"></p>
                                                        <label class="flex items-center justify-between gap-2 text-[11px] text-[#8C8474]" for="saved-overlay-image-size">
                                                            <span>Overlay size</span>
                                                            <span class="tabular-nums" x-text="`${overlayImageSize}%`"></span>
                                                        </label>
                                                        <input id="saved-overlay-image-size" type="range" min="8" max="90" step="1"
                                                            x-model.number="overlayImageSize" :disabled="savedSaving"
                                                            class="w-full accent-[#C9A227] disabled:opacity-60"
                                                            aria-label="Image overlay size">
                                                    </div>
                                                    <button type="button" @click="clearOverlayImage()" :disabled="savedSaving"
                                                        class="rounded-full border border-rose-300 px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50 disabled:opacity-60"
                                                        aria-label="Remove image overlay">
                                                        Remove
                                                    </button>
                                                </div>
                                            </template>
                                        </div>

                                        <p x-show="savedError" x-text="savedError" class="text-xs text-rose-600" x-cloak></p>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#EFE7D6] px-4 py-3">
                                    <button type="button" @click="closeSavedEditor()" :disabled="savedSaving"
                                        class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm disabled:opacity-60">Cancel</button>
                                    <button type="button" @click="saveSavedEdit()" :disabled="savedSaving"
                                        class="rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                                        <span x-show="! savedSaving">Save changes</span>
                                        <span x-show="savedSaving" x-cloak>Saving…</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>
                </template>

                <template x-teleport="body">
                    <template x-if="collageOpen">
                        <div
                            class="fixed inset-0 z-[86] flex items-center justify-center bg-black/60 p-4"
                            @keydown.escape.window="if (! collageSaving) closeCollage()"
                            @click.self="onCollageOutside()"
                            role="dialog"
                            aria-modal="true"
                            aria-label="Make collage"
                            data-collage-modal
                        >
                            <div class="flex max-h-[94vh] w-full max-w-6xl flex-col overflow-hidden rounded-xl bg-white shadow-xl" @click.stop>
                                <div class="flex items-center justify-between border-b border-[#EFE7D6] px-4 py-3">
                                    <div>
                                        <h3 class="font-semibold">Make collage</h3>
                                        <p class="text-xs text-[#8C8474]">Pick a layout, then drag or resize each photo inside its slot.</p>
                                    </div>
                                    <button type="button" @click="closeCollage()" :disabled="collageSaving"
                                        class="text-sm text-[#6B6459] hover:text-[#1E1E1E] disabled:opacity-60">Close</button>
                                </div>

                                <div class="min-h-0 flex-1 overflow-y-auto">
                                    <div class="grid gap-0 lg:grid-cols-[minmax(0,1fr)_18rem]">
                                        <div class="border-b border-[#EFE7D6] bg-[#2A2A2A] p-4 lg:border-b-0 lg:border-r">
                                            <div
                                                class="relative mx-auto aspect-square w-full max-w-[min(100%,36rem)] overflow-hidden rounded-lg bg-[#FAF6EF]"
                                                data-collage-canvas
                                            >
                                                <template x-for="(slot, index) in collageSlots" :key="'slot-' + index + '-' + slot.imageId">
                                                    <div
                                                        class="absolute overflow-hidden"
                                                        :class="collageActiveSlot === index ? 'ring-2 ring-[#C9A227] z-10' : 'ring-1 ring-black/10'"
                                                        :style="collageSlotFrameStyle(index)"
                                                        @pointerdown="collageActiveSlot = index"
                                                    >
                                                        <img
                                                            :src="collageImageSrc(slot.imageId)"
                                                            alt=""
                                                            draggable="false"
                                                            class="absolute max-w-none select-none pointer-events-none"
                                                            :style="collageSlotImageStyle(index)"
                                                        >
                                                        <div
                                                            class="absolute inset-0 cursor-grab touch-none"
                                                            @pointerdown.stop="startCollagePan($event, index)"
                                                            title="Drag to reposition"
                                                        ></div>
                                                        <button
                                                            type="button"
                                                            class="absolute bottom-1 right-1 h-5 w-5 cursor-nwse-resize rounded-sm border border-white bg-[#C9A227] shadow"
                                                            @pointerdown.stop="startCollageZoom($event, index)"
                                                            aria-label="Resize photo in this slot"
                                                            title="Drag to zoom"
                                                        ></button>
                                                    </div>
                                                </template>
                                            </div>
                                            <p class="mt-3 text-center text-[11px] text-white/70">Drag a photo to pan · drag the gold corner to zoom</p>
                                        </div>

                                        <div class="space-y-4 px-4 py-4">
                                            <div>
                                                <p class="mb-2 text-xs font-medium text-[#6B6459]">Pattern</p>
                                                <div class="grid grid-cols-2 gap-2" data-collage-patterns>
                                                    <template x-for="pattern in availableCollagePatterns()" :key="pattern.id">
                                                        <button
                                                            type="button"
                                                            @click="applyCollagePattern(pattern.id)"
                                                            :data-collage-pattern="pattern.id"
                                                            class="rounded-lg border px-2 py-2 text-left text-xs hover:bg-[#FAF6EF]"
                                                            :class="collagePatternId === pattern.id ? 'border-[#C9A227] bg-[#FAF6EF]' : 'border-[#E0D6C2]'"
                                                        >
                                                            <span class="block font-medium text-[#1E1E1E]" x-text="pattern.label"></span>
                                                            <span class="mt-0.5 block text-[10px] text-[#8C8474]" x-text="pattern.cells.length + ' photos'"></span>
                                                        </button>
                                                    </template>
                                                </div>
                                            </div>

                                            <div>
                                                <p class="mb-2 text-xs font-medium text-[#6B6459]">Selected photos</p>
                                                <ol class="space-y-2">
                                                    <template x-for="(item, index) in collageSelected" :key="'sel-' + item.id">
                                                        <li class="flex items-center gap-2">
                                                            <img :src="item.src" alt="" class="h-10 w-10 rounded object-cover bg-[#FAF6EF]">
                                                            <span class="min-w-0 flex-1 truncate text-xs" x-text="item.alt || ('Photo ' + (index + 1))"></span>
                                                            <button type="button" class="rounded border border-[#E0D6C2] px-1.5 py-0.5 text-[11px]" @click="moveCollageSelected(index, -1)" :disabled="index === 0">↑</button>
                                                            <button type="button" class="rounded border border-[#E0D6C2] px-1.5 py-0.5 text-[11px]" @click="moveCollageSelected(index, 1)" :disabled="index === collageSelected.length - 1">↓</button>
                                                        </li>
                                                    </template>
                                                </ol>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2">
                                                <button type="button" @click="nudgeCollageZoom(-0.15)" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF]">Zoom −</button>
                                                <button type="button" @click="nudgeCollageZoom(0.15)" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF]">Zoom +</button>
                                                <button type="button" @click="resetCollageSlot()" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF]">Reset slot</button>
                                            </div>

                                            <p x-show="collageError" x-text="collageError" class="text-xs text-rose-600" x-cloak></p>
                                        </div>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#EFE7D6] px-4 py-3">
                                    <button type="button" @click="closeCollage()" :disabled="collageSaving"
                                        class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm disabled:opacity-60">Cancel</button>
                                    <button type="button" data-collage-save @click="saveCollage()" :disabled="collageSaving"
                                        class="rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                                        <span x-show="! collageSaving">Save as product image</span>
                                        <span x-show="collageSaving" x-cloak>Saving…</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>
                </template>
            </div>
        </section>

        {{-- Product Tags & Product-Level Inbox Q&A Override --}}
        <section x-show="activeTab === 'tags'" x-cloak class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-[#1E1E1E]">Tags &amp; Inbox Q&amp;A Override</h2>
                    <p class="text-xs text-[#8C8474]">Select Color, Size, Material, Feature tags. Product Q&amp;A overrides Category &amp; Tag replies.</p>
                </div>
                <a href="{{ route('admin.tags') }}" wire:navigate class="text-xs font-semibold text-[#C9A227] hover:underline">Manage Tags →</a>
            </div>

            <div class="mt-3 space-y-3">
                @foreach ($tagGroups as $gKey => $gLabel)
                    @php
                        $groupTags = $availableTagsByGroup->get($gKey, collect());
                    @endphp
                    @if ($groupTags->isNotEmpty())
                        <div>
                            <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">{{ $gLabel }}</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($groupTags as $tag)
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-[#E0D6C2] bg-[#FAF6EF]/50 px-3 py-1 text-xs font-medium text-[#1E1E1E] hover:border-[#C9A227]">
                                        <input
                                            type="checkbox"
                                            value="{{ $tag->id }}"
                                            wire:model="selectedTagIds"
                                            class="rounded border-[#E0D6C2] text-[#C9A227] focus:ring-[#C9A227]"
                                        />
                                        <span>{{ $tag->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>

            <div class="mt-4 space-y-2 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/40 p-3">
                <p class="text-xs font-semibold text-[#1E1E1E]">Product-Specific Q&amp;A Override (optional)</p>
                <select wire:model.live="selectedProductQuestionId" class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs text-[#1E1E1E]">
                    @foreach ($knowledgeQuestions as $q)
                        <option value="{{ $q['id'] }}">
                            {{ $q['question'] }} {{ !empty($productQaAnswers[$q['id']]) ? '✓' : '' }}
                        </option>
                    @endforeach
                </select>
                <textarea
                    wire:model="productQaAnswers.{{ $selectedProductQuestionId }}"
                    rows="2"
                    placeholder="Leave blank to inherit from Category / Tag..."
                    class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm text-[#1E1E1E] focus:border-[#C9A227] focus:outline-none"
                ></textarea>
            </div>
        </section>

        <div
            class="fixed inset-x-0 bottom-0 z-40 border-t border-[#E7DFCF] bg-white/95 px-3 py-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-4px_14px_rgba(0,0,0,0.06)] backdrop-blur md:static md:z-auto md:order-4 md:rounded-xl md:border md:border-[#EFE7D6] md:bg-white md:px-4 md:py-3 md:shadow-none md:backdrop-blur-none"
            data-product-edit-actions
        >
            <div class="mx-auto flex max-w-6xl items-center gap-2 md:mx-0 md:max-w-none md:flex-wrap md:gap-2.5">
                <button type="submit"
                    @class([
                        'rounded-full bg-[#C9A227] py-1.5 text-xs font-semibold text-white hover:bg-[#b8931f] sm:py-2 sm:text-sm',
                        'min-w-0 flex-[2] px-3 md:flex-none md:px-6' => (bool) $product,
                        'w-full px-6 md:w-auto' => ! $product,
                    ])
                    :disabled="uploading">
                    <span x-show="!uploading">{{ $product ? 'Save Product' : 'Create Product' }}</span>
                    <span x-show="uploading" x-cloak>Saving…</span>
                </button>
                @if ($product)
                    <button type="button"
                        wire:click="delete"
                        wire:confirm="Delete this product? Order history will keep line snapshots, but the product and its images will be removed."
                        class="min-w-0 flex-1 rounded-full border border-rose-300 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50 sm:py-2 sm:text-sm md:flex-none md:px-5"
                        :disabled="uploading">
                        Delete
                    </button>
                @endif
                <p x-show="uploadError" x-text="uploadError" class="basis-full text-xs text-rose-600 md:basis-auto" x-cloak></p>
            </div>
        </div>
    </form>

    {{-- Keep AI modal in the Livewire/Alpine tree (not body-teleported) so file uploads can finish. --}}
    <div
        wire:key="ai-generate-modal-host"
        x-data="aiImageCandidates()"
        x-init="geminiConfigured = {{ $geminiConfigured ? 'true' : 'false' }}"
        x-effect="if (! $wire.showAiGenerateModal) { clearRawImage(); clearGenerateState(); }"
        @ai-prompt-steps-set.window="setAiSteps(($event.detail && $event.detail.steps) || ($event.detail && $event.detail[0] && $event.detail[0].steps) || $event.detail || [])">
        @if ($showAiGenerateModal)
            <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-0 sm:p-4"
                wire:click.self="closeAiGenerateModal"
                wire:key="ai-generate-modal"
                role="dialog"
                aria-modal="true"
                aria-label="Generate product images with AI">
                <div class="flex h-[100dvh] w-full max-w-4xl flex-col overflow-hidden bg-white shadow-xl sm:h-auto sm:max-h-[90dvh] sm:rounded-xl sm:border sm:border-[#EFE7D6]"
                    wire:click.stop>
                    <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#EFE7D6] px-4 py-3">
                        <div class="min-w-0">
                            <h2 class="font-semibold text-base sm:text-lg">Generate with AI</h2>
                            <p class="mt-0.5 text-xs text-[#8C8474] line-clamp-2 sm:line-clamp-none">
                                Pick a source image, then run one or more instruction steps in order. Each step edits the previous result so the same product is refined — not reinvented. Results save as admin-only until you make them public.
                            </p>
                        </div>
                        <button type="button" wire:click="closeAiGenerateModal"
                            class="shrink-0 rounded-full border border-[#E0D6C2] px-3 py-1 text-xs font-medium text-[#6B6459] hover:bg-[#FAF6EF]">
                            Close
                        </button>
                    </div>

                    <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-4 py-4">
                        @unless ($geminiConfigured)
                            <div class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
                                Gemini is not configured. Set <code class="font-mono text-xs">GEMINI_API_KEY</code>
                                (and optional <code class="font-mono text-xs">GEMINI_API_KEYS</code>) to enable generation.
                            </div>
                        @endunless

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-sm font-medium mb-1">Source image</label>
                                    @if ($product?->images->isNotEmpty())
                                        <p class="mb-2 text-xs text-[#8C8474]">Use an existing product image, or upload a new raw photo below.</p>
                                        <ul class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                                            @foreach ($product->images as $sourceImage)
                                                <li>
                                                    <button type="button"
                                                        @click="selectExistingSourceImage({{ $sourceImage->id }})"
                                                        class="relative aspect-square w-full overflow-hidden rounded-lg border bg-[#FAF6EF] ring-offset-1 transition"
                                                        :class="selectedSourceImageId === {{ $sourceImage->id }} ? 'border-[#C9A227] ring-2 ring-[#C9A227]' : 'border-[#E0D6C2] hover:border-[#C9A227]'"
                                                        title="Use this product image">
                                                        <img
                                                            src="{{ route('admin.products.images.raw', [$product, $sourceImage]) }}?v={{ rawurlencode(md5((string) $sourceImage->path).'-'.$imagesEpoch) }}"
                                                            alt="{{ $sourceImage->alt }}"
                                                            class="h-full w-full object-cover">
                                                        @if ($sourceImage->is_admin_only)
                                                            <span class="absolute bottom-1 left-1 rounded bg-[#1E1E1E]/90 px-1 py-0.5 text-[9px] font-semibold text-white">Admin</span>
                                                        @endif
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ul>
                                        <p x-show="selectedSourceImageId" x-cloak class="mt-2 text-xs text-[#8C8474]">
                                            Using selected product image as the source.
                                        </p>
                                    @else
                                        <p class="text-xs text-[#8C8474]">No saved product images yet — upload a raw photo below.</p>
                                    @endif
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-1">Or upload a raw photo</label>
                                    <input type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        @change="uploadRawPhoto($event)"
                                        class="block w-full text-sm text-[#6B6459] file:mr-3 file:rounded-full file:border-0 file:bg-[#FAF6EF] file:px-4 file:py-2 file:text-sm file:font-medium file:text-[#C9A227] hover:file:bg-[#EFE7D6] disabled:opacity-60"
                                        :disabled="rawUploading">
                                    <div x-show="rawUploading" x-cloak class="mt-2 space-y-1">
                                        <div class="flex items-center justify-between gap-2 text-xs text-[#8C8474]">
                                            <span>Preparing raw photo…</span>
                                            <span class="tabular-nums" x-text="`${rawUploadProgress}%`"></span>
                                        </div>
                                        <div class="h-1.5 overflow-hidden rounded-full bg-[#EFE7D6]" role="progressbar"
                                            :aria-valuenow="rawUploadProgress" aria-valuemin="0" aria-valuemax="100">
                                            <div class="h-full rounded-full bg-[#C9A227] transition-[width] duration-150"
                                                :style="`width: ${rawUploadProgress}%`"></div>
                                        </div>
                                    </div>
                                    <p x-show="! rawUploading && hasRawImage" x-cloak class="mt-2 text-xs text-[#8C8474]">
                                        Raw photo ready<span x-show="rawImageName" x-text="`: ${rawImageName}`"></span>.
                                    </p>
                                    <p x-show="rawUploadError" x-text="rawUploadError" x-cloak class="mt-1 text-xs text-rose-600"></p>
                                    @error('aiRawImage') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <div class="space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <label class="block text-sm font-medium">Instruction sequence</label>
                                        <p class="mt-0.5 text-xs text-[#8C8474]">
                                            Steps run in order on the same photo (each step edits the previous result).
                                        </p>
                                    </div>
                                    <button type="button" @click="addAiStep()"
                                        class="rounded-full border border-[#C9A227] px-3 py-1 text-xs font-semibold text-[#C9A227] hover:bg-[#FAF6EF]">
                                        Add step
                                    </button>
                                </div>
                                <ul class="space-y-2">
                                    <template x-for="(step, index) in aiSteps" :key="`ai-step-${index}`">
                                        <li class="rounded-lg border border-[#EFE7D6] p-2.5">
                                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                                <span class="text-[11px] font-medium text-[#8C8474]" x-text="`Step ${index + 1}`"></span>
                                                <div class="flex gap-1">
                                                    <button type="button" @click="moveAiStep(index, -1)" :disabled="index === 0"
                                                        class="rounded border border-[#E0D6C2] px-1.5 py-0.5 text-[11px] hover:bg-[#FAF6EF] disabled:opacity-40">↑</button>
                                                    <button type="button" @click="moveAiStep(index, 1)" :disabled="index === aiSteps.length - 1"
                                                        class="rounded border border-[#E0D6C2] px-1.5 py-0.5 text-[11px] hover:bg-[#FAF6EF] disabled:opacity-40">↓</button>
                                                    <button type="button" @click="removeAiStep(index)"
                                                        class="rounded border border-rose-200 px-1.5 py-0.5 text-[11px] text-rose-700 hover:bg-rose-50">Remove</button>
                                                </div>
                                            </div>
                                            <textarea x-model="aiSteps[index]" rows="2"
                                                placeholder="e.g. Extract the jewellery onto a clean white background"
                                                class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm"
                                                @input="syncAiPromptFromSteps()"></textarea>
                                        </li>
                                    </template>
                                </ul>
                                @error('aiPrompt') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        @if ($aiPromptGroups->isNotEmpty())
                            <div>
                                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-xs font-medium text-[#6B6459]">Prompt groups</p>
                                    <a href="{{ route('admin.ai-prompts') }}" wire:navigate
                                        class="text-[11px] text-[#C9A227] hover:underline">Manage</a>
                                </div>
                                <div class="space-y-2">
                                    @foreach ($aiPromptGroups as $group)
                                        <details class="rounded-lg border border-[#EFE7D6] bg-[#FAF6EF]/60 px-3 py-2" wire:key="ai-group-{{ $group->id }}">
                                            <summary class="cursor-pointer list-none text-sm font-medium text-[#1E1E1E]">
                                                <span class="inline-flex flex-wrap items-center gap-2">
                                                    <span>{{ $group->name }}</span>
                                                    <span class="text-[11px] font-normal text-[#8C8474]">{{ $group->prompts->count() }} steps</span>
                                                </span>
                                            </summary>
                                            @if ($group->description)
                                                <p class="mt-2 text-xs text-[#8C8474]">{{ $group->description }}</p>
                                            @endif
                                            <ol class="mt-2 space-y-1 text-xs text-[#6B6459]">
                                                @foreach ($group->prompts as $stepIndex => $groupPrompt)
                                                    <li><span class="text-[#8C8474]">{{ $stepIndex + 1 }}.</span> {{ $groupPrompt->prompt }}</li>
                                                @endforeach
                                            </ol>
                                            <button type="button"
                                                wire:click="usePromptGroup({{ $group->id }})"
                                                class="mt-3 rounded-full border border-[#C9A227] px-3 py-1 text-xs font-semibold text-[#C9A227] hover:bg-white">
                                                Use this sequence
                                            </button>
                                        </details>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <p class="text-xs text-[#8C8474]">
                                Tip: save reusable sequences under
                                <a href="{{ route('admin.ai-prompts') }}" wire:navigate class="text-[#C9A227] hover:underline">AI Prompts</a>.
                            </p>
                        @endif

                        <div>
                            <a href="{{ route('admin.ai-prompts.recent') }}" wire:navigate
                                class="text-xs font-medium text-[#C9A227] hover:underline">
                                Recent single prompts →
                            </a>
                        </div>

                        <div class="space-y-3">
                            <div class="flex flex-wrap items-center gap-3">
                                <button type="button"
                                    @click="generateWithRaw()"
                                    :disabled="! canGenerate()"
                                    class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                                    <span x-text="generating ? 'Generating…' : (normalizedAiSteps().length > 1 ? `Generate ${normalizedAiSteps().length} steps` : 'Generate')"></span>
                                </button>
                                <p class="text-xs text-[#8C8474]">Each step is saved as its own admin-only image. Use retry on a step if that result looks wrong.</p>
                            </div>

                            <div x-ref="aiGenerateProgress"
                                x-show="generating || generateProgress > 0 || generateError"
                                x-cloak
                                class="max-w-md space-y-1 scroll-mt-4">
                                <div class="flex items-center justify-between gap-2 text-xs"
                                    :class="generateError ? 'text-rose-600' : 'text-[#8C8474]'">
                                    <span x-text="generateStatus || 'Working…'"></span>
                                    <span class="tabular-nums" x-text="`${generateProgress}%`"></span>
                                </div>
                                <div class="h-1.5 overflow-hidden rounded-full bg-[#EFE7D6]" role="progressbar"
                                    :aria-valuenow="generateProgress" aria-valuemin="0" aria-valuemax="100"
                                    aria-label="AI generation progress">
                                    <div class="h-full rounded-full transition-[width] duration-150"
                                        :class="generateError ? 'bg-rose-400' : 'bg-[#C9A227]'"
                                        :style="`width: ${generateProgress}%`"></div>
                                </div>
                            </div>

                            <p x-show="generateError" x-text="generateError" x-cloak class="text-sm text-rose-600"></p>
                        </div>

                            @if (count($aiCandidates) > 0)
                                @php
                                    $aiPreviewItems = array_values(array_map(
                                        static fn (array $c): array => [
                                            'url' => route('admin.products.ai-candidate', $c['id']).'?v='.($c['version'] ?? 1),
                                            'name' => (string) ($c['name'] ?? 'Generated image'),
                                            'prompt' => (string) ($c['step_prompt'] ?? ''),
                                        ],
                                        $aiCandidates
                                    ));
                                @endphp
                                <div x-data="{
                                    previewOpen: false,
                                    previewIndex: 0,
                                    touchStartX: 0,
                                    items: @js($aiPreviewItems),
                                    openPreview(idx) {
                                        this.previewIndex = idx;
                                        this.previewOpen = true;
                                    },
                                    prevPreview() {
                                        if (!this.items.length) return;
                                        this.previewIndex = (this.previewIndex - 1 + this.items.length) % this.items.length;
                                    },
                                    nextPreview() {
                                        if (!this.items.length) return;
                                        this.previewIndex = (this.previewIndex + 1) % this.items.length;
                                    },
                                    onTouchEnd(e) {
                                        const dx = (e.changedTouches[0]?.clientX ?? 0) - this.touchStartX;
                                        if (Math.abs(dx) > 40) {
                                            dx < 0 ? this.nextPreview() : this.prevPreview();
                                        }
                                    }
                                }"
                                @keydown.escape.window="previewOpen = false"
                                @keydown.arrow-left.window="if (previewOpen) prevPreview()"
                                @keydown.arrow-right.window="if (previewOpen) nextPreview()">
                                    <h3 class="text-sm font-medium mb-3">Generated this session ({{ count($aiCandidates) }})</h3>
                                    <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                        @foreach ($aiCandidates as $candidateIndex => $candidate)
                                            <li wire:key="ai-candidate-{{ $candidate['id'] }}-{{ $candidate['version'] ?? 1 }}" class="rounded-xl border border-[#EFE7D6] p-3 space-y-3">
                                                <button type="button"
                                                    @click="openPreview({{ $candidateIndex }})"
                                                    class="relative block aspect-square w-full overflow-hidden rounded-lg bg-[#FAF6EF] cursor-zoom-in focus:outline-none focus:ring-2 focus:ring-[#C9A227]"
                                                    aria-label="View generated image fullscreen">
                                                    <img src="{{ route('admin.products.ai-candidate', $candidate['id']) }}?v={{ $candidate['version'] ?? 1 }}"
                                                        alt="{{ $candidate['name'] }}"
                                                        class="h-full w-full object-cover">
                                                    <span class="absolute top-2 left-2 rounded bg-[#1E1E1E]/90 px-2 py-0.5 text-[10px] font-semibold text-white">Admin only</span>
                                                    @if (($candidate['step_total'] ?? 1) > 1)
                                                        <span class="absolute bottom-2 left-2 rounded bg-white/95 px-2 py-0.5 text-[10px] font-semibold text-[#1E1E1E] ring-1 ring-[#E0D6C2]">
                                                            Step {{ ((int) ($candidate['step_index'] ?? 0)) + 1 }}/{{ $candidate['step_total'] }}
                                                        </span>
                                                    @endif
                                                </button>
                                                @if (! empty($candidate['step_prompt']))
                                                    <p class="line-clamp-2 text-[11px] text-[#8C8474]" title="{{ $candidate['step_prompt'] }}">{{ $candidate['step_prompt'] }}</p>
                                                @endif
                                                <div class="flex flex-wrap gap-1">
                                                    <button type="button"
                                                        @click="retryAiStep(@js($candidate['id']))"
                                                        :disabled="generating"
                                                        class="inline-flex items-center gap-1 rounded border border-[#E0D6C2] px-2 py-1 text-xs text-[#1E1E1E] hover:bg-[#FAF6EF] disabled:opacity-60"
                                                        title="Retry this step">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
                                                            <path fill-rule="evenodd" d="M15.312 11.342a5.25 5.25 0 0 1-8.9 2.433l-.707.708A6.75 6.75 0 1 0 4.5 7.5H3.06a.75.75 0 0 0-.53 1.28l2.25 2.25a.75.75 0 0 0 1.06 0l2.25-2.25A.75.75 0 0 0 7.56 7.5H6a3.75 3.75 0 1 1 6.364 2.702l.707-.707a5.232 5.232 0 0 1 2.24-1.153Z" clip-rule="evenodd"/>
                                                        </svg>
                                                        Retry
                                                    </button>
                                                    <button type="button"
                                                        @click="openAiEditor(@js($candidate['id']))"
                                                        class="rounded border border-[#C9A227] px-2 py-1 text-xs text-[#C9A227] hover:bg-[#FAF6EF]">
                                                        Edit
                                                    </button>
                                                    <button type="button"
                                                        wire:click="promoteAiCandidate(@js($candidate['id']))"
                                                        wire:loading.attr="disabled"
                                                        class="rounded border border-emerald-300 px-2 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-50"
                                                        title="Make public on the storefront gallery">
                                                        Make public
                                                    </button>
                                                    <button type="button"
                                                        wire:click="removeAiCandidate(@js($candidate['id']))"
                                                        class="rounded border border-rose-200 px-2 py-1 text-xs text-rose-700 hover:bg-rose-50"
                                                        title="Discard and delete the admin-only saved image">
                                                        Discard
                                                    </button>
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>

                                    <template x-teleport="body">
                                        <div x-show="previewOpen" x-cloak
                                            class="fixed inset-0 z-[95] flex flex-col bg-black/95 text-white"
                                            @touchstart.passive="touchStartX = $event.touches[0]?.clientX ?? 0"
                                            @touchend="onTouchEnd($event)"
                                            role="dialog"
                                            aria-modal="true"
                                            aria-label="Fullscreen generated image preview">
                                            <div class="flex shrink-0 items-center justify-between gap-3 px-4 py-3">
                                                <span class="text-xs font-medium text-white/80 tabular-nums"
                                                    x-text="(previewIndex + 1) + ' / ' + items.length"></span>
                                                <button type="button"
                                                    @click="previewOpen = false"
                                                    class="rounded-full bg-white/15 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-white/25">
                                                    Close
                                                </button>
                                            </div>
                                            <div class="relative flex min-h-0 flex-1 items-center justify-center px-2 sm:px-12">
                                                <button type="button"
                                                    x-show="items.length > 1"
                                                    @click="prevPreview()"
                                                    class="absolute left-2 sm:left-4 z-10 rounded-full bg-white/15 p-2.5 text-white hover:bg-white/25"
                                                    aria-label="Previous image">
                                                    &#8592;
                                                </button>
                                                <img
                                                    :src="items[previewIndex]?.url"
                                                    :alt="items[previewIndex]?.name"
                                                    class="max-h-full max-w-full rounded-lg object-contain select-none">
                                                <button type="button"
                                                    x-show="items.length > 1"
                                                    @click="nextPreview()"
                                                    class="absolute right-2 sm:right-4 z-10 rounded-full bg-white/15 p-2.5 text-white hover:bg-white/25"
                                                    aria-label="Next image">
                                                    &#8594;
                                                </button>
                                            </div>
                                            <div x-show="items[previewIndex]?.prompt" class="shrink-0 px-4 py-3 text-center">
                                                <p class="mx-auto max-w-2xl text-xs text-white/80 line-clamp-2" x-text="items[previewIndex]?.prompt"></p>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            @endif

                        <div wire:ignore>
                            <template x-teleport="body">
                                <template x-if="aiEditorOpen">
                                    <div
                                        class="fixed inset-0 z-[80] flex items-center justify-center bg-black/60 p-4"
                                        @keydown.escape.window="closeAiEditor()"
                                        @click.self="onAiEditorOutside()"
                                        role="dialog"
                                        aria-modal="true"
                                        aria-label="Edit generated image">
                                        <div class="w-full max-w-3xl overflow-hidden rounded-xl bg-white shadow-xl" @click.stop>
                                            <div class="flex items-center justify-between border-b border-[#EFE7D6] px-4 py-3">
                                                <h3 class="font-semibold">Edit generated image</h3>
                                                <button type="button" @click="closeAiEditor()" class="text-sm text-[#6B6459] hover:text-[#1E1E1E]">Close</button>
                                            </div>
                                            <div class="max-h-[60vh] bg-[#FAF6EF]">
                                                <img x-ref="aiCropImage" :src="aiEditorSrc" alt="" class="mx-auto block max-h-[60vh] max-w-full">
                                            </div>
                                            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[#EFE7D6] px-4 py-3">
                                                <div class="flex flex-wrap gap-2">
                                                    <button type="button" @click="rotateAi(-90)" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF]">Rotate left</button>
                                                    <button type="button" @click="rotateAi(90)" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF]">Rotate right</button>
                                                    <button type="button" @click="resetAiCrop()" class="rounded border border-[#E0D6C2] px-3 py-1.5 text-xs hover:bg-[#FAF6EF]">Reset</button>
                                                </div>
                                                <div class="flex gap-2">
                                                    <button type="button" @click="closeAiEditor()" class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm">Cancel</button>
                                                    <button type="button" @click="applyAiCrop()" class="rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b8931f]">Apply</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    @teleport('body')
        <div wire:key="priced-image-modal-host">
            @if ($showPricedImageModal)
                @php
                    $pricedPrimaryPath = $product?->primaryImagePath();
                    $pricedPrimaryUrl = $pricedPrimaryPath
                        ? \App\Support\StorefrontAssets::url($pricedPrimaryPath)
                        : null;
                    $pricedCompareLine = ($product?->compare_at_price !== null
                        && (float) $product->compare_at_price > (float) $product->price)
                        ? \App\Support\Bangla::digits((string) (int) round((float) $product->compare_at_price))
                        : '';
                    $pricedSaleLine = '৳'.\App\Support\Bangla::digits((string) (int) round((float) ($product?->price ?? 0)));
                    $pricedUnitLabel = '/'.($product?->priceUnitLabel() ?? 'পিস');
                    $pricedStampConfig = [
                        'primaryUrl' => $pricedPrimaryUrl,
                        'priceLine' => $pricedSaleLine,
                        'compareLine' => $pricedCompareLine,
                        'unitLabel' => $pricedUnitLabel,
                        'x' => (float) $pricedImageX,
                        'y' => (float) $pricedImageY,
                        'font' => (int) $pricedImageFont,
                        'position' => $pricedImagePosition,
                        'logo' => (bool) $pricedImageLogo,
                        'logoPosition' => $pricedImageLogoPosition,
                        'logoSize' => (int) $pricedImageLogoSize,
                        'logoX' => (float) $pricedImageLogoX,
                        'logoY' => (float) $pricedImageLogoY,
                        'logoUrl' => \App\Services\Admin\ProductPricedImageService::LOGO_PUBLIC_PATH,
                        'hasPricedImage' => filled($product?->priced_image_path),
                    ];
                @endphp
                <div class="fixed inset-0 z-[80] flex items-stretch justify-center bg-black/50 sm:items-center sm:p-4"
                    wire:click.self="closePricedImageModal"
                    wire:key="priced-image-modal"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Priced image controls">
                    <div class="flex h-dvh w-full max-w-4xl flex-col overflow-hidden bg-white shadow-xl sm:h-auto sm:max-h-[min(90dvh,42rem)] sm:rounded-xl"
                        wire:click.stop>
                        <div class="flex shrink-0 items-center justify-between gap-3 border-b border-[#EFE7D6] px-4 py-3">
                            <h2 class="font-semibold text-lg">Priced image</h2>
                            <button type="button" wire:click="closePricedImageModal"
                                class="shrink-0 rounded-full border border-[#E0D6C2] px-3 py-1.5 text-sm font-medium text-[#1E1E1E] hover:bg-[#FAF6EF]">
                                Close
                            </button>
                        </div>

                        {{-- One scrollable body so Save/Delete stay reachable on short viewports. --}}
                        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain" data-priced-image-modal-scroll>
                            {{-- Keep Alpine stamp editor out of Livewire morphs so drag/resize state is not destroyed mid-sync. --}}
                            <div wire:ignore data-priced-stamp-editor-host>
                                <div x-data="pricedImageStampEditor(@js($pricedStampConfig))"
                                    data-priced-stamp-editor>
                                    <div class="space-y-3 border-b border-[#EFE7D6] px-4 py-3">
                                        <div class="flex gap-1.5" role="group" aria-label="Text position">
                                            @foreach ([
                                                'top-left' => 'Top left',
                                                'top-right' => 'Top right',
                                                'bottom-left' => 'Bottom left',
                                                'bottom-right' => 'Bottom right',
                                                'center' => 'Center',
                                            ] as $value => $label)
                                                <button type="button"
                                                    @click="snap('{{ $value }}')"
                                                    title="{{ $label }}"
                                                    aria-label="{{ $label }}"
                                                    :aria-pressed="stampPosition === '{{ $value }}' ? 'true' : 'false'"
                                                    class="inline-flex h-10 flex-1 items-center justify-center rounded-lg border transition"
                                                    :class="stampPosition === '{{ $value }}'
                                                        ? 'border-[#1E1E1E] bg-[#1E1E1E] text-white'
                                                        : 'border-[#E0D6C2] bg-white text-[#1E1E1E] hover:bg-[#FAF6EF]'">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                                                        <rect x="2.5" y="2.5" width="15" height="15" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5" opacity="0.45"/>
                                                        @switch($value)
                                                            @case('top-left')
                                                                <rect x="4" y="4" width="5.5" height="4" rx="0.75"/>
                                                                @break
                                                            @case('top-right')
                                                                <rect x="10.5" y="4" width="5.5" height="4" rx="0.75"/>
                                                                @break
                                                            @case('bottom-left')
                                                                <rect x="4" y="12" width="5.5" height="4" rx="0.75"/>
                                                                @break
                                                            @case('bottom-right')
                                                                <rect x="10.5" y="12" width="5.5" height="4" rx="0.75"/>
                                                                @break
                                                            @default
                                                                <rect x="6.5" y="7.5" width="7" height="5" rx="0.75"/>
                                                        @endswitch
                                                    </svg>
                                                    <span class="sr-only">{{ $label }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                        <div class="flex items-center gap-3">
                                            <input id="priced-image-font" type="range"
                                                min="{{ \App\Services\Admin\ProductPricedImageService::FONT_MIN }}"
                                                max="{{ \App\Services\Admin\ProductPricedImageService::FONT_MAX }}"
                                                step="4"
                                                x-model.number="stampFont"
                                                @change="syncToWire()"
                                                @input="stampFont = Number($event.target.value)"
                                                aria-label="Text size in pixels"
                                                class="min-w-0 flex-1">
                                            <input type="number"
                                                min="{{ \App\Services\Admin\ProductPricedImageService::FONT_MIN }}"
                                                max="{{ \App\Services\Admin\ProductPricedImageService::FONT_MAX }}"
                                                x-model.number="stampFont"
                                                @change="syncToWire()"
                                                aria-label="Text size in pixels"
                                                class="w-20 rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm tabular-nums">
                                        </div>
                                        <div class="space-y-2 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/60 px-3 py-2.5">
                                            <label class="flex items-center gap-2 text-sm text-[#1E1E1E]">
                                                <input type="checkbox" x-model="logoEnabled" @change="syncToWire()"
                                                    class="rounded border-[#E0D6C2] text-[#C9A227] focus:ring-[#C9A227]">
                                                Put logo on image
                                            </label>
                                            <div class="flex items-center gap-3" :class="{ 'opacity-60': ! logoEnabled }">
                                                <img src="{{ \App\Services\Admin\ProductPricedImageService::LOGO_PUBLIC_PATH }}"
                                                    alt="Brand logo" class="h-7 w-auto object-contain">
                                                <input id="priced-image-logo-size" type="range"
                                                    min="{{ \App\Services\Admin\ProductPricedImageService::LOGO_SIZE_MIN }}"
                                                    max="{{ \App\Services\Admin\ProductPricedImageService::LOGO_SIZE_MAX }}"
                                                    step="1"
                                                    x-model.number="logoSize"
                                                    @change="syncToWire()"
                                                    :disabled="! logoEnabled"
                                                    aria-label="Logo size percent"
                                                    class="min-w-0 flex-1 disabled:opacity-60">
                                                <span class="w-10 text-right text-xs tabular-nums text-[#6B6459]" x-text="`${logoSize}%`"></span>
                                            </div>
                                            <div class="flex gap-1.5" role="group" aria-label="Logo position"
                                                :class="{ 'opacity-60': ! logoEnabled }">
                                                @foreach ([
                                                    'top-left' => 'Logo top left',
                                                    'top-right' => 'Logo top right',
                                                    'bottom-left' => 'Logo bottom left',
                                                    'bottom-right' => 'Logo bottom right',
                                                    'center' => 'Logo center',
                                                ] as $value => $label)
                                                    <button type="button"
                                                        @click="snapLogo('{{ $value }}')"
                                                        title="{{ $label }}"
                                                        aria-label="{{ $label }}"
                                                        :aria-pressed="logoPosition === '{{ $value }}' ? 'true' : 'false'"
                                                        :disabled="! logoEnabled"
                                                        class="inline-flex h-9 flex-1 items-center justify-center rounded-lg border transition disabled:cursor-not-allowed"
                                                        :class="logoPosition === '{{ $value }}'
                                                            ? 'border-[#1E1E1E] bg-[#1E1E1E] text-white'
                                                            : 'border-[#E0D6C2] bg-white text-[#1E1E1E] hover:bg-[#FAF6EF]'">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                                            <rect x="2.5" y="2.5" width="15" height="15" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5" opacity="0.45"/>
                                                            @switch($value)
                                                                @case('top-left')
                                                                    <rect x="4" y="4" width="5.5" height="4" rx="0.75"/>
                                                                    @break
                                                                @case('top-right')
                                                                    <rect x="10.5" y="4" width="5.5" height="4" rx="0.75"/>
                                                                    @break
                                                                @case('bottom-left')
                                                                    <rect x="4" y="12" width="5.5" height="4" rx="0.75"/>
                                                                    @break
                                                                @case('bottom-right')
                                                                    <rect x="10.5" y="12" width="5.5" height="4" rx="0.75"/>
                                                                    @break
                                                                @default
                                                                    <rect x="6.5" y="7.5" width="7" height="5" rx="0.75"/>
                                                            @endswitch
                                                        </svg>
                                                        <span class="sr-only">{{ $label }}</span>
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center" data-priced-image-actions>
                                            <button type="button"
                                                @click="syncAndGenerate()"
                                                class="inline-flex w-full items-center justify-center rounded-full bg-[#1E1E1E] px-5 py-2.5 text-sm font-semibold text-white hover:bg-black disabled:opacity-60 sm:w-auto"
                                                :disabled="generating || deleting"
                                                :aria-busy="generating ? 'true' : 'false'">
                                                <span x-show="! generating" x-text="hasPricedImage ? 'Save & rebuild' : 'Save & generate'"></span>
                                                <span x-show="generating" x-cloak>Saving…</span>
                                            </button>
                                            <button type="button"
                                                x-show="hasPricedImage"
                                                x-cloak
                                                @click="deletePricedImage()"
                                                class="inline-flex w-full items-center justify-center rounded-full border border-rose-300 px-5 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-60 sm:w-auto"
                                                :disabled="generating || deleting"
                                                :aria-busy="deleting ? 'true' : 'false'">
                                                <span x-show="! deleting">Delete</span>
                                                <span x-show="deleting" x-cloak>Deleting…</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="space-y-3 px-4 py-4">
                                        @if ($pricedPrimaryUrl)
                                            <div class="overflow-hidden rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]">
                                                {{-- Outer stage padding keeps resize handles tappable; stamp/logo % coords must use the image frame (matches GD bake). --}}
                                                <div class="inline-block w-full touch-none p-8 sm:p-4" data-priced-stamp-stage>
                                                    <div class="relative inline-block w-full" data-overlay-image-frame>
                                                        <img src="{{ $pricedPrimaryUrl }}" alt="Primary product image"
                                                            @load="onStageImageLoad($event)"
                                                            class="pointer-events-none block w-full object-contain"
                                                            draggable="false">
                                                        <div
                                                            class="absolute z-10 cursor-move select-none touch-none rounded-sm shadow-sm outline outline-1 outline-[#C9A227]/70"
                                                            :style="stampBoxStyle()"
                                                            @pointerdown="startDrag($event)"
                                                            title="Drag to move · resize from the corner handle"
                                                            role="slider"
                                                            aria-label="Price stamp position"
                                                        >
                                                            <p x-show="compareLine" x-cloak class="pointer-events-none relative leading-none">
                                                                <span x-text="compareLine" class="line-through decoration-2"></span>
                                                            </p>
                                                            <p class="pointer-events-none leading-none">
                                                                <span x-text="priceLine"></span><span x-text="unitLabel" class="ml-0.5"></span>
                                                            </p>
                                                            <button type="button"
                                                                class="absolute left-full top-full z-30 ml-1 mt-1 flex h-10 w-10 touch-none cursor-nwse-resize items-center justify-center sm:ml-0.5 sm:mt-0.5 sm:h-7 sm:w-7"
                                                                aria-label="Resize price stamp"
                                                                title="Drag to resize"
                                                                @pointerdown.stop.prevent="startResize($event)"
                                                            >
                                                                <span class="pointer-events-none h-4 w-4 rounded-sm border-2 border-[#C9A227] bg-white shadow sm:h-3 sm:w-3 sm:border"></span>
                                                            </button>
                                                        </div>
                                                        <div
                                                            x-show="logoEnabled"
                                                            x-cloak
                                                            class="absolute z-10 cursor-move select-none touch-none rounded-sm outline outline-1 outline-[#C9A227]/50"
                                                            :style="logoBoxStyle()"
                                                            @pointerdown="startLogoDrag($event)"
                                                            title="Drag to move logo"
                                                            role="slider"
                                                            aria-label="Logo position"
                                                        >
                                                            <img :src="logoUrl" alt="" class="pointer-events-none h-full w-full object-contain" draggable="false">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <p class="text-xs text-[#8C8474]">
                                                Drag the price stamp and logo to place them. Position and size apply when you Save &amp; rebuild.
                                            </p>
                                        @else
                                            <div class="rounded-xl border border-dashed border-[#E0D6C2] bg-[#FAF6EF] px-4 py-12 text-center text-sm text-[#8C8474]">
                                                Add a primary product image first to place the price stamp.
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-3 border-t border-[#EFE7D6] px-4 py-4">
                                @error('pricedImage')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('pricedImagePosition')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('pricedImageFont')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('pricedImageX')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('pricedImageY')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('pricedImageLogo')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('pricedImageLogoPosition')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('pricedImageLogoSize')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('pricedImageLogoX')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('pricedImageLogoY')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                @if ($product?->priced_image_path)
                                    <div class="overflow-hidden rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]">
                                        <p class="border-b border-[#EFE7D6] px-3 py-2 text-[11px] text-[#8C8474]">Last generated</p>
                                        <img src="{{ \App\Support\StorefrontAssets::url($product->priced_image_path) }}?v={{ $product->updated_at?->timestamp }}"
                                            alt="Priced image preview" class="w-full object-contain">
                                    </div>
                                @endif
                                <p class="text-xs text-[#8C8474]">Uses the primary product image and current price / regular price. Rebuild after changing photo or price.</p>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    @endteleport
</div>
