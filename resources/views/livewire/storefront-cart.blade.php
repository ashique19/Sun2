<x-storefront.shell>
    <div class="mx-auto max-w-6xl px-4 py-8">
        @if ($lines->isEmpty())
            <a href="{{ route('home') }}" wire:navigate
                class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-[#7A6114] hover:underline">
                <span aria-hidden="true">&larr;</span>
                {{ __('storefront.view_product_list') }}
            </a>
            <h1 class="font-serif text-3xl font-semibold mb-8">{{ __('storefront.shopping_cart') }}</h1>

            <div class="rounded-xl border border-dashed border-[#D8CDB6] p-10 text-center">
                <p class="text-[#6B6459] mb-4">{{ __('storefront.cart_empty') }}</p>
                <a href="{{ route('home') }}" wire:navigate
                   class="inline-block rounded-full bg-[#8F7218] px-8 py-3 text-sm font-semibold text-white hover:bg-[#7A6114] transition">
                    {{ __('storefront.view_product_list') }}
                </a>
            </div>
        @else
            <a href="{{ route('shop') }}" wire:navigate
                class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-[#7A6114] hover:underline">
                <span aria-hidden="true">&larr;</span>
                {{ __('storefront.buy_more_products') }}
            </a>
            <h1 class="font-serif text-3xl font-semibold mb-8">{{ __('storefront.shopping_cart') }}</h1>

            <div class="grid lg:grid-cols-3 gap-8">
                <div class="lg:col-span-2 space-y-4">
                    @foreach ($lines as $line)
                        @php $product = $line['product']; @endphp
                        <div class="flex gap-4 rounded-xl border border-[#EFE7D6] bg-white p-4" wire:key="cart-line-{{ $product->id }}">
                            @if ($image = \App\Support\StorefrontAssets::url($product->primaryImagePath()))
                                <img src="{{ $image }}" alt="" class="w-20 h-20 rounded-lg object-cover bg-[#F1EADB] shrink-0">
                            @endif
                            <div class="flex-1 min-w-0">
                                <a href="{{ route('product.show', $product) }}" wire:navigate class="font-medium hover:text-[#7A6114] line-clamp-2">{{ $product->name }}</a>
                                <div class="mt-1">
                                    <x-storefront.product-price :product="$product" size="sm" />
                                </div>
                                <div class="mt-3 flex flex-wrap items-center gap-3">
                                    <div class="inline-flex items-center overflow-hidden rounded-full border border-[#E0D6C2] bg-[#FAF6EF]">
                                        <button type="button"
                                            wire:click="updateQuantity({{ $product->id }}, {{ max(1, $line['quantity'] - 1) }})"
                                            @disabled($line['quantity'] <= 1)
                                            aria-label="Decrease quantity"
                                            class="px-3 py-1 text-sm font-semibold text-[#1E1E1E] hover:bg-[#F1EADB] disabled:opacity-40">−</button>
                                        <span class="min-w-[2rem] text-center text-sm font-medium tabular-nums">{{ $line['quantity'] }}</span>
                                        <button type="button"
                                            wire:click="updateQuantity({{ $product->id }}, {{ $line['quantity'] + 1 }})"
                                            aria-label="Increase quantity"
                                            class="px-3 py-1 text-sm font-semibold text-[#1E1E1E] hover:bg-[#F1EADB]">+</button>
                                    </div>
                                    <button type="button" wire:click="remove({{ $product->id }})" class="text-sm text-rose-600 hover:underline">{{ __('storefront.remove') }}</button>
                                </div>
                            </div>
                            <div class="text-right font-semibold shrink-0">
                                &#2547; {{ \App\Support\Bangla::money($line['line_total']) }}
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="rounded-xl border border-[#EFE7D6] bg-white p-6 h-fit">
                    <h2 class="font-semibold mb-4">{{ __('storefront.order_summary') }}</h2>
                    <div class="flex justify-between text-sm mb-2">
                        <span class="text-[#6B6459]">{{ __('storefront.subtotal') }}</span>
                        <span>&#2547; {{ \App\Support\Bangla::money($subtotal) }}</span>
                    </div>
                    <p class="text-xs text-[#5C564C] mb-4">{{ __('storefront.delivery_discounts_checkout') }}</p>
                    <div class="border-t border-[#E7DFCF] pt-4 flex justify-between font-semibold text-lg mb-6">
                        <span>{{ __('storefront.estimated') }}</span>
                        <span>&#2547; {{ \App\Support\Bangla::money($subtotal) }}</span>
                    </div>
                    <a href="{{ route('checkout') }}" wire:navigate
                        class="block w-full text-center rounded-full bg-[#8F7218] px-8 py-3 text-sm font-semibold text-white hover:bg-[#7A6114] transition">
                        {{ __('storefront.proceed_checkout') }}
                    </a>
                    <a href="{{ route('shop') }}" wire:navigate
                        class="mt-3 block w-full text-center rounded-full border border-[#E0D6C2] bg-white px-8 py-3 text-sm font-semibold text-[#6B6459] hover:border-[#C9A227] hover:text-[#7A6114] transition">
                        {{ __('storefront.buy_more_products') }}
                    </a>
                </div>
            </div>
        @endif
    </div>
</x-storefront.shell>
