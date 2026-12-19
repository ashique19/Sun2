@props([
    'openEvent' => 'open-product-image',
    'closeEvent' => 'close-product-image',
    'linkTarget' => '_blank',
    'linkLabel' => 'View product on store',
    'showExternalIcon' => true,
])

<div
    x-data="{
        open: false,
        imageUrl: '',
        imageUrls: [],
        imageIndex: 0,
        productUrl: '',
        productName: '',
        linkLabel: @js($linkLabel),
        linkTarget: @js($linkTarget),
        defaultLinkLabel: @js($linkLabel),
        defaultLinkTarget: @js($linkTarget),
        showExternalIcon: @js((bool) $showExternalIcon),
        touchStartX: 0,
        pushedHistory: false,
        modalHash: '#image-preview',
        fetching: false,
        imageLoading: false,
        show(detail) {
            const data = Array.isArray(detail) ? (detail[0] || {}) : (detail || {});
            const isLoading = Boolean(data.loading);
            const fromList = Array.isArray(data.imageUrls)
                ? data.imageUrls.filter((url) => !! url)
                : [];
            const urls = fromList.length > 0
                ? fromList
                : (data.imageUrl ? [data.imageUrl] : []);
            if (! isLoading && urls.length === 0) {
                this.fetching = false;
                return;
            }
            const prevUrl = this.imageUrl;
            this.imageUrls = urls;
            this.imageIndex = 0;
            this.imageUrl = urls[0] || '';
            this.fetching = isLoading;
            this.imageLoading = ! isLoading && this.imageUrl !== '' && this.imageUrl !== prevUrl;
            this.productUrl = data.productUrl || this.productUrl || '';
            this.productName = data.productName || this.productName || '';
            this.linkLabel = data.linkLabel || this.defaultLinkLabel;
            this.linkTarget = (data.linkTarget !== undefined && data.linkTarget !== null)
                ? data.linkTarget
                : this.defaultLinkTarget;
            this.open = true;
            document.body.classList.add('overflow-hidden');

            if (window.location.hash !== this.modalHash) {
                window.history.pushState(
                    window.history.state,
                    '',
                    window.location.pathname + window.location.search + this.modalHash,
                );
                this.pushedHistory = true;
            }
        },
        hide(fromHistory = false) {
            if (! this.open) {
                return;
            }
            const hadHash = window.location.hash === this.modalHash;
            this.pushedHistory = false;
            this.open = false;
            this.fetching = false;
            this.imageLoading = false;
            this.imageUrl = '';
            this.imageUrls = [];
            this.imageIndex = 0;
            this.productUrl = '';
            this.productName = '';
            this.linkLabel = this.defaultLinkLabel;
            this.linkTarget = this.defaultLinkTarget;
            document.body.classList.remove('overflow-hidden');

            if (! fromHistory && hadHash) {
                window.history.replaceState(
                    window.history.state,
                    '',
                    window.location.pathname + window.location.search,
                );
            }
        },
        currentUrl() {
            return this.imageUrls[this.imageIndex] || this.imageUrl;
        },
        hasMany() {
            return this.imageUrls.length > 1;
        },
        goTo(index) {
            if (! this.hasMany()) {
                return;
            }
            const total = this.imageUrls.length;
            const nextIndex = ((index % total) + total) % total;
            if (nextIndex !== this.imageIndex) {
                this.imageLoading = true;
            }
            this.imageIndex = nextIndex;
            this.imageUrl = this.imageUrls[this.imageIndex];
        },
        next() {
            this.goTo(this.imageIndex + 1);
        },
        prev() {
            this.goTo(this.imageIndex - 1);
        },
        onSwipeEnd(event) {
            if (! this.hasMany()) {
                return;
            }
            const dx = event.changedTouches[0].screenX - this.touchStartX;
            if (Math.abs(dx) < 40) {
                return;
            }
            dx < 0 ? this.next() : this.prev();
        },
    }"
    x-on:{{ $openEvent }}.window="show($event.detail)"
    x-on:{{ $closeEvent }}.window="hide()"
    x-on:popstate.window="if (open && window.location.hash !== modalHash) hide(true)"
    x-on:hashchange.window="if (open && window.location.hash !== modalHash) hide(true)"
    x-on:keydown.escape.window="if (open) hide()"
    x-on:keydown.arrow-left.window="if (open) prev()"
    x-on:keydown.arrow-right.window="if (open) next()"
    x-cloak
>
    <template x-teleport="body">
        <template x-if="open">
            <div
                class="fixed inset-0 z-[200] flex h-dvh w-full flex-col overflow-hidden bg-black/95"
                x-on:click.self="hide()"
                role="dialog"
                aria-modal="true"
                data-product-image-modal
            >
                <div class="flex shrink-0 items-center justify-between gap-3 px-4 pb-2 pt-[max(0.75rem,env(safe-area-inset-top))] text-white sm:px-6">
                    <p class="min-w-0 flex-1 truncate text-sm font-medium sm:text-base" x-text="productName"></p>
                    <button type="button" x-on:click="hide()"
                        class="shrink-0 rounded-full border border-white/30 bg-black/40 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-white/15 sm:text-sm">
                        Close
                    </button>
                </div>

                <div class="h-1 w-full shrink-0 overflow-hidden bg-white/10" x-show="fetching || imageLoading" x-cloak aria-label="Loading image">
                    <div class="h-full w-1/2 animate-pulse rounded-full bg-[#C9A227]" style="animation: product-modal-progress 1.1s ease-in-out infinite;"></div>
                </div>
                <style>
                    @keyframes product-modal-progress {
                        0% { transform: translateX(-100%); }
                        100% { transform: translateX(220%); }
                    }
                </style>

                <div
                    class="relative flex min-h-0 min-w-0 flex-1 items-center justify-center overflow-hidden px-3 py-2 sm:px-8"
                    data-product-image-slider
                    x-on:touchstart="touchStartX = $event.changedTouches[0].screenX"
                    x-on:touchend="onSwipeEnd($event)"
                >
                    <img
                        x-show="currentUrl()"
                        :src="currentUrl()"
                        :alt="productName"
                        x-on:load="imageLoading = false"
                        x-on:error="imageLoading = false"
                        class="block max-h-full max-w-full select-none object-contain transition-opacity duration-150"
                        :class="(fetching || imageLoading) ? 'opacity-70' : 'opacity-100'"
                        draggable="false"
                    >

                    <button
                        type="button"
                        x-show="hasMany()"
                        x-on:click.stop="prev()"
                        class="absolute left-2 top-1/2 -translate-y-1/2 rounded-full border border-white/30 bg-black/55 px-3 py-2 text-lg leading-none text-white hover:bg-white/15 sm:left-4"
                        aria-label="Previous image"
                    >
                        ‹
                    </button>
                    <button
                        type="button"
                        x-show="hasMany()"
                        x-on:click.stop="next()"
                        class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full border border-white/30 bg-black/55 px-3 py-2 text-lg leading-none text-white hover:bg-white/15 sm:right-4"
                        aria-label="Next image"
                    >
                        ›
                    </button>
                </div>

                <div class="shrink-0 px-4 pb-[max(1rem,env(safe-area-inset-bottom))] pt-2 text-center sm:px-6">
                    <div class="mb-2.5 flex flex-col items-center gap-1.5" x-show="hasMany()">
                        <p class="text-xs tabular-nums text-white/70" x-text="(imageIndex + 1) + ' / ' + imageUrls.length"></p>
                        <div class="flex flex-wrap items-center justify-center gap-1.5">
                            <template x-for="(url, i) in imageUrls" :key="url + '-' + i">
                                <button
                                    type="button"
                                    x-on:click.stop="goTo(i)"
                                    class="h-2 w-2 rounded-full transition"
                                    :class="i === imageIndex ? 'bg-white' : 'bg-white/40 hover:bg-white/70'"
                                    :aria-current="i === imageIndex ? 'true' : 'false'"
                                    :aria-label="'Image ' + (i + 1)"
                                ></button>
                            </template>
                        </div>
                    </div>

                    <a
                        x-show="productUrl"
                        :href="productUrl"
                        :target="linkTarget || null"
                        :rel="linkTarget === '_blank' ? 'noopener' : null"
                        data-product-image-details-link
                        class="inline-flex items-center gap-2 rounded-full bg-[#8F7218] px-5 py-2 text-xs font-semibold text-white transition hover:bg-[#7A6114] sm:px-6 sm:py-2.5 sm:text-sm"
                    >
                        <span x-text="linkLabel">{{ $linkLabel }}</span>
                        <span x-show="showExternalIcon && linkTarget === '_blank'" aria-hidden="true">↗</span>
                    </a>
                </div>
            </div>
        </template>
    </template>
</div>
