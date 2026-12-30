import { csrfToken } from './inbox-dom.js';
import { inboxDesiredConversationId, shouldKeepCachedThread } from './inbox-thread-history.js';

/**
 * Inbox conversation cache.
 *
 * While /admin/inbox is open, recent threads are stored in localStorage.
 * The next click paints those messages immediately; Livewire still loads
 * the authoritative thread and replaces this overlay.
 */

const VERSION = 2;
const MAX_THREADS = 40;
const MAX_BYTES = 3_500_000;
const PREFETCH_BATCH = 12;
const PREFETCH_GAP_MS = 8000;
const HOVER_PREFETCH_DELAY_MS = 80;
const CACHE_TTL_MS = 7 * 24 * 60 * 60 * 1000;

let paintedConversationId = 0;
let prefetchTimer = null;
let hoverPrefetchTimer = null;
let flushTimer = null;
let lastPrefetchAt = 0;
let memoryCache = null;
const inFlightPrefetch = new Set();

const root = () => document.querySelector('[data-inbox-snapshot-root]');

const storageKey = (userId) => `sun-inbox-cache:v${VERSION}:${userId}`;

const emptyCache = (userId) => ({ userId, savedAt: 0, list: [], threads: {} });

const readCache = (userId) => {
    if (! userId) {
        return emptyCache(userId);
    }

    if (memoryCache && memoryCache.userId === userId) {
        return memoryCache;
    }

    try {
        const raw = localStorage.getItem(storageKey(userId));
        if (! raw) {
            memoryCache = emptyCache(userId);

            return memoryCache;
        }

        const parsed = JSON.parse(raw);
        if (! parsed || parsed.userId !== userId || typeof parsed.threads !== 'object') {
            memoryCache = emptyCache(userId);

            return memoryCache;
        }

        if (parsed.savedAt && Date.now() - Number(parsed.savedAt) > CACHE_TTL_MS) {
            localStorage.removeItem(storageKey(userId));
            memoryCache = emptyCache(userId);

            return memoryCache;
        }

        memoryCache = {
            userId,
            savedAt: Number(parsed.savedAt) || 0,
            list: Array.isArray(parsed.list) ? parsed.list : [],
            threads: parsed.threads && typeof parsed.threads === 'object' ? parsed.threads : {},
        };

        return memoryCache;
    } catch {
        memoryCache = emptyCache(userId);

        return memoryCache;
    }
};

const flushCacheToStorage = (cache) => {
    if (! cache?.userId) {
        return;
    }

    try {
        let payload = JSON.stringify(cache);
        while (payload.length > MAX_BYTES) {
            const oldest = Object.keys(cache.threads)
                .map((id) => ({ id, at: Number(cache.threads[id]?.savedAt) || 0 }))
                .sort((a, b) => a.at - b.at)[0];
            if (! oldest) {
                break;
            }
            delete cache.threads[oldest.id];
            payload = JSON.stringify(cache);
        }
        localStorage.setItem(storageKey(cache.userId), payload);
    } catch {
        // Quota or private mode — skip cache; Livewire still works.
    }
};

const writeCache = (cache) => {
    if (! cache?.userId) {
        return;
    }

    const threadIds = Object.keys(cache.threads);
    if (threadIds.length > MAX_THREADS) {
        const ranked = threadIds
            .map((id) => ({ id, at: Number(cache.threads[id]?.savedAt) || 0 }))
            .sort((a, b) => a.at - b.at);
        ranked.slice(0, threadIds.length - MAX_THREADS).forEach((row) => {
            delete cache.threads[row.id];
        });
    }

    cache.savedAt = Date.now();
    memoryCache = cache;

    if (flushTimer !== null) {
        return;
    }

    const run = () => {
        flushTimer = null;
        if (memoryCache) {
            flushCacheToStorage(memoryCache);
        }
    };

    if (typeof window !== 'undefined' && typeof window.requestIdleCallback === 'function') {
        flushTimer = window.requestIdleCallback(run, { timeout: 1000 });
    } else {
        flushTimer = setTimeout(run, 0);
    }
};

const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;');

const messageHtml = (message) => {
    const outbound = message.direction === 'outbound';
    const bubble = outbound
        ? 'rounded-2xl rounded-br-md bg-[#C9A227] text-white'
        : 'rounded-2xl rounded-bl-md bg-white text-[#1E1E1E] ring-1 ring-[#EBE3D4]';
    const wrap = outbound ? 'justify-end' : 'justify-start';
    const timeClass = outbound ? 'text-white/75' : 'text-[#8C8474]';

    let inner = '';
    if (message.reply_preview) {
        const quoteThumb = message.reply_is_image && message.reply_media_url
            ? `<img src="${escapeHtml(message.reply_media_url)}" alt="" class="h-9 w-9 shrink-0 rounded-lg object-cover cursor-zoom-in" style="cursor: zoom-in;" data-inbox-zoom-url="${escapeHtml(message.reply_media_url)}" data-inbox-no-swipe loading="lazy">`
            : '';
        inner += `<div class="mb-2 flex items-center gap-2 rounded-xl px-2 py-1 text-[11px] ${outbound ? 'bg-black/10 text-white/90' : 'border border-[#E7DFCF] bg-[#FAF6EF] text-[#6B6459]'}">`
            + quoteThumb
            + `<span class="min-w-0 flex-1"><span class="font-semibold">Replying to</span>`
            + `<span class="inbox-msg-body block truncate">${escapeHtml(message.reply_preview)}</span></span></div>`;
    }
    if (message.body) {
        inner += `<p class="inbox-msg-body whitespace-pre-wrap break-words leading-relaxed">${escapeHtml(message.body)}</p>`;
    }
    if (message.is_image && message.media_url) {
        inner += `<div class="relative mt-2 overflow-hidden rounded-xl ${outbound ? 'bg-black/10' : 'bg-[#FAF6EF]'}">`
            + `<img src="${escapeHtml(message.media_url)}" alt="Photo" class="max-h-72 w-full object-contain cursor-zoom-in" style="cursor: zoom-in;" data-inbox-zoom-url="${escapeHtml(message.media_url)}" data-inbox-zoom-message-id="${escapeHtml(message.id || '')}" data-inbox-no-swipe loading="lazy"></div>`;
    } else if (message.is_audio && message.media_url) {
        inner += `<div class="mt-2 w-full max-w-xs"><audio class="w-full" controls preload="none" playsinline>`
            + `<source src="${escapeHtml(message.media_url)}" type="${escapeHtml(message.media_type || 'audio/mp4')}">`
            + `</audio></div>`;
    } else if (message.is_video && message.media_url) {
        const poster = message.poster_url
            ? ` poster="${escapeHtml(message.poster_url)}"`
            : '';
        inner += `<div class="relative mt-2 overflow-hidden rounded-xl bg-black">`
            + `<video class="max-h-72 w-full" controls playsinline preload="none"${poster} src="${escapeHtml(message.media_url)}"></video></div>`;
    } else if (message.is_image) {
        inner += `<p class="mt-1 text-xs ${outbound ? 'text-white/90' : 'text-[#8C8474]'}">Photo</p>`;
    }
    if (message.sent_at_label) {
        inner += `<div class="mt-1 flex items-center justify-end"><p class="text-[10px] tabular-nums ${timeClass}">${escapeHtml(message.sent_at_label)}</p></div>`;
    }

    return `<div class="flex w-full ${wrap}"><div class="max-w-[82%] px-3 py-2 text-sm shadow-sm sm:max-w-[70%] ${bubble}">${inner}</div></div>`;
};

const OVERLAY_FADE_MS = 160;

const overlay = () => document.querySelector('[data-inbox-cache-thread]');

const sheet = () => document.querySelector('[data-inbox-mobile-thread-sheet]');

const prefersReducedMotion = () => typeof window !== 'undefined'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const finishHideOverlay = (el) => {
    el.hidden = true;
    el.classList.remove('is-hiding');
    el.setAttribute('aria-hidden', 'true');
    paintedConversationId = 0;
    if (overlayWatchdog !== null) {
        window.clearTimeout(overlayWatchdog);
        overlayWatchdog = null;
    }
    sheet()?.removeAttribute('data-inbox-skip-opening');
};

let overlayWatchdog = null;

const hideOverlay = (options = {}) => {
    const desired = inboxDesiredConversationId();
    const liveId = Number(document.querySelector('[data-inbox-live-thread-id]')?.getAttribute('data-inbox-live-thread-id') || '0');
    if (options.force !== true && desired != null && liveId !== desired) {
        return;
    }

    if (options.force === true || desired == null || liveId === desired) {
        sheet()?.removeAttribute('data-inbox-pending-id');
    }
    const el = overlay();
    if (! el) {
        paintedConversationId = 0;

        return;
    }

    if (el.hidden && ! el.classList.contains('is-hiding')) {
        paintedConversationId = 0;

        return;
    }

    const instant = options.instant === true || prefersReducedMotion();

    if (instant) {
        finishHideOverlay(el);

        return;
    }

    el.classList.add('is-hiding');
    window.setTimeout(() => {
        if (! el.classList.contains('is-hiding')) {
            return;
        }
        finishHideOverlay(el);
    }, OVERLAY_FADE_MS);
};

const skeletonHtml = () => (
    '<div class="space-y-3 py-2 animate-pulse" aria-hidden="true">'
    + '<div class="flex justify-start"><div class="h-10 w-48 rounded-2xl rounded-bl-md bg-[#EFE7D6]/80"></div></div>'
    + '<div class="flex justify-end"><div class="h-9 w-40 rounded-2xl rounded-br-md bg-[#C9A227]/35"></div></div>'
    + '<div class="flex justify-start"><div class="h-14 w-56 rounded-2xl rounded-bl-md bg-[#EFE7D6]/80"></div></div>'
    + '<div class="flex justify-end"><div class="h-10 w-36 rounded-2xl rounded-br-md bg-[#C9A227]/35"></div></div>'
    + '</div>'
);

const showOverlay = (thread) => {
    const el = overlay();
    if (! el || ! thread) {
        return false;
    }

    const name = el.querySelector('[data-inbox-cache-thread-name]');
    const windowEl = el.querySelector('[data-inbox-cache-thread-window]');
    const scroller = el.querySelector('[data-inbox-cache-thread-messages]');
    const hasMessages = Array.isArray(thread.messages);
    if (name) {
        name.textContent = thread.name || 'Conversation';
    }
    if (windowEl) {
        if (! hasMessages) {
            windowEl.textContent = 'Loading conversation…';
        } else {
            windowEl.textContent = thread.window ? 'Within 24h' : 'Outside 24h window';
        }
    }
    if (scroller) {
        scroller.innerHTML = hasMessages
            ? thread.messages.map(messageHtml).join('')
            : skeletonHtml();
        scroller.scrollTop = scroller.scrollHeight;
    }

    el.classList.remove('is-hiding');
    el.hidden = false;
    el.setAttribute('aria-hidden', 'false');
    paintedConversationId = Number(thread.id) || 0;
    const host = sheet();
    host?.setAttribute('data-inbox-skip-opening', '1');
    if (paintedConversationId > 0) {
        host?.setAttribute('data-inbox-pending-id', String(paintedConversationId));
    }

    if (overlayWatchdog !== null) {
        window.clearTimeout(overlayWatchdog);
    }
    overlayWatchdog = window.setTimeout(() => {
        overlayWatchdog = null;
        hideOverlay({ force: true, instant: true });
    }, 6000);

    return true;
};

const persistFromDom = () => {
    const host = root();
    if (! host) {
        hideOverlay();

        return;
    }

    const userId = Number(host.getAttribute('data-inbox-user-id') || '0');
    if (! userId) {
        return;
    }

    const cache = readCache(userId);
    cache.list = [];
    host.querySelectorAll('[data-inbox-conversation-id]').forEach((button) => {
        const id = Number(button.getAttribute('data-inbox-conversation-id') || '0');
        if (id > 0) {
            const latestMessageId = Number(button.getAttribute('data-inbox-latest-message-id') || '0');
            const cachedThread = cache.threads[String(id)];
            if (latestMessageId > 0 && cachedThread && Array.isArray(cachedThread.messages)) {
                const cachedLastId = Number(cachedThread.messages[cachedThread.messages.length - 1]?.id || '0');
                if (latestMessageId > cachedLastId) {
                    delete cache.threads[String(id)];
                }
            }

            cache.list.push({
                id,
                name: (button.getAttribute('data-inbox-conversation-name') || button.textContent || '').trim(),
            });
        }
    });

    const payloadRaw = host.getAttribute('data-inbox-open-thread') || '';
    if (payloadRaw) {
        try {
            const thread = JSON.parse(payloadRaw);
            if (thread?.id) {
                cache.threads[String(thread.id)] = { ...thread, savedAt: Date.now() };
                const liveId = Number(thread.id);
                const pending = Number(sheet()?.getAttribute('data-inbox-pending-id') || '0');
                const desired = inboxDesiredConversationId();
                if (shouldKeepCachedThread(liveId)) {
                    if (desired && paintedConversationId === desired) {
                        sheet()?.setAttribute('data-inbox-pending-id', String(desired));
                    }
                } else if (paintedConversationId === liveId) {
                    hideOverlay({ force: true });
                } else if (pending === liveId && (desired == null || pending === desired)) {
                    sheet()?.removeAttribute('data-inbox-pending-id');
                }
            }
        } catch {
            // Ignore a truncated attribute; prefetch can fill it.
        }
    } else if (paintedConversationId) {
        const desired = inboxDesiredConversationId();
        if (desired == null || paintedConversationId !== desired) {
            hideOverlay();
        }
    }

    writeCache(cache);
    schedulePrefetch(host, cache);
};

const schedulePrefetch = (host, cache) => {
    const url = host.getAttribute('data-inbox-snapshot-url') || '';
    if (! url) {
        return;
    }

    const missing = cache.list
        .map((row) => Number(row.id))
        .filter((id) => id > 0 && ! cache.threads[String(id)] && ! inFlightPrefetch.has(id))
        .slice(0, PREFETCH_BATCH);

    if (missing.length === 0) {
        return;
    }

    clearTimeout(prefetchTimer);
    prefetchTimer = setTimeout(() => prefetch(url, missing, cache.userId), 400);
};

const prefetch = async (url, ids, userId, { immediate = false } = {}) => {
    const pendingIds = ids.filter((id) => id > 0 && ! inFlightPrefetch.has(id));
    if (pendingIds.length === 0) {
        return;
    }

    if (! immediate && Date.now() - lastPrefetchAt < PREFETCH_GAP_MS) {
        return;
    }

    if (! immediate) {
        lastPrefetchAt = Date.now();
    }

    pendingIds.forEach((id) => inFlightPrefetch.add(id));

    try {
        const query = new URL(url, window.location.origin);
        pendingIds.forEach((id) => query.searchParams.append('ids[]', String(id)));

        const response = await fetch(query.toString(), {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (! response.ok) {
            return;
        }

        const body = await response.json().catch(() => ({}));
        if (Number(body.user_id) !== userId || ! Array.isArray(body.threads)) {
            return;
        }

        const cache = readCache(userId);
        body.threads.forEach((thread) => {
            if (thread?.id) {
                cache.threads[String(thread.id)] = { ...thread, savedAt: Date.now() };
                if (paintedConversationId === Number(thread.id) && overlay() && ! overlay().hidden) {
                    showOverlay(thread);
                }
            }
        });
        writeCache(cache);
    } catch {
        // Prefetch is optional.
    } finally {
        pendingIds.forEach((id) => inFlightPrefetch.delete(id));
    }
};

const prefetchFromButton = (button) => {
    const host = root();
    if (! host || ! button || ! host.contains(button)) {
        return;
    }

    const conversationId = Number(button.getAttribute('data-inbox-conversation-id') || '0');
    const userId = Number(host.getAttribute('data-inbox-user-id') || '0');
    const url = host.getAttribute('data-inbox-snapshot-url') || '';
    if (! conversationId || ! userId || ! url) {
        return;
    }

    const cache = readCache(userId);
    if (cache.threads[String(conversationId)]?.messages || inFlightPrefetch.has(conversationId)) {
        return;
    }

    prefetch(url, [conversationId], userId, { immediate: true });
};

const onConversationPointerOver = (event) => {
    const button = event.target?.closest?.('[data-inbox-conversation-id]');
    if (! button || ! root()?.contains(button)) {
        return;
    }

    clearTimeout(hoverPrefetchTimer);
    hoverPrefetchTimer = setTimeout(() => prefetchFromButton(button), HOVER_PREFETCH_DELAY_MS);
};

const onConversationTouchStart = (event) => {
    const button = event.target?.closest?.('[data-inbox-conversation-id]');
    if (! button || ! root()?.contains(button)) {
        return;
    }

    prefetchFromButton(button);
};

const onConversationClick = (event) => {
    const button = event.target?.closest?.('[data-inbox-conversation-id]');
    if (! button || ! root()?.contains(button)) {
        return;
    }

    const conversationId = Number(button.getAttribute('data-inbox-conversation-id') || '0');
    const userId = Number(root()?.getAttribute('data-inbox-user-id') || '0');
    if (! conversationId || ! userId) {
        return;
    }

    const thread = readCache(userId).threads[String(conversationId)];
    if (thread?.messages) {
        showOverlay(thread);

        return;
    }

    const name = (button.getAttribute('data-inbox-conversation-name') || '').trim() || 'Conversation';
    showOverlay({ id: conversationId, name, messages: null });
};

const boot = () => {
    if (typeof document === 'undefined') {
        return;
    }

    persistFromDom();
};

if (typeof document !== 'undefined') {
    document.addEventListener('click', onConversationClick, true);
    document.addEventListener('pointerover', onConversationPointerOver, { passive: true });
    document.addEventListener('touchstart', onConversationTouchStart, { passive: true });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    document.addEventListener('livewire:navigated', boot);
    document.addEventListener('livewire:init', () => {
        window.Livewire?.hook?.('commit', ({ succeed }) => {
            succeed(() => queueMicrotask(boot));
        });
    });
}

export { readCache, showOverlay, hideOverlay };
