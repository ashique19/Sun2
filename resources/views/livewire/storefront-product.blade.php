<x-storefront.shell>
    @php
        $images = $product->images->where('is_admin_only', false)->values();
        $active = $images[$activeImage] ?? $images->first();
        $activeUrl = $active
            ? (\App\Support\StorefrontAssets::largestAvailableUrl($active->path)
                ?? \App\Support\StorefrontAssets::mediumUrl($active->path)
                ?? \App\Support\StorefrontAssets::url($active->path))
            : null;
        $descriptionBn = \App\Support\ProductDescriptionHtml::bangla($product);
        $descriptionEn = \App\Support\ProductDescriptionHtml::english($product);
        $descriptionHasBoth = $descriptionBn !== '' && $descriptionEn !== '';
        $descriptionDefaultLang = $descriptionBn !== '' ? 'bn' : 'en';
        $descriptionHtml = \App\Support\ProductDescriptionHtml::forStorefront($product);
    @endphp

    <div class="mx-auto max-w-6xl px-4 py-4 pb-24 lg:pb-0">
        <div class="mb-2 flex items-center gap-2 md:mb-4 md:block">
            <nav class="min-w-0 flex-1 text-xs text-[#5C564C] md:mb-4" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" wire:navigate class="hover:text-[#7A6114]">{{ __('storefront.breadcrumb_home') }}</a>
                @if ($product->category)
                    <span class="mx-2">/</span>
                    <a href="{{ route('category.show', $product->category) }}" wire:navigate class="hover:text-[#7A6114]">{{ $product->category->name }}</a>
                @endif
                {{-- Product name is the page H1; keep it out of the mobile breadcrumb to free the row for neighbor nav --}}
                <span class="mx-2 hidden sm:inline">/</span>
                <span class="hidden text-[#1E1E1E] line-clamp-1 sm:inline">{{ $product->name }}</span>
            </nav>

            <x-storefront.product-neighbor-nav :product="$product" class="shrink-0" />
        </div>

        <div class="grid gap-8 lg:grid-cols-2 lg:gap-10">
            <div class="min-w-0">
                <div class="overflow-hidden rounded-xl border border-[#EFE7D6] bg-white aspect-square">
                    @if ($activeUrl)
                        @php
                            $galleryUrls = $images
                                ->map(fn ($img) => \App\Support\StorefrontAssets::largestAvailableUrl($img->path) ?? \App\Support\StorefrontAssets::url($img->path))
                                ->filter()
                                ->values()
                                ->all();
                        @endphp
                        <div class="relative h-full w-full cursor-zoom-in"
                            data-image-retry-wrap
                            data-image-loading
                            x-on:storefront-modal-order.window="$wire.addToCart()"
                            x-on:click="$dispatch('open-product-image', {
                                imageUrls: {{ \Illuminate\Support\Js::from($galleryUrls) }},
                                imageIndex: {{ (int) $activeImage }},
                                imageUrl: {{ \Illuminate\Support\Js::from($galleryUrls[$activeImage] ?? $activeUrl) }},
                                productName: {{ \Illuminate\Support\Js::from($product->name.' — ৳ '.number_format((float) $product->price, 0)) }},
                                actionLabel: {{ \Illuminate\Support\Js::from($product->isInStock() ? 'অর্ডার করুন' : '') }},
                                actionEvent: 'storefront-modal-order'
                            })">
                            <img src="{{ $activeUrl }}"
                                data-image-retry
                                data-image-src="{{ $activeUrl }}"
                                alt="{{ $product->name }}"
                                class="h-full w-full object-cover"
                                fetchpriority="high">
                            <span class="pointer-events-none absolute bottom-2.5 left-2.5 z-10 inline-flex items-baseline gap-1 rounded-full bg-[#1E1E1E]/85 px-3 py-1 text-sm font-bold text-white shadow-sm backdrop-blur-xs md:hidden">
                                <span>&#2547; {{ \App\Support\Bangla::money($product->price) }}</span>
                                @if ($product->price_unit)
                                    <span class="text-[11px] font-normal text-white/85">/ {{ $product->price_unit }}</span>
                                @endif
                            </span>
                            <span class="pointer-events-none absolute bottom-2.5 right-2.5 z-10 inline-flex items-center gap-1 rounded-full bg-black/55 px-2.5 py-1 text-[11px] font-medium text-white backdrop-blur-xs">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="11" cy="11" r="8" />
                                    <path d="m21 21-4.3-4.3" />
                                    <path d="M11 8v6" />
                                    <path d="M8 11h6" />
                                </svg>
                                <span>Full</span>
                            </span>
                            <div data-image-loading-spinner
                                class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center bg-[#F1EADB]"
                                aria-hidden="true">
                                <span class="size-7 animate-spin rounded-full border-2 border-[#D8CDB6] border-t-[#C9A227]"></span>
                            </div>
                            <button type="button"
                                hidden
                                data-image-retry-btn
                                x-on:click.stop
                                class="absolute inset-0 z-20 flex items-center justify-center bg-[#F1EADB]/90 px-3 text-center text-sm font-medium text-[#7A6114]">
                                {{ __('storefront.image_retry') }}
                            </button>
                        </div>
                    @else
                        <div class="flex h-full w-full items-center justify-center bg-[#F1EADB] text-5xl text-[#7A6114]">&#9670;</div>
                    @endif
                </div>
                @if ($images->count() > 1)
                    <div class="mt-3 grid grid-cols-5 gap-2">
                        @foreach ($images as $index => $image)
                            @if ($thumb = \App\Support\StorefrontAssets::smallUrl($image->path) ?? \App\Support\StorefrontAssets::url($image->path))
                                <button type="button" wire:click="selectImage({{ $index }})"
                                    class="aspect-square overflow-hidden rounded-lg border-2 {{ $activeImage === $index ? 'border-[#C9A227]' : 'border-transparent' }}">
                                    <img src="{{ $thumb }}"
                                        data-image-retry
                                        data-image-src="{{ $thumb }}"
                                        alt=""
                                        class="h-full w-full object-cover"
                                        loading="lazy"
                                        decoding="async">
                                </button>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="min-w-0">
                <h1 class="font-serif text-3xl font-semibold leading-tight">{{ $product->name }}</h1>

                <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1">
                    <x-storefront.product-price :product="$product" size="lg" />
                    @if ($product->is_new)
                        <span class="rounded-full bg-[#F1EADB] px-2.5 py-0.5 text-xs text-[#6B6459]">{{ __('storefront.new_badge') }}</span>
                    @endif
                    @if ($product->is_best_seller)
                        <span class="rounded-full bg-[#F1EADB] px-2.5 py-0.5 text-xs text-[#6B6459]">{{ __('storefront.best_seller') }}</span>
                    @endif
                    @if ($product->isInStock())
                        <span class="ml-auto rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">{{ __('storefront.in_stock') }}</span>
                    @else
                        <span class="ml-auto rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-medium text-rose-700">{{ __('storefront.out_of_stock') }}</span>
                    @endif
                </div>

                @if ($product->review_count > 0)
                    <div class="mt-2 flex items-center gap-2 text-sm text-[#6B6459]">
                        <span class="text-[#7A6114]">
                            @for ($i = 1; $i <= 5; $i++)
                                {{ $i <= round($product->rating_avg) ? '★' : '☆' }}
                            @endfor
                        </span>
                        <span>{{ number_format($product->rating_avg, 1) }} ({{ $product->review_count }})</span>
                    </div>
                @endif

                {{-- Buy controls sit above the description so they are visible on small screens --}}
                <div class="mt-6 flex flex-nowrap items-center gap-2 sm:gap-3">
                    <div class="flex shrink-0 items-center rounded-full border border-[#E0D6C2] overflow-hidden bg-white">
                        <button type="button" wire:click="$set('quantity', max(1, quantity - 1))"
                            class="px-2.5 sm:px-3 py-2.5 hover:bg-[#F1EADB]" aria-label="-">−</button>
                        <span class="px-2 sm:px-4 py-2.5 text-sm font-medium min-w-[1.75rem] sm:min-w-[2.5rem] text-center tabular-nums">{{ $quantity }}</span>
                        <button type="button" wire:click="$set('quantity', quantity + 1)"
                            class="px-2.5 sm:px-3 py-2.5 hover:bg-[#F1EADB]" aria-label="+">+</button>
                    </div>
                    <button type="button" wire:click="addToCart"
                        wire:loading.attr="disabled"
                        wire:target="addToCart"
                        @disabled(! $product->isInStock())
                        class="min-w-0 flex-1 rounded-full bg-[#8F7218] px-4 sm:px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-[#7A6114] transition disabled:opacity-50 disabled:cursor-not-allowed truncate">
                        <span wire:loading.remove wire:target="addToCart">{{ __('storefront.add_to_cart') }}</span>
                        <span wire:loading wire:target="addToCart">যোগ হচ্ছে…</span>
                    </button>
                    <button type="button" wire:click="toggleWishlist"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center gap-2 rounded-full border border-[#E0D6C2] bg-white text-sm hover:bg-[#FAF6EF] transition sm:h-auto sm:w-auto sm:px-4 sm:py-3"
                        title="{{ $isWishlisted ? __('storefront.saved') : __('storefront.save') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="{{ $isWishlisted ? 'currentColor' : 'none' }}" aria-hidden="true" class="{{ $isWishlisted ? 'text-[#7A6114]' : 'text-[#6B6459]' }}">
                            <path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" d="M12 20s-7-4.35-7-9.2A3.8 3.8 0 0 1 12 7.5a3.8 3.8 0 0 1 7 3.3C19 15.65 12 20 12 20Z"/>
                        </svg>
                        <span class="hidden sm:inline">{{ $isWishlisted ? __('storefront.saved') : __('storefront.save') }}</span>
                    </button>
                </div>

                @if ($wishlistPrompt)
                    <div class="mt-2.5 flex items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs text-amber-900">
                        <span>{{ $wishlistPrompt }}</span>
                        <a href="{{ route('login') }}" wire:navigate class="shrink-0 font-semibold text-[#7A6114] underline">লগইন করুন</a>
                    </div>
                @endif

                @php
                    $whatsappBase = rtrim((string) config('seo.whatsapp_url', ''), '/');
                    $whatsappText = trim(implode("\n", array_filter([
                        'আসসালামু আলাইকুম, আমি এই প্রোডাক্টটি সম্পর্কে জানতে / অর্ডার করতে চাই:',
                        $product->name.($product->sku ? ' (Code: '.$product->sku.')' : ''),
                        'Price: ৳'.number_format((float) $product->price),
                        route('product.show', $product->slug),
                    ])));
                    $whatsappProductUrl = $whatsappBase !== '' ? $whatsappBase.'?text='.rawurlencode($whatsappText) : null;
                @endphp
                @if ($whatsappProductUrl)
                    <div class="mt-3">
                        <a href="{{ $whatsappProductUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            data-product-whatsapp-cta
                            class="inline-flex w-full items-center justify-center gap-2 rounded-full border border-emerald-600/30 bg-emerald-50/70 px-5 py-2.5 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-100/80 sm:w-auto">
                            <span>Order / Ask on WhatsApp</span>
                        </a>
                    </div>
                @endif

                @if ($product->video_url)
                    @php
                        $videoIframe = \App\Support\VideoEmbed::iframeUrl($product->video_url);
                        $videoLabel = \App\Support\VideoEmbed::platformLabel($product->video_url);
                    @endphp
                    <div class="mt-6 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/60 p-4">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wide text-[#7A6114]">{{ $videoLabel }}</span>
                            <a href="{{ $product->video_url }}" target="_blank" rel="noopener noreferrer"
                                class="text-xs font-semibold text-[#C9A227] hover:underline">
                                Open video &rarr;
                            </a>
                        </div>
                        @if ($videoIframe)
                            <div class="mt-3 overflow-hidden rounded-lg bg-black aspect-[9/16] max-w-[260px] mx-auto">
                                <iframe src="{{ $videoIframe }}"
                                    class="h-full w-full"
                                    allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share"
                                    allowfullscreen
                                    loading="lazy"></iframe>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($descriptionHtml)
                    <div class="mt-6"
                        @if ($descriptionHasBoth)
                            x-data="{ descLang: @js($descriptionDefaultLang) }"
                            data-description-lang-switch
                        @endif
                    >
                        @if ($descriptionHasBoth)
                            <div class="mb-2 flex justify-end" role="group" aria-label="Description language">
                                <div class="inline-flex overflow-hidden rounded border border-[#E0D6C2] bg-white text-[11px] font-semibold tracking-wide">
                                    <button type="button"
                                        @click="descLang = 'bn'"
                                        :class="descLang === 'bn' ? 'bg-[#1E1E1E] text-white' : 'text-[#6B6459] hover:bg-[#FAF6EF]'"
                                        class="px-2 py-0.5 transition"
                                        :aria-pressed="descLang === 'bn' ? 'true' : 'false'">
                                        Bn
                                    </button>
                                    <button type="button"
                                        @click="descLang = 'en'"
                                        :class="descLang === 'en' ? 'bg-[#1E1E1E] text-white' : 'text-[#6B6459] hover:bg-[#FAF6EF]'"
                                        class="px-2 py-0.5 transition"
                                        :aria-pressed="descLang === 'en' ? 'true' : 'false'"
                                        data-description-lang-en>
                                        En
                                    </button>
                                </div>
                            </div>
                            <div class="product-description text-[#6B6459]" x-show="descLang === 'bn'" x-cloak data-description-bn>
                                {!! $descriptionBn !!}
                            </div>
                            <div class="product-description text-[#6B6459]" x-show="descLang === 'en'" x-cloak data-description-en>
                                {!! $descriptionEn !!}
                            </div>
                        @else
                            <div class="product-description text-[#6B6459]">
                                {!! $descriptionHtml !!}
                            </div>
                        @endif
                    </div>
                @else
                    <p class="mt-6 text-[#6B6459] leading-relaxed">
                        {{ __('storefront.handmade_tagline') }}
                    </p>
                @endif

                <div class="mt-8 rounded-xl border border-[#E7DFCF] bg-white p-4 text-sm text-[#6B6459] space-y-1">
                    <p>&#10003; {{ __('storefront.cash_on_delivery') }}</p>
                    <p>&#10003; {{ __('storefront.free_delivery_dhaka') }}</p>
                    <p>&#10003; {{ __('storefront.helpline_with_number') }}</p>
                </div>
            </div>
        </div>

        @if ($relatedProducts->isNotEmpty())
            <section class="mt-16" aria-labelledby="related-products-heading">
                <h2 id="related-products-heading" class="font-serif text-2xl font-semibold mb-6">{{ __('storefront.related_products') }}</h2>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-5">
                    @foreach ($relatedProducts as $related)
                        <x-storefront.product-card :product="$related" />
                    @endforeach
                </div>
            </section>
        @endif

        <div class="mt-16 grid lg:grid-cols-2 gap-10">
            <div>
                <h2 class="font-serif text-2xl font-semibold mb-6">{{ __('storefront.customer_reviews') }}</h2>
                @if ($product->approvedReviews->isEmpty())
                    <p class="text-sm text-[#5C564C]">{{ __('storefront.no_reviews') }}</p>
                @else
                    <div class="space-y-4">
                        @foreach ($product->approvedReviews as $review)
                            <div class="rounded-xl border border-[#EFE7D6] bg-white p-5">
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <span class="font-medium text-sm">{{ $review->user?->name ?? __('storefront.account') }}</span>
                                    <span class="text-[#7A6114] text-sm">
                                        @for ($i = 1; $i <= 5; $i++){{ $i <= $review->rating ? '★' : '☆' }}@endfor
                                    </span>
                                </div>
                                @if ($review->title)
                                    <p class="font-medium text-sm mb-1">{{ $review->title }}</p>
                                @endif
                                <p class="text-sm text-[#6B6459] leading-relaxed">{{ $review->body }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div>
                <h2 class="font-serif text-2xl font-semibold mb-6">{{ __('storefront.write_review') }}</h2>
                @auth
                    @if ($reviewMessage)
                        <div class="rounded-lg bg-emerald-50 text-emerald-700 text-sm px-4 py-3 mb-4">{{ __('storefront.review_thanks') }}</div>
                    @endif
                    @if ($reviewError)
                        <div class="rounded-lg bg-rose-50 text-rose-700 text-sm px-4 py-3 mb-4">{{ __('storefront.already_reviewed') }}</div>
                    @endif
                    <form wire:submit="submitReview" class="rounded-xl border border-[#EFE7D6] bg-white p-6 space-y-4">
                        <div>
                            <label class="block text-sm font-medium mb-1">{{ __('storefront.rating') }}</label>
                            <select wire:model="reviewRating" class="rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                                @for ($r = 5; $r >= 1; $r--)
                                    <option value="{{ $r }}">{{ $r }}</option>
                                @endfor
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">{{ __('storefront.review_title_optional') }}</label>
                            <input type="text" wire:model="reviewTitle" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">{{ __('storefront.your_review') }}</label>
                            <textarea wire:model="reviewBody" rows="4" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm"></textarea>
                            @error('reviewBody') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" class="rounded-full bg-[#8F7218] px-8 py-2.5 text-sm font-semibold text-white hover:bg-[#7A6114]">
                            {{ __('storefront.submit_review') }}
                        </button>
                    </form>
                @else
                    <p class="text-sm text-[#6B6459]">
                        <a href="{{ route('login') }}" wire:navigate class="text-[#7A6114] hover:underline">{{ __('storefront.login') }}</a>
                        — {{ __('storefront.login_to_review') }}
                    </p>
                @endauth
            </div>
        </div>
    </div>

    {{-- Mobile sticky bottom CTA bar --}}
    <div
        data-product-mobile-sticky-cta
        class="fixed inset-x-0 bottom-0 z-40 flex items-center justify-between gap-2.5 border-t border-[#E0D6C2] bg-white/95 px-3 py-2.5 shadow-[0_-4px_16px_rgba(30,30,30,0.08)] backdrop-blur sm:hidden"
    >
        <div class="min-w-0 shrink-0">
            <div class="text-base font-bold leading-tight text-[#1E1E1E] tabular-nums">৳{{ number_format((float) $product->price) }}</div>
            @if ($product->isInStock())
                <div class="text-[11px] font-medium text-emerald-700">In stock</div>
            @else
                <div class="text-[11px] font-medium text-rose-600">Out of stock</div>
            @endif
        </div>
        <div class="flex min-w-0 flex-1 items-center justify-end gap-2">
            @if ($whatsappProductUrl)
                <a href="{{ $whatsappProductUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="Order or ask on WhatsApp"
                    class="inline-flex h-10 shrink-0 items-center justify-center rounded-full border border-emerald-600/30 bg-emerald-50 px-3 text-xs font-semibold text-emerald-800">
                    WhatsApp
                </a>
            @endif
            <button type="button" wire:click="addToCart"
                @disabled(! $product->isInStock())
                class="h-10 flex-1 truncate rounded-full bg-[#8F7218] px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-[#7A6114] disabled:cursor-not-allowed disabled:opacity-50">
                {{ __('storefront.add_to_cart') }}
            </button>
        </div>
    </div>

    <div
        wire:ignore
        x-data
        x-init="window.sunTrack?.('ViewContent', @js([
            'content_ids' => [(string) $product->id],
            'content_name' => $product->name,
            'content_category' => $product->category?->name,
            'value' => round((float) $product->price, 2),
            'currency' => 'BDT',
            'items' => [[
                'item_id' => (string) $product->id,
                'item_name' => $product->name,
                'price' => (float) $product->price,
                'quantity' => 1,
            ]],
        ]))"
    ></div>
</x-storefront.shell>
