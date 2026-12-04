{{-- Lightbox modal for zooming into customer or staff photos in Admin Inbox --}}
<div
    wire:ignore
    x-data="{
        open: false,
        imageUrl: '',
        messageId: null,
        scale: 1,
        minScale: 0.5,
        maxScale: 5,
        rotation: 0,
        panX: 0,
        panY: 0,
        isDragging: false,
        didDrag: false,
        startX: 0,
        startY: 0,

        init() {
            if (! window.__inboxZoomClickInstalled) {
                window.__inboxZoomClickInstalled = true;
                document.addEventListener('click', (event) => {
                    const trigger = event.target?.closest?.('[data-inbox-zoom-url]');
                    if (! trigger) {
                        return;
                    }
                    const url = (trigger.getAttribute('data-inbox-zoom-url') || '').trim();
                    if (! url) {
                        return;
                    }
                    const rawId = trigger.getAttribute('data-inbox-zoom-message-id')
                        || trigger.closest?.('[data-inbox-msg-id]')?.getAttribute('data-inbox-msg-id')
                        || '';
                    const parsedId = Number(rawId);
                    const messageId = Number.isInteger(parsedId) && parsedId > 0 ? parsedId : null;
                    event.preventDefault();
                    event.stopPropagation();
                    window.dispatchEvent(new CustomEvent('inbox-zoom-image', { detail: { url, messageId } }));
                }, true);
            }
        },

        show(detail) {
            const url = typeof detail === 'string' ? detail : (detail?.url || '');
            if (! url) return;
            const parsedId = Number(detail?.messageId || 0);
            this.imageUrl = url;
            this.messageId = Number.isInteger(parsedId) && parsedId > 0 ? parsedId : null;
            this.scale = 1;
            this.rotation = 0;
            this.panX = 0;
            this.panY = 0;
            this.isDragging = false;
            this.didDrag = false;
            this.open = true;
            document.body.classList.add('overflow-hidden');
        },

        hide() {
            this.open = false;
            this.imageUrl = '';
            this.messageId = null;
            this.scale = 1;
            this.rotation = 0;
            this.panX = 0;
            this.panY = 0;
            this.isDragging = false;
            this.didDrag = false;
            document.body.classList.remove('overflow-hidden');
        },

        openEditAndSend() {
            const id = this.messageId;
            if (! id) return;
            const root = document.querySelector('[data-inbox-snapshot-root]');
            const wireId = root?.getAttribute('wire:id')
                || root?.getAttribute('data-inbox-priced-image-wire');
            const wire = wireId && window.Livewire ? window.Livewire.find(wireId) : null;
            this.hide();
            if (wire && typeof wire.call === 'function') {
                wire.call('openImageEdit', id);
            } else if (wire && typeof wire.openImageEdit === 'function') {
                wire.openImageEdit(id);
            }
        },

        zoomIn() {
            this.scale = Math.min(+(this.scale + 0.4).toFixed(1), this.maxScale);
        },

        zoomOut() {
            this.scale = Math.max(+(this.scale - 0.4).toFixed(1), this.minScale);
            if (this.scale <= 1) {
                this.panX = 0;
                this.panY = 0;
            }
        },

        resetZoom() {
            this.scale = 1;
            this.panX = 0;
            this.panY = 0;
            this.rotation = 0;
        },

        toggleZoom() {
            if (this.didDrag) {
                this.didDrag = false;
                return;
            }
            if (this.scale > 1) {
                this.resetZoom();
            } else {
                this.scale = 2.2;
            }
        },

        rotate() {
            this.rotation = (this.rotation + 90) % 360;
        },

        onWheel(event) {
            event.preventDefault();
            const delta = event.deltaY < 0 ? 0.25 : -0.25;
            const newScale = Math.min(Math.max(+(this.scale + delta).toFixed(2), this.minScale), this.maxScale);
            this.scale = newScale;
            if (this.scale <= 1) {
                this.panX = 0;
                this.panY = 0;
            }
        },

        startDrag(event) {
            if (this.scale <= 1) return;
            this.isDragging = true;
            this.didDrag = false;
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            this.startX = clientX - this.panX;
            this.startY = clientY - this.panY;
        },

        onDrag(event) {
            if (! this.isDragging) return;
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const clientY = event.touches ? event.touches[0].clientY : event.clientY;
            const nextX = clientX - this.startX;
            const nextY = clientY - this.startY;
            if (Math.abs(nextX - this.panX) > 2 || Math.abs(nextY - this.panY) > 2) {
                this.didDrag = true;
            }
            this.panX = nextX;
            this.panY = nextY;
        },

        endDrag() {
            this.isDragging = false;
        }
    }"
    x-on:inbox-zoom-image.window="show($event.detail)"
    x-on:keydown.escape.window="if (open) hide()"
    x-on:keydown.plus.window="if (open) zoomIn()"
    x-on:keydown.equal.window="if (open) zoomIn()"
    x-on:keydown.minus.window="if (open) zoomOut()"
    x-on:keydown.digit0.window="if (open) resetZoom()"
    x-on:keydown.r.window="if (open && ! ['INPUT', 'TEXTAREA'].includes($event.target.tagName)) rotate()"
    x-show="open"
    x-cloak
    style="z-index: 200000; position: fixed; inset: 0;"
    class="fixed inset-0 z-[200000] flex flex-col items-center justify-between bg-black/90 backdrop-blur-sm select-none"
    x-on:click.self="hide()"
    role="dialog"
    aria-modal="true"
    aria-label="Photo zoom viewer"
    data-inbox-image-zoom-modal
>
    {{-- Top Control Bar --}}
    <div class="z-10 flex w-full flex-wrap items-center justify-between gap-2 bg-gradient-to-b from-black/80 to-transparent px-3 py-2.5 text-white sm:flex-nowrap sm:px-6 sm:py-3">
        <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
            <span class="rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold tabular-nums text-white/90 sm:px-3">
                <span x-text="Math.round(scale * 100) + '%'">100%</span>
            </span>
            <span x-show="rotation !== 0" x-cloak class="rounded-full bg-white/10 px-2 py-1 text-[11px] text-white/70" x-text="rotation + '°'"></span>
        </div>

        {{-- Primary actions (always visible on top-right on mobile) --}}
        <div class="order-2 flex shrink-0 items-center gap-1.5 sm:order-3 sm:gap-2">
            {{-- Edit (crop, text) & send to customer --}}
            <button
                type="button"
                x-show="messageId !== null"
                x-cloak
                x-on:click.stop="openEditAndSend()"
                title="Edit (crop, add text) and send to customer"
                aria-label="Edit and send to customer"
                data-inbox-zoom-edit-send
                class="inline-flex h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full bg-[#C9A227] px-3 text-xs font-semibold text-white shadow transition hover:bg-[#b59020] active:scale-95 sm:px-3.5"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5 shrink-0" aria-hidden="true">
                    <path d="M2.695 14.763l-1.262 3.154a.5.5 0 00.65.65l3.155-1.262a4 4 0 001.343-.885L17.5 5.5a2.121 2.121 0 00-3-3L3.58 13.42a4 4 0 00-.885 1.343z"/>
                </svg>
                <span>Edit &amp; send</span>
            </button>

            {{-- Close --}}
            <button
                type="button"
                x-on:click.stop="hide()"
                title="Close (Esc)"
                aria-label="Close viewer"
                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/25 text-white transition hover:bg-white/40 active:scale-95"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                    <path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" />
                </svg>
            </button>
        </div>

        {{-- Viewport controls (second row on mobile, inline before primary actions on desktop) --}}
        <div class="order-3 flex w-full items-center justify-center gap-1.5 sm:order-2 sm:ml-auto sm:w-auto sm:justify-end sm:gap-2">
            {{-- Zoom In --}}
            <button
                type="button"
                x-on:click.stop="zoomIn()"
                title="Zoom in (+)"
                aria-label="Zoom in"
                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/15 text-white transition hover:bg-white/25 active:scale-95"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                    <path d="M10.75 4.75a.75.75 0 00-1.5 0v4.5h-4.5a.75.75 0 000 1.5h4.5v4.5a.75.75 0 001.5 0v-4.5h4.5a.75.75 0 000-1.5h-4.5v-4.5z" />
                </svg>
            </button>

            {{-- Zoom Out --}}
            <button
                type="button"
                x-on:click.stop="zoomOut()"
                title="Zoom out (-)"
                aria-label="Zoom out"
                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/15 text-white transition hover:bg-white/25 active:scale-95"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                    <path fill-rule="evenodd" d="M4 10a.75.75 0 01.75-.75h10.5a.75.75 0 010 1.5H4.75A.75.75 0 014 10z" clip-rule="evenodd" />
                </svg>
            </button>

            {{-- Reset (1:1) --}}
            <button
                type="button"
                x-on:click.stop="resetZoom()"
                title="Reset zoom (0)"
                aria-label="Reset zoom"
                class="inline-flex h-9 shrink-0 items-center justify-center whitespace-nowrap rounded-full bg-white/15 px-3 text-xs font-medium text-white transition hover:bg-white/25 active:scale-95"
            >
                Reset
            </button>

            {{-- Rotate --}}
            <button
                type="button"
                x-on:click.stop="rotate()"
                title="Rotate 90° (R)"
                aria-label="Rotate photo"
                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/15 text-white transition hover:bg-white/25 active:scale-95"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                    <path fill-rule="evenodd" d="M15.312 11.424a5.5 5.5 0 01-9.201 2.466l-.312-.311h2.433a.75.75 0 000-1.5H4.39a.75.75 0 00-.75.75v3.842a.75.75 0 001.5 0v-2.14l.311.311a7 7 0 0011.712-3.138.75.75 0 00-1.449-.39zm-10.623-2.85a5.5 5.5 0 019.201-2.466l.312.311H11.77a.75.75 0 000 1.5h3.843a.75.75 0 00.75-.75V3.328a.75.75 0 10-1.5 0v2.142l-.311-.311A7 7 0 003.04 8.295a.75.75 0 001.45.39z" clip-rule="evenodd" />
                </svg>
            </button>

            {{-- Open in new tab --}}
            <a
                :href="imageUrl"
                target="_blank"
                rel="noopener noreferrer"
                title="Open original in new tab"
                aria-label="Open original image in new tab"
                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/15 text-white transition hover:bg-white/25 active:scale-95"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                    <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h4a.75.75 0 010 1.5h-4z" clip-rule="evenodd" />
                    <path fill-rule="evenodd" d="M6.194 12.753a.75.75 0 001.06.053L16.5 4.44v2.81a.75.75 0 001.5 0v-4.5a.75.75 0 00-.75-.75h-4.5a.75.75 0 000 1.5h2.553l-9.156 8.194a.75.75 0 00-.053 1.06z" clip-rule="evenodd" />
                </svg>
            </a>
        </div>
    </div>

    {{-- Interactive Image Viewport --}}
    <div
        class="relative flex min-h-0 flex-1 w-full items-center justify-center overflow-hidden"
        x-on:wheel="onWheel($event)"
        x-on:mousedown="startDrag($event)"
        x-on:mousemove="onDrag($event)"
        x-on:mouseup="endDrag()"
        x-on:mouseleave="endDrag()"
        x-on:touchstart.passive="startDrag($event)"
        x-on:touchmove.passive="onDrag($event)"
        x-on:touchend.passive="endDrag()"
        :class="{
            'cursor-grab': scale > 1 && ! isDragging,
            'cursor-grabbing': isDragging,
            'cursor-zoom-in': scale === 1
        }"
    >
        <img
            x-show="imageUrl !== ''"
            :src="imageUrl"
            alt="Zoomed photo"
            x-on:click="toggleZoom()"
            :style="`transform: translate3d(${panX}px, ${panY}px, 0) scale(${scale}) rotate(${rotation}deg); transition: ${isDragging ? 'none' : 'transform 180ms cubic-bezier(0.2, 0, 0.2, 1)'};`"
            class="max-h-[calc(100dvh-10rem)] max-w-[calc(100vw-2rem)] select-none object-contain pointer-events-auto sm:max-h-[calc(100dvh-7rem)]"
            draggable="false"
        >
    </div>

    {{-- Bottom hint bar --}}
    <div class="z-10 py-2.5 text-center text-xs text-white/50 bg-gradient-to-t from-black/80 to-transparent">
        <span class="hidden sm:inline">Click image to toggle 2x zoom · Scroll wheel to zoom · Drag to pan when zoomed · Esc to close</span>
        <span class="sm:hidden">Pinch or tap buttons to zoom · Drag to pan</span>
    </div>
</div>
