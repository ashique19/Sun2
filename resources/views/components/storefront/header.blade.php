@props(['query' => ''])

@php
    $cartCount = app(\App\Services\Storefront\CartService::class)->count();
    $wishlistCount = auth()->check()
        ? app(\App\Services\Storefront\WishlistService::class)->count(auth()->id())
        : 0;
@endphp

<header class="border-b border-[#E7DFCF] bg-[#FAF6EF] sticky top-0 z-20 sm:bg-[#FAF6EF]/90 sm:backdrop-blur">
    {{-- Desktop / tablet --}}
    <div class="mx-auto max-w-6xl px-4 py-3 sm:py-4 hidden sm:flex items-center gap-3 sm:gap-4">
        <a href="{{ route('home') }}" wire:navigate class="flex items-center shrink-0 min-w-[9.5rem] sm:min-w-[12rem] md:min-w-[14rem]" aria-label="Sundoritoma">
            <img src="/img/settings/logo.png"
                 alt="Sundoritoma"
                 class="h-14 sm:h-16 md:h-[4.75rem] w-auto max-w-[12rem] sm:max-w-[16rem] md:max-w-[18rem] object-contain object-left mix-blend-multiply"
                 width="288" height="76"
                 decoding="async">
        </a>

        <form action="{{ route('shop') }}" method="get"
            class="relative flex-1 flex justify-center min-w-0 max-w-sm sm:max-w-md"
            x-data="{
                q: @js((string) $query),
                items: [],
                open: false,
                loading: false,
                async fetchSuggestions() {
                    const term = this.q.trim();
                    if (term.length < 2) { this.items = []; this.open = false; return; }
                    this.loading = true;
                    try {
                        const res = await fetch(@js(route('search.suggest')) + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        this.items = Array.isArray(data.items) ? data.items : [];
                        this.open = this.items.length > 0;
                    } catch (e) { this.items = []; this.open = false; }
                    finally { this.loading = false; }
                }
            }"
            @click.outside="open = false"
            @keydown.escape.window="open = false">
            <input type="search" name="q" x-model="q"
                @input.debounce.250ms="fetchSuggestions()"
                @focus="if (items.length) open = true"
                autocomplete="off"
                placeholder="{{ __('storefront.search_placeholder') }}"
                class="w-full max-w-[14rem] sm:max-w-xs md:max-w-sm rounded-full border border-[#E0D6C2] bg-white px-3.5 py-1.5 text-sm focus:border-[#8F7218] focus:outline-none focus:ring-1 focus:ring-[#8F7218]">
            <div x-show="open" x-cloak
                class="absolute left-0 right-0 top-full z-50 mt-1.5 overflow-hidden rounded-xl border border-[#E7DFCF] bg-white shadow-xl">
                <ul class="divide-y divide-[#EFE7D6]">
                    <template x-for="item in items" :key="item.id">
                        <li>
                            <a :href="item.url" class="flex items-center gap-3 px-3 py-2 hover:bg-[#FAF6EF]">
                                <img x-show="item.thumb" :src="item.thumb" alt="" class="h-10 w-10 shrink-0 rounded-lg border border-[#EFE7D6] object-cover bg-[#FAF6EF]">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-medium text-[#1E1E1E]" x-text="item.name"></p>
                                    <p class="truncate text-[11px] text-[#8C8474]" x-text="item.category"></p>
                                </div>
                                <span class="shrink-0 text-xs font-semibold tabular-nums text-[#7A6114]" x-text="item.price"></span>
                            </a>
                        </li>
                    </template>
                </ul>
                <button type="submit" class="block w-full border-t border-[#EFE7D6] bg-[#FAF6EF]/60 px-3 py-2 text-center text-xs font-semibold text-[#7A6114] hover:bg-[#FAF6EF]">
                    View all results →
                </button>
            </div>
        </form>

        <div class="flex items-center gap-2 sm:gap-3 text-[#1E1E1E] shrink-0 ml-auto">
            <a href="{{ route('home') }}#collection" wire:navigate
                class="text-sm text-[#6B6459] hover:text-[#7A6114] transition hidden md:inline">
                {{ __('storefront.categories') }}
            </a>
            @if (auth()->user()?->canAccessAdmin())
                <a href="{{ route('admin.dashboard') }}" wire:navigate
                    class="text-sm font-medium text-[#7A6114] hover:underline">
                    {{ __('storefront.admin') }}
                </a>
            @endif
            @if (auth()->user()?->isReseller())
                <a href="{{ route('reseller.dashboard') }}" wire:navigate
                    class="text-sm font-medium text-[#7A6114] hover:underline">
                    Reseller Portal
                </a>
            @endif
            @auth
                <a href="{{ route('account.wishlist') }}" wire:navigate class="relative inline-flex hover:text-[#7A6114] transition" title="{{ __('storefront.wishlist') }}" aria-label="{{ __('storefront.wishlist') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" d="M12 20s-7-4.35-7-9.2A3.8 3.8 0 0 1 12 7.5a3.8 3.8 0 0 1 7 3.3C19 15.65 12 20 12 20Z"/>
                    </svg>
                    @if ($wishlistCount > 0)
                        <span class="absolute -top-2 -right-2 min-w-[1.1rem] h-[1.1rem] rounded-full bg-[#8F7218] text-white text-[10px] font-semibold flex items-center justify-center px-1">
                            {{ $wishlistCount > 99 ? '99+' : $wishlistCount }}
                        </span>
                    @endif
                </a>
                <a href="{{ route('account') }}" wire:navigate
                    class="text-sm text-[#6B6459] hover:text-[#7A6114] transition max-w-[8rem] truncate"
                    title="{{ auth()->user()->name }}">
                    {{ auth()->user()->name }}
                </a>
                <a href="{{ route('account.orders') }}" wire:navigate
                    class="text-sm text-[#6B6459] hover:text-[#7A6114] transition hidden md:inline"
                    title="{{ __('storefront.orders') }}">
                    {{ __('storefront.orders') }}
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="text-sm text-[#6B6459] hover:text-[#7A6114] transition">{{ __('storefront.logout') }}</button>
                </form>
            @else
                <a href="{{ route('login') }}" wire:navigate class="text-sm text-[#6B6459] hover:text-[#7A6114] transition">{{ __('storefront.login') }}</a>
                <a href="{{ route('register') }}" wire:navigate
                    class="rounded-full border border-[#C9A227] px-3 py-1 text-xs font-medium text-[#7A6114] hover:bg-[#FAF6EF] transition">
                    {{ __('storefront.sign_up') }}
                </a>
            @endauth

            <a href="{{ route('cart') }}" wire:navigate class="relative hover:text-[#7A6114] transition" title="{{ __('storefront.cart') }}" aria-label="{{ __('storefront.cart') }}">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" d="M3 5h2l1.2 9.2a2 2 0 0 0 2 1.8h8.4a2 2 0 0 0 2-1.7L20 8H7"/>
                    <circle cx="10" cy="20" r="1.25" fill="currentColor"/>
                    <circle cx="17" cy="20" r="1.25" fill="currentColor"/>
                </svg>
                @if ($cartCount > 0)
                    <span class="absolute -top-2 -right-2 min-w-[1.1rem] h-[1.1rem] rounded-full bg-[#8F7218] text-white text-[10px] font-semibold flex items-center justify-center px-1">
                        {{ $cartCount > 99 ? '99+' : $cartCount }}
                    </span>
                @endif
            </a>
        </div>
    </div>

    {{-- Small screen bar --}}
    <div
        class="mx-auto max-w-6xl px-3 py-2 space-y-0 sm:hidden"
        x-data="{ searchOpen: {{ filled($query) ? 'true' : 'false' }} }"
    >
        <div class="flex items-center gap-2">
            <a href="{{ route('home') }}" wire:navigate class="flex min-w-0 flex-1 items-center" aria-label="Sundoritoma">
                <img src="/img/settings/logo.png"
                     alt="Sundoritoma"
                     class="h-12 w-auto max-w-[9.25rem] object-contain object-left mix-blend-multiply min-[390px]:h-14 min-[390px]:max-w-[10.75rem]"
                     width="192" height="56"
                     decoding="async">
            </a>

            <div class="flex shrink-0 items-center gap-1.5 text-[#1E1E1E]">
                <button
                    type="button"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center text-[#1E1E1E] hover:text-[#7A6114]"
                    title="{{ __('storefront.search') }}"
                    aria-label="{{ __('storefront.search') }}"
                    :aria-expanded="searchOpen.toString()"
                    @click="searchOpen = !searchOpen; if (searchOpen) $nextTick(() => $refs.mobileSearch?.focus())"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="11" cy="11" r="6.25" stroke="currentColor" stroke-width="1.75"/>
                        <path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="m16.5 16.5 3 3"/>
                    </svg>
                </button>

                <a href="{{ route('account.wishlist') }}" wire:navigate
                    class="relative inline-flex h-9 w-9 shrink-0 items-center justify-center text-[#1E1E1E] hover:text-[#7A6114]"
                    title="{{ __('storefront.save') }}"
                    aria-label="{{ __('storefront.save') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" d="M12 20s-7-4.35-7-9.2A3.8 3.8 0 0 1 12 7.5a3.8 3.8 0 0 1 7 3.3C19 15.65 12 20 12 20Z"/>
                    </svg>
                    @if ($wishlistCount > 0)
                        <span class="absolute top-0.5 right-0.5 min-w-[1.1rem] h-[1.1rem] rounded-full bg-[#8F7218] text-white text-[10px] font-semibold flex items-center justify-center px-1">
                            {{ $wishlistCount > 99 ? '99+' : $wishlistCount }}
                        </span>
                    @endif
                </a>

                <a href="{{ route('cart') }}" wire:navigate class="relative inline-flex h-9 w-9 shrink-0 items-center justify-center text-[#1E1E1E] hover:text-[#7A6114]" title="{{ __('storefront.cart') }}" aria-label="{{ __('storefront.cart') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" d="M3 5h2l1.2 9.2a2 2 0 0 0 2 1.8h8.4a2 2 0 0 0 2-1.7L20 8H7"/>
                        <circle cx="10" cy="20" r="1.25" fill="currentColor"/>
                        <circle cx="17" cy="20" r="1.25" fill="currentColor"/>
                    </svg>
                    @if ($cartCount > 0)
                        <span class="absolute top-0.5 right-0.5 min-w-[1.1rem] h-[1.1rem] rounded-full bg-[#8F7218] text-white text-[10px] font-semibold flex items-center justify-center px-1">
                            {{ $cartCount > 99 ? '99+' : $cartCount }}
                        </span>
                    @endif
                </a>

                <label for="mobile-nav-toggle"
                    class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-full border border-[#E0D6C2] bg-white text-[#1E1E1E]"
                    aria-label="{{ __('storefront.menu') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <rect x="4" y="6" width="16" height="2" rx="1"/>
                        <rect x="4" y="11" width="16" height="2" rx="1"/>
                        <rect x="4" y="16" width="16" height="2" rx="1"/>
                    </svg>
                </label>
            </div>
        </div>

        <form
            action="{{ route('shop') }}"
            method="get"
            class="relative w-full"
            x-show="searchOpen"
            x-cloak
            x-transition.opacity.duration.150ms
            x-data="{
                q: @js((string) $query),
                items: [],
                open: false,
                async fetchSuggestions() {
                    const term = this.q.trim();
                    if (term.length < 2) { this.items = []; this.open = false; return; }
                    try {
                        const res = await fetch(@js(route('search.suggest')) + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        this.items = Array.isArray(data.items) ? data.items : [];
                        this.open = this.items.length > 0;
                    } catch (e) { this.items = []; this.open = false; }
                }
            }"
            @click.outside="open = false"
            @keydown.escape.window="open = false"
        >
            <input
                type="search"
                name="q"
                x-model="q"
                @input.debounce.250ms="fetchSuggestions()"
                @focus="if (items.length) open = true"
                autocomplete="off"
                x-ref="mobileSearch"
                placeholder="{{ __('storefront.search_placeholder') }}"
                class="w-full rounded-full border border-[#E0D6C2] bg-white px-3.5 py-1 text-sm leading-tight focus:border-[#8F7218] focus:outline-none focus:ring-1 focus:ring-[#8F7218]"
            >
            <div x-show="open" x-cloak
                class="absolute left-0 right-0 top-full z-50 mt-1.5 overflow-hidden rounded-xl border border-[#E7DFCF] bg-white shadow-xl">
                <ul class="divide-y divide-[#EFE7D6]">
                    <template x-for="item in items" :key="'m-' + item.id">
                        <li>
                            <a :href="item.url" class="flex items-center gap-2.5 px-3 py-2 hover:bg-[#FAF6EF]">
                                <img x-show="item.thumb" :src="item.thumb" alt="" class="h-9 w-9 shrink-0 rounded-lg border border-[#EFE7D6] object-cover bg-[#FAF6EF]">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-medium text-[#1E1E1E]" x-text="item.name"></p>
                                    <p class="truncate text-[11px] text-[#8C8474]" x-text="item.category"></p>
                                </div>
                                <span class="shrink-0 text-xs font-semibold tabular-nums text-[#7A6114]" x-text="item.price"></span>
                            </a>
                        </li>
                    </template>
                </ul>
                <button type="submit" class="block w-full border-t border-[#EFE7D6] bg-[#FAF6EF]/60 px-3 py-2 text-center text-xs font-semibold text-[#7A6114]">
                    View all results →
                </button>
            </div>
        </form>
    </div>
</header>

{{-- Outside <header> so position:fixed is viewport-relative; available to guests + auth --}}
<input type="checkbox" id="mobile-nav-toggle" class="mobile-nav-toggle" autocomplete="off">

<div class="mobile-nav-drawer sm:hidden" role="dialog" aria-modal="true" aria-label="{{ __('storefront.menu') }}">
    <label for="mobile-nav-toggle" class="mobile-nav-drawer__backdrop" aria-label="{{ __('storefront.close_menu') }}"></label>

    <aside class="mobile-nav-drawer__panel">
        <div class="flex items-center justify-between gap-3 border-b border-[#E7DFCF] px-4 py-4">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-wide text-[#5C564C]">{{ __('storefront.menu') }}</p>
                <p class="truncate font-medium text-[#1E1E1E]">
                    @auth{{ auth()->user()->name }}@else Sundoritoma @endauth
                </p>
            </div>
            <label for="mobile-nav-toggle"
                class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full border border-[#E0D6C2] bg-[#FAF6EF] text-[#1E1E1E]"
                aria-label="{{ __('storefront.close_menu') }}">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/>
                </svg>
            </label>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-3 text-sm">
            <p class="px-4 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-[#5C564C]">{{ __('storefront.shop') }}</p>
            <a href="{{ route('home') }}" wire:navigate
                onclick="document.getElementById('mobile-nav-toggle').checked = false"
                class="block rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF] {{ request()->routeIs('home') ? 'bg-[#FAF6EF] font-semibold text-[#7A6114]' : '' }}">
                {{ __('storefront.home') }}
            </a>
            <a href="{{ route('home') }}#collection" wire:navigate
                onclick="document.getElementById('mobile-nav-toggle').checked = false"
                class="block rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF]">
                {{ __('storefront.categories') }}
            </a>
            <a href="{{ route('shop') }}" wire:navigate
                onclick="document.getElementById('mobile-nav-toggle').checked = false"
                class="block rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF] {{ request()->routeIs('shop') ? 'bg-[#FAF6EF] font-semibold text-[#7A6114]' : '' }}">
                {{ __('storefront.shop_all') }}
            </a>
            <a href="{{ route('cart') }}" wire:navigate
                onclick="document.getElementById('mobile-nav-toggle').checked = false"
                class="flex items-center justify-between rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF] {{ request()->routeIs('cart') ? 'bg-[#FAF6EF] font-semibold text-[#7A6114]' : '' }}">
                <span>{{ __('storefront.cart') }}</span>
                @if ($cartCount > 0)
                    <span class="rounded-full bg-[#8F7218] px-2 py-0.5 text-[10px] font-semibold text-white">{{ $cartCount > 99 ? '99+' : $cartCount }}</span>
                @endif
            </a>
            <a href="{{ config('seo.whatsapp_url') }}" target="_blank" rel="noopener noreferrer"
                class="block rounded-xl px-4 py-3.5 font-semibold text-[#7A6114] hover:bg-[#FAF6EF]">
                {{ __('storefront.whatsapp') }} — {{ config('seo.whatsapp_display') }}
            </a>

            <p class="px-4 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wide text-[#5C564C]">{{ __('storefront.account_section') }}</p>
            @if (auth()->user()?->canAccessAdmin())
                <a href="{{ route('admin.dashboard') }}" wire:navigate
                    onclick="document.getElementById('mobile-nav-toggle').checked = false"
                    class="mb-2 block rounded-xl bg-[#8F7218] px-4 py-3.5 font-semibold text-white">
                    {{ __('storefront.admin_panel') }}
                </a>
            @endif
            @if (auth()->user()?->isReseller())
                <a href="{{ route('reseller.dashboard') }}" wire:navigate
                    onclick="document.getElementById('mobile-nav-toggle').checked = false"
                    class="mb-2 block rounded-xl bg-[#1E1E1E] px-4 py-3.5 font-semibold text-white">
                    Reseller Portal
                </a>
            @endif

            @auth
                <a href="{{ route('account') }}" wire:navigate
                    onclick="document.getElementById('mobile-nav-toggle').checked = false"
                    class="block rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF] {{ request()->routeIs('account') ? 'bg-[#FAF6EF] font-semibold text-[#7A6114]' : '' }}">
                    {{ __('storefront.overview') }}
                </a>
                <a href="{{ route('account.profile') }}" wire:navigate
                    onclick="document.getElementById('mobile-nav-toggle').checked = false"
                    class="block rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF] {{ request()->routeIs('account.profile') ? 'bg-[#FAF6EF] font-semibold text-[#7A6114]' : '' }}">
                    {{ __('storefront.profile') }}
                </a>
                <a href="{{ route('account.orders') }}" wire:navigate
                    onclick="document.getElementById('mobile-nav-toggle').checked = false"
                    class="block rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF] {{ request()->routeIs('account.orders*') ? 'bg-[#FAF6EF] font-semibold text-[#7A6114]' : '' }}">
                    {{ __('storefront.orders') }}
                </a>
                <a href="{{ route('account.wishlist') }}" wire:navigate
                    onclick="document.getElementById('mobile-nav-toggle').checked = false"
                    class="flex items-center justify-between rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF] {{ request()->routeIs('account.wishlist') ? 'bg-[#FAF6EF] font-semibold text-[#7A6114]' : '' }}">
                    <span>{{ __('storefront.wishlist') }}</span>
                    @if ($wishlistCount > 0)
                        <span class="rounded-full bg-[#8F7218] px-2 py-0.5 text-[10px] font-semibold text-white">{{ $wishlistCount > 99 ? '99+' : $wishlistCount }}</span>
                    @endif
                </a>
                <a href="{{ route('account.password') }}" wire:navigate
                    onclick="document.getElementById('mobile-nav-toggle').checked = false"
                    class="block rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF] {{ request()->routeIs('account.password') ? 'bg-[#FAF6EF] font-semibold text-[#7A6114]' : '' }}">
                    {{ __('storefront.change_password') }}
                </a>
            @else
                <a href="{{ route('login') }}" wire:navigate
                    onclick="document.getElementById('mobile-nav-toggle').checked = false"
                    class="block rounded-xl px-4 py-3.5 text-[#1E1E1E] hover:bg-[#FAF6EF]">
                    {{ __('storefront.login') }}
                </a>
                <a href="{{ route('register') }}" wire:navigate
                    onclick="document.getElementById('mobile-nav-toggle').checked = false"
                    class="block rounded-xl px-4 py-3.5 font-semibold text-[#7A6114] hover:bg-[#FAF6EF]">
                    {{ __('storefront.sign_up') }}
                </a>
            @endauth
        </nav>

        @auth
            <div class="border-t border-[#E7DFCF] p-3">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                        class="w-full rounded-xl border border-rose-200 bg-white px-4 py-3.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">
                        {{ __('storefront.logout') }}
                    </button>
                </form>
            </div>
        @endauth
    </aside>
</div>
