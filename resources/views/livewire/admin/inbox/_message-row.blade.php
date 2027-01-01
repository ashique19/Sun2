                        @php
                            $isOutbound = $messageRow->direction === 'outbound';
                            $quickReplyMatch = $quickReplyMatches[$messageRow->id] ?? null;
                            $highlightPricedImage = ! empty($pricedImageHints[$messageRow->id]);
                        @endphp
                        <div
                            wire:key="inbox-msg-{{ $messageRow->id }}"
                            id="inbox-msg-{{ $messageRow->id }}"
                            data-inbox-msg
                            data-inbox-msg-id="{{ $messageRow->id }}"
                            data-inbox-swipe-reply
                            @if ($isOutbound) data-inbox-msg-outbound @endif
                            @class([
                            'relative flex w-full target:[&>div]:ring-2 target:[&>div]:ring-[#C9A227] target:[&>div]:ring-offset-2',
                            'justify-end' => $isOutbound,
                            'justify-start' => ! $isOutbound,
                        ])>
                            <span data-inbox-swipe-reply-icon aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5">
                                    <path fill-rule="evenodd" d="M7.793 2.232a.75.75 0 0 1-.025 1.06L3.622 7.25h10.003a5.375 5.375 0 0 1 0 10.75H10.75a.75.75 0 0 1 0-1.5h2.875a3.875 3.875 0 0 0 0-7.75H3.622l4.146 3.957a.75.75 0 0 1-1.036 1.085l-5.5-5.25a.75.75 0 0 1 0-1.085l5.5-5.25a.75.75 0 0 1 1.06.025Z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <div
                                wire:key="inbox-msg-bubble-{{ $messageRow->id }}"
                                data-inbox-msg-bubble
                                x-data="{
                                    menu: false,
                                    copied: false,
                                    longPressTimer: null,
                                    touchStartX: 0,
                                    touchStartY: 0,
                                    selectedText: '',
                                    rememberSelection() {
                                        const sel = window.getSelection();
                                        if (! sel || sel.rangeCount === 0) {
                                            return;
                                        }
                                        const text = (sel.toString() || '').trim();
                                        if (text === '') {
                                            return;
                                        }
                                        const anchor = sel.anchorNode;
                                        if (anchor && this.$el.contains(anchor)) {
                                            this.selectedText = text;
                                        }
                                    },
                                    selectionForMap() {
                                        const sel = window.getSelection();
                                        if (sel && ! sel.isCollapsed && sel.anchorNode && this.$el.contains(sel.anchorNode)) {
                                            const live = (sel.toString() || '').trim();
                                            if (live !== '') {
                                                this.selectedText = live;

                                                return live;
                                            }
                                        }

                                        return this.selectedText || '';
                                    },
                                    copyText() {
                                        const toCopy = this.selectionForMap() || (this.$el.querySelector('.inbox-msg-body')?.innerText || '').trim();
                                        if (! toCopy) {
                                            return;
                                        }
                                        const done = () => {
                                            this.copied = true;
                                            setTimeout(() => {
                                                this.copied = false;
                                                this.closeMenu();
                                                $wire.closeMessageMapMenu();
                                            }, 700);
                                        };
                                        if (navigator.clipboard && navigator.clipboard.writeText) {
                                            navigator.clipboard.writeText(toCopy).then(done).catch(() => {
                                                this.fallbackCopy(toCopy);
                                                done();
                                            });
                                        } else {
                                            this.fallbackCopy(toCopy);
                                            done();
                                        }
                                    },
                                    fallbackCopy(text) {
                                        const ta = document.createElement('textarea');
                                        ta.value = text;
                                        ta.style.position = 'fixed';
                                        ta.style.opacity = '0';
                                        document.body.appendChild(ta);
                                        ta.select();
                                        try {
                                            document.execCommand('copy');
                                        } catch (e) {}
                                        document.body.removeChild(ta);
                                    },
                                    openMenu() {
                                        if (! this.orderMapEnabled) {
                                            return;
                                        }
                                        this.cancelLongPress();
                                        this.menu = true;
                                        $wire.openMessageMapMenu({{ $messageRow->id }}, this.selectionForMap());
                                    },
                                    closeMenu() { this.menu = false; },
                                    startLongPress(event) {
                                        if (! this.orderMapEnabled) {
                                            return;
                                        }
                                        this.cancelLongPress();
                                        const touch = event.changedTouches?.[0] || event.touches?.[0];
                                        this.touchStartX = touch?.clientX ?? 0;
                                        this.touchStartY = touch?.clientY ?? 0;
                                        this.longPressTimer = setTimeout(() => this.openMenu(), 450);
                                    },
                                    cancelLongPress() {
                                        if (this.longPressTimer) {
                                            clearTimeout(this.longPressTimer);
                                            this.longPressTimer = null;
                                        }
                                    },
                                    onTouchMove(event) {
                                        const touch = event.touches?.[0];
                                        if (! touch || ! this.longPressTimer) {
                                            return;
                                        }
                                        const dx = Math.abs(touch.clientX - this.touchStartX);
                                        const dy = Math.abs(touch.clientY - this.touchStartY);
                                        if (dx > 10 || dy > 10) {
                                            this.cancelLongPress();
                                        }
                                    },
                                    orderMapEnabled: @js($isOutbound || ! $messageRow->isImageAttachment()),
                                    mapMenuOpen() {
                                        if (! this.orderMapEnabled) {
                                            return false;
                                        }
                                        const mappingId = Number($wire.mappingMessageId);
                                        const field = $wire.mappingField;
                                        return this.menu
                                            || (mappingId === {{ $messageRow->id }} && (field === null || field === '' || field === undefined));
                                    },
                                }"
                                @mouseup="rememberSelection()"
                                @keyup="rememberSelection()"
                                @contextmenu.prevent="openMenu()"
                                @touchstart.passive="startLongPress($event)"
                                @touchend.passive="cancelLongPress()"
                                @touchmove.passive="onTouchMove($event)"
                                @click.outside="
                                    closeMenu();
                                    if (
                                        Number($wire.mappingMessageId) === {{ $messageRow->id }}
                                        && ! $wire.mappingField
                                    ) {
                                        $wire.closeMessageMapMenu();
                                    }
                                "
                                @class([
                                    'group relative max-w-[82%] px-3 py-2 text-sm shadow-sm sm:max-w-[70%]',
                                    'rounded-2xl rounded-br-md bg-[#C9A227] text-white' => $isOutbound,
                                    'rounded-2xl rounded-bl-md bg-white text-[#1E1E1E]' => ! $isOutbound,
                                    'ring-1 ring-[#EBE3D4]' => ! $isOutbound && ! $quickReplyMatch,
                                    'ring-2 ring-emerald-600' => ! $isOutbound && $quickReplyMatch,
                                ])
                                :class="{ 'is-inbox-map-open': mapMenuOpen() }"
                                @if (! $isOutbound && $quickReplyMatch)
                                    data-inbox-quick-reply-match="{{ $quickReplyMatch['id'] }}"
                                    data-inbox-quick-reply-via="{{ $quickReplyMatch['via'] }}"
                                    @if ($quickReplyMatch['tagged']) data-inbox-quick-reply-tagged="1" @endif
                                @endif>
                                @if ($messageRow->replyTo || $messageRow->unresolvedReplyToMid())
                                    <a
                                        @if ($messageRow->replyTo)
                                            href="#inbox-msg-{{ $messageRow->replyTo->id }}"
                                            data-inbox-quote-target="{{ $messageRow->replyTo->id }}"
                                        @endif
                                        @class([
                                            'mb-2 flex w-full items-center gap-2 rounded-xl px-2 py-1 text-left text-[11px] no-underline',
                                            'bg-black/10 text-white/90' => $isOutbound,
                                            'border border-[#E7DFCF] bg-[#FAF6EF] text-[#6B6459]' => ! $isOutbound,
                                        ])>
                                        @if ($messageRow->replyTo?->isImageAttachment())
                                            <img
                                                src="{{ $messageRow->replyTo->staffMediaUrl() }}"
                                                alt=""
                                                class="h-10 w-10 shrink-0 rounded-lg object-cover cursor-zoom-in transition hover:opacity-90"
                                                style="cursor: zoom-in;"
                                                data-inbox-zoom-url="{{ $messageRow->replyTo->staffMediaUrl() }}"
                                                data-inbox-zoom-message-id="{{ $messageRow->replyTo->id }}"
                                                data-inbox-no-swipe
                                                @click.stop.prevent="$dispatch('inbox-zoom-image', { url: @js($messageRow->replyTo->staffMediaUrl()), messageId: {{ $messageRow->replyTo->id }} })"
                                                loading="lazy">
                                        @elseif ($messageRow->replyTo?->isVideoAttachment())
                                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-black/40 text-white" aria-hidden="true">▶</span>
                                        @elseif ($messageRow->replyTo?->isAudioAttachment())
                                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-black/20 text-[13px]" aria-hidden="true">♪</span>
                                        @endif
                                        <span class="min-w-0 flex-1">
                                            <span class="font-semibold">Replying to</span>
                                            <span class="inbox-msg-body block truncate">{{ $messageRow->replyTo?->previewText() ?? 'Previous message' }}</span>
                                        </span>
                                    </a>
                                @endif

                                @if (filled($messageRow->body))
                                    <p class="inbox-msg-body whitespace-pre-wrap break-words leading-relaxed">{{ $messageRow->body }}</p>
                                @endif
                                @if ($messageRow->isImageAttachment())
                                    @php
                                        $isSticker = $messageRow->isStickerAttachment();
                                    @endphp
                                    {{-- Not an <a>: mobile long-press / right-click on links opens the browser menu instead of map fields. --}}
                                    <div
                                        class="relative mt-2 overflow-hidden rounded-xl {{ $isSticker ? '' : ($isOutbound ? 'bg-black/10' : 'bg-[#FAF6EF]') }}"
                                        @contextmenu.prevent.stop="openMenu()"
                                        @touchstart.passive="startLongPress($event)"
                                        @touchend.passive="cancelLongPress()"
                                        @touchmove.passive="onTouchMove($event)"
                                    >
                                        @if ($isSticker)
                                            <img
                                                src="{{ $messageRow->staffMediaUrl() }}"
                                                alt="Sticker"
                                                class="h-6 w-6 sm:h-12 sm:w-12 object-contain select-none"
                                                draggable="false"
                                                loading="lazy">
                                        @else
                                            <img
                                                src="{{ $messageRow->staffMediaUrl() }}"
                                                alt="Photo"
                                                class="max-h-72 w-full object-contain select-none cursor-zoom-in transition hover:opacity-95"
                                                style="cursor: zoom-in;"
                                                data-inbox-zoom-url="{{ $messageRow->staffMediaUrl() }}"
                                                data-inbox-zoom-message-id="{{ $messageRow->id }}"
                                                data-inbox-no-swipe
                                                @click.stop="$dispatch('inbox-zoom-image', { url: @js($messageRow->staffMediaUrl()), messageId: {{ $messageRow->id }} })"
                                                draggable="false"
                                                loading="lazy">
                                        @endif
                                        @if (! $isSticker)
                                            @if (! $isOutbound)
                                                <div
                                                    class="absolute right-2 top-2 z-20 flex gap-1.5"
                                                    @click.stop
                                                    @mousedown.stop
                                                    @touchstart.stop
                                                    @touchend.stop
                                                    @contextmenu.stop.prevent
                                                >
                                                    <button type="button"
                                                        data-inbox-zoom-url="{{ $messageRow->staffMediaUrl() }}"
                                                        data-inbox-zoom-message-id="{{ $messageRow->id }}"
                                                        data-inbox-no-swipe
                                                        @click.stop="$dispatch('inbox-zoom-image', { url: @js($messageRow->staffMediaUrl()), messageId: {{ $messageRow->id }} })"
                                                        title="Zoom photo"
                                                        aria-label="Zoom photo"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-black/55 text-white shadow hover:bg-black/70">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="pointer-events-none h-4 w-4" aria-hidden="true">
                                                            <path d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" />
                                                            <path d="M9 6.5a.75.75 0 01.75.75v1h1a.75.75 0 010 1.5h-1v1a.75.75 0 01-1.5 0v-1h-1a.75.75 0 010-1.5h1v-1A.75.75 0 019 6.5z" />
                                                        </svg>
                                                    </button>
                                                    <button type="button"
                                                        wire:click.stop="openImageEdit({{ $messageRow->id }})"
                                                        title="Edit &amp; send"
                                                        aria-label="Edit image and send"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-black/55 text-white shadow hover:bg-black/70">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="pointer-events-none h-4 w-4" aria-hidden="true">
                                                            <path d="M2.695 14.763l-1.262 3.154a.5.5 0 00.65.65l3.155-1.262a4 4 0 001.343-.885L17.5 5.5a2.121 2.121 0 00-3-3L3.58 13.42a4 4 0 00-.885 1.343z"/>
                                                        </svg>
                                                    </button>
                                                    <button type="button"
                                                        wire:click.stop="openTagProductOnImage({{ $messageRow->id }})"
                                                        title="Find / tag product"
                                                        aria-label="Find and tag product"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-black/55 text-white shadow hover:bg-black/70">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="pointer-events-none h-4 w-4" aria-hidden="true">
                                                            <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd"/>
                                                        </svg>
                                                    </button>
                                                </div>
                                            @else
                                                <div
                                                    class="absolute right-2 top-2 z-20 flex gap-1.5"
                                                    @click.stop
                                                    @mousedown.stop
                                                    @touchstart.stop
                                                    @touchend.stop
                                                    @contextmenu.stop.prevent
                                                >
                                                    <button type="button"
                                                        data-inbox-zoom-url="{{ $messageRow->staffMediaUrl() }}"
                                                        data-inbox-zoom-message-id="{{ $messageRow->id }}"
                                                        data-inbox-no-swipe
                                                        @click.stop="$dispatch('inbox-zoom-image', { url: @js($messageRow->staffMediaUrl()), messageId: {{ $messageRow->id }} })"
                                                        title="Zoom photo"
                                                        aria-label="Zoom photo"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-black/55 text-white shadow hover:bg-black/70">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="pointer-events-none h-4 w-4" aria-hidden="true">
                                                            <path d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" />
                                                            <path d="M9 6.5a.75.75 0 01.75.75v1h1a.75.75 0 010 1.5h-1v1a.75.75 0 01-1.5 0v-1h-1a.75.75 0 010-1.5h1v-1A.75.75 0 019 6.5z" />
                                                        </svg>
                                                    </button>
                                                </div>
                                            @endif
                                        @endif
                                    </div>
                                    @if (! $isOutbound && ! $isSticker)
                                        @php
                                            $imageMatchState = $inboundImageMatchState[(string) $messageRow->id]
                                                ?? $inboundImageMatchState[$messageRow->id]
                                                ?? null;
                                            $taggedProductId = (int) ($messageRow->matched_product_id
                                                ?? ($imageMatchState['product_id'] ?? 0));
                                            $taggedProductName = $messageRow->matchedProduct?->name
                                                ?? ($imageMatchState['name'] ?? null);
                                            $taggedMatchPercent = isset($imageMatchState['match_percent'])
                                                ? (float) $imageMatchState['match_percent']
                                                : null;
                                        @endphp
                                        @if (($imageMatchState['status'] ?? null) === 'pending')
                                            <div class="mt-1.5 text-[10px] text-[#8C8474]"
                                                wire:key="inbound-image-match-pending-{{ $messageRow->id }}-{{ md5($imageMatchState['match_url'] ?? '') }}"
                                                data-inbox-image-match-url="{{ $imageMatchState['match_url'] ?? '' }}"
                                                x-data="window.inboxImageMatchPending ? window.inboxImageMatchPending(@js($imageMatchState['match_url'] ?? null)) : { url: @js($imageMatchState['match_url'] ?? ''), state: 'loading', error: '' }">
                                                <div class="flex items-center gap-1.5" x-show="state === 'loading'">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3 animate-spin" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M15.312 11.424a5.5 5.5 0 0 1-9.201 2.466l-.312-.311h2.433a.75.75 0 0 0 0-1.5H4.39a.75.75 0 0 0-.75.75v3.842a.75.75 0 0 0 1.5 0v-2.14l.311.311a7 7 0 0 0 11.712-3.138.75.75 0 0 0-1.449-.39Zm-10.623-2.85a5.5 5.5 0 0 1 9.201-2.466l.312.311H11.77a.75.75 0 0 0 0 1.5h3.843a.75.75 0 0 0 .75-.75V3.328a.75.75 0 1 0-1.5 0V5.47l-.311-.311A7 7 0 0 0 3.04 8.295a.75.75 0 1 0 1.45.39Z" clip-rule="evenodd" />
                                                    </svg>
                                                    <span>Matching product…</span>
                                                </div>
                                                <div class="flex flex-wrap items-center gap-1.5" x-show="state === 'error'" x-cloak>
                                                    <span class="text-rose-700" x-text="error"></span>
                                                    <button type="button"
                                                        wire:click.stop="openTagProductOnImage({{ $messageRow->id }})"
                                                        class="inline-flex items-center gap-1 rounded-full border border-[#E0D6C2] bg-[#FAF6EF] px-2 py-0.5 font-semibold text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]">
                                                        No match — search product
                                                    </button>
                                                    <button type="button"
                                                        wire:click.stop="retryInboundImageMatch({{ $messageRow->id }})"
                                                        class="font-semibold text-[#C9A227] hover:underline">
                                                        Retry
                                                    </button>
                                                </div>
                                            </div>
                                        @elseif (($imageMatchState['match_status'] ?? null) === 'failed' && $taggedProductId <= 0)
                                            <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px]"
                                                wire:key="inbound-image-match-failed-{{ $messageRow->id }}"
                                                role="status">
                                                <span class="text-rose-700">{{ $imageMatchState['error'] ?? 'Couldn’t match this photo.' }}</span>
                                                <button type="button"
                                                    wire:click.stop="openTagProductOnImage({{ $messageRow->id }})"
                                                    class="inline-flex items-center gap-1 rounded-full border border-[#E0D6C2] bg-[#FAF6EF] px-2 py-0.5 font-semibold text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]">
                                                    No match — search product
                                                </button>
                                                <button type="button"
                                                    wire:click.stop="retryInboundImageMatch({{ $messageRow->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="retryInboundImageMatch({{ $messageRow->id }})"
                                                    class="font-semibold text-[#C9A227] hover:underline disabled:opacity-60">
                                                    Retry
                                                </button>
                                            </div>
                                        @elseif ($taggedProductId > 0 && filled($taggedProductName))
                                            <div class="mt-1.5 flex flex-wrap items-center gap-1.5"
                                                wire:key="inbound-image-tag-{{ $messageRow->id }}-{{ $taggedProductId }}">
                                                <a href="{{ route('admin.products.show', $taggedProductId) }}"
                                                    target="_blank"
                                                    rel="noopener"
                                                    @click.stop
                                                    class="inline-flex max-w-full items-center gap-1 rounded-full border border-[#E0D6C2] bg-[#FAF6EF] px-2 py-0.5 text-[10px] font-semibold text-[#1E1E1E] hover:border-[#C9A227] hover:bg-white"
                                                    title="{{ ($taggedMatchPercent !== null ? number_format($taggedMatchPercent, 1).'% match · ' : '').'Open product details' }}"
                                                    aria-label="Open product details for {{ $taggedProductName }}">
                                                    <span class="truncate">{{ $taggedProductName }}</span>
                                                    @if ($taggedMatchPercent !== null && ($imageMatchState['strategy'] ?? null) !== 'manual' && ($imageMatchState['strategy'] ?? null) !== 'stored')
                                                        <span class="shrink-0 tabular-nums text-[#8C8474]">{{ number_format($taggedMatchPercent, 0) }}%</span>
                                                    @endif
                                                </a>
                                                <button type="button"
                                                    data-inbox-instant-send="price"
                                                    wire:click="sendMatchedProductPriceReply({{ $messageRow->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="sendMatchedProductPriceReply({{ $messageRow->id }})"
                                                    @click.stop
                                                    title="Send price as text"
                                                    class="text-[10px] font-semibold text-[#C9A227] hover:underline disabled:opacity-60">
                                                    Price
                                                </button>
                                                <button type="button"
                                                    data-inbox-priced-image-send
                                                    data-product-id="{{ $taggedProductId }}"
                                                    data-conversation-id="{{ $messageRow->channel_conversation_id }}"
                                                    data-reply-to-message-id="{{ $messageRow->id }}"
                                                    @if ($highlightPricedImage) data-inbox-price-query="1" @endif
                                                    @click.stop
                                                    title="Send priced product image"
                                                    @class([
                                                        'text-[10px] font-semibold text-[#C9A227] hover:underline disabled:opacity-60',
                                                        'font-bold underline decoration-2' => $highlightPricedImage,
                                                    ])>
                                                    <span data-inbox-priced-image-label>P.img</span>
                                                </button>
                                                <button type="button"
                                                    data-inbox-instant-send="album"
                                                    wire:click="sendMatchedProductAlbumImages({{ $messageRow->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="sendMatchedProductAlbumImages({{ $messageRow->id }})"
                                                    @click.stop
                                                    title="Send all non-priced product images"
                                                    class="text-[10px] font-semibold text-[#C9A227] hover:underline disabled:opacity-60">
                                                    A.Img
                                                </button>
                                                <button type="button"
                                                    wire:click="sendMatchedProductLink({{ $messageRow->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="sendMatchedProductLink({{ $messageRow->id }})"
                                                    @click.stop
                                                    title="Send store product link"
                                                    class="text-[10px] font-semibold text-[#C9A227] hover:underline disabled:opacity-60">
                                                    Link
                                                </button>
                                                <button type="button"
                                                    wire:click="addMatchedProductToOrder({{ $messageRow->id }})"
                                                    @click.stop
                                                    title="Add product to draft order"
                                                    class="text-[10px] font-semibold text-[#C9A227] hover:underline">
                                                    +Order
                                                </button>
                                                @if (in_array($imageMatchState['strategy'] ?? null, ['visual', 'staff_memory'], true))
                                                    <button type="button"
                                                        wire:click="rejectMatchedProduct({{ $messageRow->id }})"
                                                        @click.stop
                                                        class="text-[10px] font-medium text-[#8C8474] hover:text-rose-600"
                                                        title="Wrong product: never auto-attach it to this photo again, then pick the right one"
                                                        aria-label="Not this product">
                                                        Not this
                                                    </button>
                                                @else
                                                    <button type="button"
                                                        wire:click="clearMatchedProduct({{ $messageRow->id }})"
                                                        @click.stop
                                                        class="text-[10px] font-medium text-[#8C8474] hover:text-[#6B6459]"
                                                        title="Clear product tag"
                                                        aria-label="Clear product tag">
                                                        Clear
                                                    </button>
                                                @endif
                                            </div>
                                        @elseif (($imageMatchState['suggestions'] ?? []) !== [])
                                            <div class="mt-2"
                                                data-inbox-suggestion-picker
                                                wire:key="inbound-image-suggestions-{{ $messageRow->id }}">
                                                <p class="text-[11px] font-semibold text-[#8C8474]">Is it?</p>
                                                <div class="mt-1.5 grid grid-cols-2 gap-2">
                                                    @foreach ($imageMatchState['suggestions'] as $suggestion)
                                                        <button type="button"
                                                            data-inbox-suggestion-tile
                                                            wire:click.stop="tagSuggestedProduct({{ $messageRow->id }}, {{ $suggestion['product_id'] }})"
                                                            wire:loading.attr="disabled"
                                                            wire:target="tagSuggestedProduct({{ $messageRow->id }}, {{ $suggestion['product_id'] }})"
                                                            wire:key="inbound-image-suggestion-{{ $messageRow->id }}-{{ $suggestion['product_id'] }}"
                                                            title="Tag {{ $suggestion['name'] }} ({{ number_format($suggestion['match_percent'], 0) }}% visual match)"
                                                            aria-label="Tag {{ $suggestion['name'] }} on this photo"
                                                            class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-[#E0D6C2] bg-white text-left shadow-sm hover:border-[#C9A227] hover:bg-[#FAF6EF] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#C9A227] disabled:opacity-60">
                                                            <span class="relative aspect-square w-full overflow-hidden bg-[#FAF6EF]">
                                                                @if (! empty($suggestion['image_url']))
                                                                    <img src="{{ $suggestion['image_url'] }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                                                @else
                                                                    <span class="flex h-full w-full items-center justify-center text-[10px] font-medium text-[#8C8474]">No img</span>
                                                                @endif
                                                                <span class="absolute right-1 top-1 rounded-md bg-black/70 px-1.5 py-0.5 text-[10px] font-semibold tabular-nums text-white">{{ number_format($suggestion['match_percent'], 0) }}%</span>
                                                            </span>
                                                            <span class="line-clamp-2 px-1.5 py-1.5 text-[11px] font-semibold leading-snug text-[#1E1E1E]">{{ $suggestion['name'] }}</span>
                                                        </button>
                                                    @endforeach
                                                    <button type="button"
                                                        wire:click.stop="openTagProductOnImage({{ $messageRow->id }})"
                                                        class="flex aspect-square min-w-0 flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-[#E0D6C2] bg-[#FAF6EF] px-2 text-[11px] font-semibold text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-6 w-6" aria-hidden="true">
                                                            <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd"/>
                                                        </svg>
                                                        Other…
                                                    </button>
                                                </div>
                                            </div>
                                        @elseif (($imageMatchState['status'] ?? null) === 'done')
                                            <button type="button"
                                                wire:click.stop="openTagProductOnImage({{ $messageRow->id }})"
                                                wire:key="inbound-image-no-match-{{ $messageRow->id }}"
                                                class="mt-1.5 inline-flex items-center gap-1 rounded-full border border-[#E0D6C2] bg-[#FAF6EF] px-2 py-0.5 text-[10px] font-semibold text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]">
                                                No match — search product
                                            </button>
                                        @endif
                                        @if (! empty($imageMatchState['refresh_url']))
                                            <span class="hidden"
                                                wire:key="inbound-image-match-refresh-{{ $messageRow->id }}-{{ md5($imageMatchState['refresh_url']) }}"
                                                x-data="window.inboxImageMatchRefresh ? window.inboxImageMatchRefresh(@js($imageMatchState['refresh_url'])) : {}"></span>
                                        @endif
                                    @endif
                                @elseif ($messageRow->isAudioAttachment())
                                    <div
                                        wire:ignore
                                        wire:key="inbox-audio-{{ $messageRow->id }}"
                                        class="mt-2 w-full max-w-xs"
                                        @click.stop
                                        @contextmenu.stop
                                        @mousedown.stop
                                        @touchstart.stop.passive>
                                        <audio
                                            class="w-full"
                                            controls
                                            preload="none"
                                            playsinline
                                            src="{{ $messageRow->staffMediaUrl() }}">
                                            Your browser cannot play this audio.
                                        </audio>
                                    </div>
                                    @php
                                        $voiceTranscript = is_array($messageRow->raw_payload)
                                            ? trim((string) ($messageRow->raw_payload['voice_transcript'] ?? ''))
                                            : '';
                                    @endphp
                                    @if ($voiceTranscript !== '')
                                        <p class="mt-1.5 rounded-lg px-2.5 py-1.5 text-xs leading-relaxed {{ $isOutbound ? 'bg-white/15 text-white' : 'bg-[#FAF6EF] text-[#1E1E1E] border border-[#EFE7D6]' }}">
                                            <span class="font-semibold opacity-75">Transcript:</span> {{ $voiceTranscript }}
                                        </p>
                                    @else
                                        <button type="button"
                                            wire:click.stop="transcribeVoiceMessage({{ $messageRow->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="transcribeVoiceMessage({{ $messageRow->id }})"
                                            class="mt-1.5 inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-medium transition disabled:opacity-60 {{ $isOutbound ? 'border-white/30 bg-white/10 text-white hover:bg-white/20' : 'border-[#E0D6C2] bg-[#FAF6EF] text-[#7A6114] hover:border-[#8F7218]' }}">
                                            <span wire:loading.remove wire:target="transcribeVoiceMessage({{ $messageRow->id }})">Transcribe</span>
                                            <span wire:loading wire:target="transcribeVoiceMessage({{ $messageRow->id }})">Transcribing…</span>
                                        </button>
                                    @endif
                                @elseif ($messageRow->isVideoAttachment())
                                    <div class="relative mt-2 overflow-hidden rounded-xl bg-black" wire:ignore wire:key="inbox-video-{{ $messageRow->id }}">
                                        <video
                                            class="max-h-72 w-full"
                                            controls
                                            playsinline
                                            preload="none"
                                            @if ($messageRow->videoPosterUrl())
                                                poster="{{ $messageRow->staffMediaUrl(poster: true) }}"
                                            @endif
                                            src="{{ $messageRow->staffMediaUrl() }}">
                                            Your browser cannot play this video.
                                        </video>
                                    </div>
                                @elseif ($messageRow->hasMedia())
                                    <a href="{{ $messageRow->staffMediaUrl() }}" target="_blank" rel="noopener"
                                        class="mt-1 inline-block text-xs {{ $isOutbound ? 'text-white/90 underline' : 'text-[#C9A227] hover:underline' }}">
                                        View attachment
                                    </a>
                                @endif
                                @if (! $isOutbound && $quickReplyMatch)
                                    <button type="button"
                                        data-inbox-quick-reply-suggestion
                                        x-on:click.stop="
                                            const body = {{ \Illuminate\Support\Js::from($quickReplyMatch['body']) }};
                                            if (body) {
                                                $wire.$set('replyText', body, false);
                                                const ta = document.querySelector('[data-inbox-reply-text]');
                                                if (ta) {
                                                    ta.rows = Math.max(1, Math.min(8, (String(body).match(/\n/g) || []).length + 1));
                                                    ta.focus();
                                                }
                                            }
                                        "
                                        class="mt-1.5 inline-flex max-w-full items-center gap-1 rounded-full border border-emerald-600 bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-800"
                                        title="Insert {{ $quickReplyMatch['label'] }} into the reply box (does not send)">
                                        <span aria-hidden="true">→</span>
                                        <span class="truncate">{{ $quickReplyMatch['label'] }}</span>
                                    </button>
                                @endif
                                @if (! $isOutbound && isset($priceQueryMessageIds[$messageRow->id]) && $bulkPricedImageTargets !== [])
                                    <button type="button"
                                        data-inbox-priced-image-send-all
                                        data-inbox-priced-image-targets='@json($bulkPricedImageTargets)'
                                        wire:click="sendUnrepliedPricedImages"
                                        wire:loading.attr="disabled"
                                        wire:target="sendUnrepliedPricedImages"
                                        class="mt-1.5 inline-flex max-w-full items-center gap-1 rounded-full border border-[#C9A227] bg-[#FAF6EF] px-2 py-0.5 text-[10px] font-semibold text-[#C9A227] hover:bg-[#C9A227] hover:text-white disabled:opacity-60"
                                        title="Send priced images for every unreplied photo matching above 84%">
                                        <span data-inbox-priced-image-send-all-label>Send priced images</span>
                                        <span class="tabular-nums">({{ count($bulkPricedImageTargets) }})</span>
                                    </button>
                                @endif
                                <div class="mt-1 flex items-center justify-end gap-2">
                                    @if ($messageRow->sent_at)
                                        <p @class([
                                            'text-[10px] tabular-nums',
                                            'text-white/75' => $isOutbound,
                                            'text-[#8C8474]' => ! $isOutbound,
                                        ])>
                                            {{ $messageRow->sent_at->timezone('Asia/Dhaka')->format('h:i A') }}
                                        </p>
                                    @endif
                                    @if (! $isOutbound)
                                        <button type="button"
                                            wire:click.stop="openQuickReplyTagMenu({{ $messageRow->id }})"
                                            title="Tag a quick reply"
                                            aria-label="Tag a quick reply"
                                            @class([
                                                'inline-flex h-6 w-6 items-center justify-center rounded-full',
                                                $quickReplyMatch ? 'text-emerald-700' : 'text-[#C9A227]',
                                            ])>
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M4.5 2A1.5 1.5 0 0 0 3 3.5v4.879a1.5 1.5 0 0 0 .44 1.06l6.879 6.88a1.5 1.5 0 0 0 2.122 0l4.878-4.879a1.5 1.5 0 0 0 0-2.121L10.44 2.44A1.5 1.5 0 0 0 9.379 2H4.5ZM7 6.75A1.75 1.75 0 1 0 7 3.25a1.75 1.75 0 0 0 0 3.5Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    @endif
                                    <button type="button"
                                        wire:click="setReplyTo({{ $messageRow->id }})"
                                        @class([
                                            'text-[10px] font-medium opacity-100 transition xl:opacity-0 xl:group-hover:opacity-100 xl:focus:opacity-100',
                                            'text-white/90' => $isOutbound,
                                            'text-[#C9A227]' => ! $isOutbound,
                                        ])>
                                        Reply
                                    </button>
                                    @if ($isOutbound || ! $messageRow->isImageAttachment())
                                        <button type="button"
                                            @click.stop="openMenu()"
                                            @class([
                                                'text-[10px] font-medium opacity-100 transition xl:opacity-0 xl:group-hover:opacity-100 xl:focus:opacity-100',
                                                'text-white/90' => $isOutbound,
                                                'text-[#C9A227]' => ! $isOutbound,
                                            ])>
                                            + Order
                                        </button>
                                    @endif
                                    @if ($isOutbound && \App\Services\Channels\InboxAutoReplyMistakeLog::isAutoReply($messageRow))
                                        <button type="button"
                                            x-data="{ flagged: false }"
                                            @click.stop="if (!flagged) { flagged = true; $wire.flagAutoReplyMistake({{ $messageRow->id }}); }"
                                            :disabled="flagged"
                                            title="Flag this auto-reply as wrong"
                                            class="text-[10px] font-medium text-white/85 hover:text-white transition disabled:opacity-60">
                                            <span x-show="!flagged">✕ Wrong</span>
                                            <span x-show="flagged" x-cloak>Flagged ✓</span>
                                        </button>
                                    @endif
                                </div>

                                @if ($isOutbound || ! $messageRow->isImageAttachment())
                                    <div
                                        data-inbox-map-menu
                                        x-show="mapMenuOpen()"
                                        x-cloak
                                        @click.stop
                                        class="absolute left-0 right-0 top-full z-30 mt-1 min-w-[12rem] rounded-xl border border-[#E7DFCF] bg-white p-1.5 text-left text-[#1E1E1E] shadow-lg"
                                    >
                                        <button type="button"
                                            @click.stop="copyText()"
                                            class="flex w-full items-center justify-between rounded-lg px-2 py-1.5 text-left text-xs font-semibold text-[#1E1E1E] transition hover:bg-[#FAF6EF]">
                                            <span class="inline-flex items-center gap-1.5">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5 text-[#8C8474]">
                                                    <path d="M7 3.5A1.5 1.5 0 018.5 2h3.879a1.5 1.5 0 011.06.44l3.122 3.12a1.5 1.5 0 01.439 1.061V16.5A1.5 1.5 0 0115.5 18h-7A1.5 1.5 0 017 16.5v-13z" />
                                                    <path d="M5 6.5A1.5 1.5 0 016.5 5h.75v1.5H6.5a.5.5 0 00-.5.5v10a.5.5 0 00.5.5h7a.5.5 0 00.5-.5v-.75H16v.75A1.5 1.5 0 0114.5 18h-8A1.5 1.5 0 015 16.5v-10z" />
                                                </svg>
                                                <span x-text="selectedText ? 'Copy selected text' : 'Copy message'">Copy</span>
                                            </span>
                                            <span x-show="copied" x-cloak class="text-[10px] font-bold text-emerald-600">Copied!</span>
                                        </button>
                                        <div class="my-1 border-t border-[#E7DFCF]"></div>
                                        <p class="px-2 py-1 text-[10px] font-semibold uppercase tracking-wide text-[#8C8474]">
                                            Add to order fields
                                        </p>
                                        @foreach (['phone' => 'Phone', 'name' => 'Name', 'address' => 'Address', 'product' => 'Products'] as $fieldKey => $fieldLabel)
                                            <button type="button"
                                                x-on:pointerdown.prevent
                                                @click="const __sel = selectionForMap(); closeMenu(); $wire.beginMapField('{{ $fieldKey }}', __sel || null)"
                                                class="block w-full rounded-lg px-2 py-1.5 text-left text-xs font-medium hover:bg-[#FAF6EF]">
                                                {{ $fieldLabel }}
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                                @if (! $isOutbound && $taggingQuickReplyMessageId === $messageRow->id)
                                    <div
                                        data-inbox-quick-reply-tag-menu
                                        wire:click.stop
                                        @click.outside="$wire.closeQuickReplyTagMenu()"
                                        class="absolute left-0 right-0 top-full z-30 mt-1 min-w-[11rem] rounded-xl border border-[#E7DFCF] bg-white p-1.5 text-left text-[#1E1E1E] shadow-lg"
                                    >
                                        <p class="px-2 py-1 text-[10px] font-semibold uppercase tracking-wide text-[#8C8474]">
                                            Tag a quick reply
                                        </p>
                                        @forelse ($quickReplies as $tagReply)
                                            <button type="button"
                                                wire:click="tagMessageQuickReply({{ $messageRow->id }}, '{{ $tagReply['id'] }}')"
                                                @class([
                                                    'block w-full rounded-lg px-2 py-1.5 text-left text-xs font-medium hover:bg-[#FAF6EF]',
                                                    'bg-emerald-50 text-emerald-900' => ($quickReplyMatch['id'] ?? null) === $tagReply['id'],
                                                ])>
                                                {{ $tagReply['label'] }}
                                            </button>
                                        @empty
                                            <p class="px-2 py-1.5 text-xs text-[#8C8474]">Save a quick reply first.</p>
                                        @endforelse
                                        @if ($quickReplyMatch)
                                            <button type="button"
                                                wire:click="clearMessageQuickReply({{ $messageRow->id }})"
                                                class="mt-0.5 block w-full rounded-lg px-2 py-1.5 text-left text-xs font-medium text-rose-700 hover:bg-rose-50">
                                                Clear tag
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
