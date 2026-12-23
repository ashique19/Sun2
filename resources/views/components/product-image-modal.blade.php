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
        actionLabel: '',
        actionEvent: '',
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
        progress: 0,
        activeXhr: null,
        blobUrl: null,
        displayUrl: '',
        init() {
            window.addEventListener('popstate', (event) => {
                if (this.open && window.location.hash !== this.modalHash) {
                    event.stopImmediatePropagation();
                    this.hide(true);
                }
            }, true);
        },
        abortXhr() {
            if (this.activeXhr) {
                try { this.activeXhr.abort(); } catch (e) {}
                this.activeXhr = null;
            }
        },
        revokeBlob() {
            if (this.blobUrl) {
                try { URL.revokeObjectURL(this.blobUrl); } catch (e) {}
                this.blobUrl = null;
            }
        },
        loadSlideImage(url, basePercent = 0) {
            this.abortXhr();
            if (! url) {
                this.imageLoading = false;
                this.progress = 100;
                return;
            }
            this.imageLoading = true;
            this.progress = basePercent;
            const xhr = new XMLHttpRequest();
            this.activeXhr = xhr;
            xhr.open('GET', url, true);
            xhr.responseType = 'blob';
            xhr.onprogress = (e) => {
                if (this.activeXhr !== xhr) return;
                if (e.lengthComputable && e.total > 0) {
                    const pct = Math.round(basePercent + (e.loaded / e.total) * (100 - basePercent));
                    this.progress = Math.min(99, Math.max(this.progress, pct));
                }
            };
            xhr.onload = () => {
                if (this.activeXhr !== xhr) return;
                this.activeXhr = null;
                if (xhr.status >= 200 && xhr.status < 300 && xhr.response) {
                    this.revokeBlob();
                    this.blobUrl = URL.createObjectURL(xhr.response);
                    this.displayUrl = this.blobUrl;
                    this.progress = 100;
                    setTimeout(() => {
                        if (! this.fetching && ! this.activeXhr) {
                            this.imageLoading = false;
                        }
                    }, 120);
                } else {
                    this.displayUrl = url;
                    this.imageLoading = false;
                    this.progress = 100;
                }
            };
            xhr.onerror = () => {
                if (this.activeXhr !== xhr) return;
                this.activeXhr = null;
                this.displayUrl = url;
                this.imageLoading = false;
                this.progress = 100;
            };
            try {
                xhr.send();
            } catch (e) {
                this.activeXhr = null;
                this.displayUrl = url;
                this.imageLoading = false;
                this.progress = 100;
            }
        },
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
                this.imageLoading = false;
                return;
            }
            const prevUrl = this.imageUrl;
            this.imageUrls = urls;
            const requestedIdx = Number(data.imageIndex || 0);
            this.imageIndex = Number.isFinite(requestedIdx)
                ? Math.min(Math.max(0, requestedIdx), Math.max(0, urls.length - 1))
                : 0;
            this.imageUrl = urls[this.imageIndex] || '';
            this.fetching = isLoading;
            this.productUrl = data.productUrl || '';
            this.productName = data.productName || this.productName || '';
            this.linkLabel = data.linkLabel || this.defaultLinkLabel;
            this.linkTarget = (data.linkTarget !== undefined && data.linkTarget !== null)
                ? data.linkTarget
                : this.defaultLinkTarget;
            this.actionLabel = data.actionLabel || '';
            this.actionEvent = data.actionEvent || '';
            this.open = true;
            document.body.classList.add('overflow-hidden');

            if (isLoading) {
                this.abortXhr();
                this.revokeBlob();
                this.displayUrl = this.imageUrl;
                this.imageLoading = false;
                this.progress = 15;
            } else if (this.imageUrl && this.imageUrl !== prevUrl) {
                this.loadSlideImage(this.imageUrl, 25);
            } else {
                this.displayUrl = this.imageUrl;
                this.imageLoading = false;
                this.progress = 100;
            }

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
            this.abortXhr();
            this.revokeBlob();
            this.pushedHistory = false;
            this.open = false;
            this.fetching = false;
            this.imageLoading = false;
            this.progress = 0;
            this.imageUrl = '';
            this.displayUrl = '';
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
            return this.displayUrl || this.imageUrls[this.imageIndex] || this.imageUrl;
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
            this.imageIndex = nextIndex;
            this.imageUrl = this.imageUrls[this.imageIndex];
            this.loadSlideImage(this.imageUrl, 0);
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

                <div
                    class="relative flex min-h-0 min-w-0 flex-1 items-center justify-center overflow-hidden px-3 py-2 sm:px-8"
                    data-product-image-slider
                    x-on:touchstart="touchStartX = $event.changedTouches[0].screenX"
                    x-on:touchend="onSwipeEnd($event)"
                >
                    <div class="pointer-events-none absolute inset-x-0 top-1 z-10 flex items-center gap-2 px-4 sm:px-6" x-show="fetching || imageLoading" x-cloak aria-label="Loading progress">
                        <div class="h-1 flex-1 overflow-hidden rounded-full bg-white/15">
                            <div class="h-full rounded-full bg-[#C9A227] transition-all duration-150" :style="'width: ' + progress + '%'"></div>
                        </div>
                        <span class="w-9 shrink-0 text-center text-[11px] font-semibold tabular-nums text-[#C9A227]" x-text="progress + '%'"></span>
                        <div class="h-1 flex-1 overflow-hidden rounded-full bg-white/15">
                            <div class="ml-auto h-full rounded-full bg-[#C9A227] transition-all duration-150" :style="'width: ' + progress + '%'"></div>
                        </div>
                    </div>

                    <img
                        x-show="currentUrl()"
                        :src="currentUrl()"
                        :alt="productName"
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

                    <button
                        type="button"
                        x-show="actionLabel && actionEvent"
                        x-on:click.stop="const ev = actionEvent; hide(); window.dispatchEvent(new CustomEvent(ev));"
                        class="inline-flex items-center gap-2 rounded-full bg-[#8F7218] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#7A6114]"
                    >
                        <span x-text="actionLabel"></span>
                    </button>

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
