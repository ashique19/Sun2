<x-storefront.shell>
    <div
        wire:ignore
        x-data
        x-init="window.sunTrack?.('Purchase', @js([
            'transaction_id' => (string) $order->order_number,
            'content_ids' => $order->items->pluck('product_id')->filter()->map(fn ($id) => (string) $id)->values()->all(),
            'num_items' => (int) $order->items->sum('quantity'),
            'value' => round((float) $order->total, 2),
            'currency' => 'BDT',
            'items' => $order->items->map(fn ($item) => [
                'item_id' => (string) ($item->product_id ?? $item->id),
                'item_name' => (string) $item->name,
                'price' => (float) $item->price,
                'quantity' => (int) $item->quantity,
            ])->values()->all(),
        ]), @js('order-'.$order->id))"
    ></div>
    <div class="mx-auto max-w-3xl px-4 py-10 text-center">
        <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-emerald-50 text-emerald-600 text-2xl mb-6">&#10003;</div>
        <h1 class="font-serif text-3xl font-semibold mb-2">{{ __('storefront.order_confirmed') }}</h1>
        <p class="text-[#6B6459] mb-1">{{ __('storefront.thank_you', ['name' => $order->name]) }}</p>
        <p class="text-[#6B6459] mb-8">{{ __('storefront.order_placed', ['number' => $order->order_number]) }}</p>
        <p class="text-sm text-[#5C564C] mb-8">
            @auth
                {{ __('storefront.track_order_hint') }}
            @else
                {{ __('storefront.save_order_hint') }}
            @endauth
        </p>

        <div class="rounded-xl border border-[#EFE7D6] bg-white p-6 text-left text-sm space-y-3 mb-8">
            <div class="flex justify-between">
                <span class="text-[#5C564C]">{{ __('storefront.payment') }}</span>
                <span>{{ __('storefront.payment_cod_amount', ['amount' => \App\Support\Bangla::money($order->total)]) }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-[#5C564C]">{{ __('storefront.mobile') }}</span>
                <span>{{ $order->phone }}</span>
            </div>
            <div class="flex justify-between gap-4">
                <span class="text-[#5C564C] shrink-0">{{ __('storefront.address') }}</span>
                <span class="text-right">{{ $order->address }}@if($order->area), {{ $order->area }}@endif, {{ $order->city }}</span>
            </div>
            <div class="border-t border-[#E7DFCF] pt-3 space-y-2">
                @foreach ($order->items as $item)
                    <div class="flex justify-between gap-4">
                        <span class="line-clamp-1">{{ $item->name }} &times; {{ $item->quantity }}</span>
                        <span class="shrink-0">&#2547; {{ \App\Support\Bangla::money($item->line_total) }}</span>
                    </div>
                @endforeach
            </div>
            <div class="border-t border-[#E7DFCF] pt-3 flex justify-between font-semibold">
                <span>{{ __('storefront.total') }}</span>
                <span>&#2547; {{ \App\Support\Bangla::money($order->total) }}</span>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row flex-wrap items-center justify-center gap-3">
            <a href="{{ route('home') }}" wire:navigate
               class="inline-block rounded-full border border-[#E0D6C2] px-8 py-3 text-sm font-semibold text-[#6B6459] hover:bg-[#FAF6EF] transition">
                {{ __('storefront.continue_shopping_btn') }}
            </a>
            @auth
                <a href="{{ route('account.orders.show', $order) }}" wire:navigate
                   class="inline-block rounded-full bg-[#8F7218] px-8 py-3 text-sm font-semibold text-white hover:bg-[#7A6114] transition">
                    {{ __('storefront.track_order_btn') }}
                </a>
                <a href="{{ route('account') }}" wire:navigate
                   class="inline-block rounded-full border border-[#C9A227] px-8 py-3 text-sm font-semibold text-[#7A6114] hover:bg-[#FAF6EF] transition">
                    {{ __('storefront.go_to_dashboard_btn') }}
                </a>
            @endauth
        </div>
    </div>
</x-storefront.shell>
