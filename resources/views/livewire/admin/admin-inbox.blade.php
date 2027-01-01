@php
    $activeFilterCount = collect([$channel, $unread, $window, $linked])
        ->filter(fn (string $value) => $value !== '')
        ->count();
@endphp

<div
    x-data
    data-inbox-snapshot-root
    data-inbox-user-id="{{ auth()->id() }}"
    data-inbox-snapshot-url="{{ route('admin.inbox.snapshot') }}"
    @if ($inboxOpenThread)
        data-inbox-open-thread="{{ e(json_encode($inboxOpenThread, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) }}"
    @endif
    data-inbox-priced-image-url="{{ route('admin.inbox.send-priced-image') }}"
    data-inbox-priced-image-wire="{{ $this->getId() }}"
    data-inbox-priced-image-conversation="{{ $selectedConversationId ?? '' }}"
    x-init="document.body.dataset.inboxMobileThread = $wire.mobileThreadOpen ? '1' : '0'"
    x-effect="
        if (typeof window.__inboxSyncDesiredPane === 'function') {
            window.__inboxSyncDesiredPane($wire.mobileThreadOpen);
        } else if (document.body.dataset.inboxDesiredPane === 'thread') {
            document.body.dataset.inboxMobileThread = '1';
            delete document.body.dataset.inboxClosingThread;
        } else if (document.body.dataset.inboxDesiredPane === 'list' || document.body.dataset.inboxClosingThread === '1') {
            document.body.dataset.inboxMobileThread = '0';
            if (! $wire.mobileThreadOpen) {
                delete document.body.dataset.inboxClosingThread;
            }
        } else {
            document.body.dataset.inboxMobileThread = $wire.mobileThreadOpen ? '1' : '0';
        }
    "
    @class(['flex min-h-0 flex-1 flex-col xl:gap-4'])
>
    {{--
        Fixed beacon so Graph poll keeps running while the mobile thread sheet is open.
        The sheet is position:fixed (out of document flow), which can collapse in-flow
        layout and pause wire:poll.visible on the page root.
        When Echo realtime is on, Graph poll is slower (backfill only).
        The open Messenger thread gets a separate fast poll so staff see new
        messages without waiting on the list-wide interval.
    --}}
    <div
        wire:poll.{{ $graphPollSeconds }}s.visible="pollSyncFromFacebook"
        class="pointer-events-none fixed bottom-0 left-0 z-[60] h-px w-px opacity-0"
        aria-hidden="true"
        data-inbox-realtime="{{ $realtimeEnabled ? '1' : '0' }}"
        data-graph-poll-seconds="{{ $graphPollSeconds }}"
    ></div>
    @if ($dbPollSeconds > 0)
        <div
            wire:poll.{{ $dbPollSeconds }}s.visible="pollDbUpdates"
            class="pointer-events-none fixed bottom-0 left-[2px] z-[60] h-px w-px opacity-0"
            aria-hidden="true"
            data-db-poll-seconds="{{ $dbPollSeconds }}"
        ></div>
    @endif
    @if ($openThreadPollSeconds > 0)
        <div
            wire:poll.{{ $openThreadPollSeconds }}s.visible="pollOpenThreadFromFacebook"
            wire:key="open-thread-graph-poll-{{ $selectedConversationId }}-{{ $openThreadPollSeconds }}"
            class="pointer-events-none fixed bottom-0 left-px z-[60] h-px w-px opacity-0"
            aria-hidden="true"
            data-open-thread-poll-seconds="{{ $openThreadPollSeconds }}"
        ></div>
    @endif

    @script
    <script>
        if (window.Echo && @json($realtimeEnabled)) {
            window.Echo.private('admin.inbox').listen('.InboxMessageStored', (event) => {
                $wire.refreshFromRealtime(event.conversation_id ?? null);
            });
        }

        // Vite ES modules are deferred, so this Livewire script often runs first.
        // Park a real list history entry immediately — a no-op stub left swipe-Back
        // on the Inbox referrer. The image-match module upgrades this when it loads.
        (function () {
            const mq = '(max-width: 1279px)';
            const isMobile = function () {
                return window.matchMedia(mq).matches;
            };
            const cloneState = function () {
                return window.history.state && typeof window.history.state === 'object'
                    ? Object.assign({}, window.history.state)
                    : {};
            };
            const listUrl = function (href) {
                const url = new URL(href);
                url.searchParams.delete('conversation');
                url.pathname = url.pathname.replace(/\/+$/, '').replace(/\/c\/\d+$/, '');

                return url.toString();
            };
            const threadUrl = function (href, conversationId) {
                const url = new URL(href);
                const base = url.pathname.replace(/\/+$/, '').replace(/\/c\/\d+$/, '');
                url.searchParams.delete('conversation');
                if (conversationId !== null && conversationId !== undefined && conversationId !== '') {
                    url.pathname = base + '/c/' + conversationId;
                }

                return url.toString();
            };
            const listState = function () {
                const state = Object.assign({}, cloneState(), { inboxPane: 'list' });
                if (state.alpine && typeof state.alpine === 'object') {
                    state.alpine = Object.assign({}, state.alpine, { conversation: { value: null } });
                }

                return state;
            };

            window.__inboxPrepareList = function () {
                document.body.dataset.inboxDesiredPane = 'list';
                delete document.body.dataset.inboxDesiredId;
                delete document.body.dataset.inboxClosingThread;
                document.body.dataset.inboxMobileThread = '0';
                if (isMobile()) {
                    const sheet = document.querySelector('[data-inbox-mobile-thread' + '-sheet]');
                    if (sheet) {
                        sheet.classList.add('hidden');
                        sheet.classList.remove('inset-0', 'flex');
                    }
                    const cacheOverlay = document.querySelector('[data-inbox-cache-thread]');
                    if (cacheOverlay) {
                        cacheOverlay.hidden = true;
                        cacheOverlay.setAttribute('aria-hidden', 'true');
                    }
                }
                window.history.replaceState(listState(), '', listUrl(window.location.href));
            };

            window.__inboxClearComposer = function () {
                queueMicrotask(function () {
                    const ta = document.querySelector('[data-inbox-reply' + '-text]');
                    if (ta && ta.value.trim() !== '') {
                        ta.value = '';
                        ta.focus({ preventScroll: true });
                    }
                });
            };

            window.__inboxPrepareThreadHistory = function (mobileThreadOpen, conversationId) {
                if (typeof window.__inboxThreadHistoryApi?.prepare === 'function' && ! window.__inboxThreadHistoryApi.__fallback) {
                    window.__inboxThreadHistoryApi.prepare(mobileThreadOpen, conversationId);

                    return;
                }

                if (! isMobile()) {
                    return;
                }

                document.body.dataset.inboxDesiredPane = 'thread';
                document.body.dataset.inboxDesiredId = String(conversationId);
                delete document.body.dataset.inboxClosingThread;
                document.body.dataset.inboxMobileThread = '1';

                const state = cloneState();
                if (state.inboxPane === 'thread' && mobileThreadOpen) {
                    return;
                }

                const href = window.location.href;
                window.history.replaceState(listState(), '', listUrl(href));
                window.history.pushState(Object.assign({}, cloneState(), { inboxPane: 'thread' }), '', threadUrl(href, conversationId));
            };

            if (! window.__inboxThreadHistoryListener) {
                window.__inboxThreadHistoryListener = true;
                window.addEventListener('popstate', function () {
                    if (typeof window.__inboxThreadHistoryApi?.onPopState === 'function') {
                        window.__inboxThreadHistoryApi.onPopState();

                        return;
                    }

                    if (! isMobile()) {
                        return;
                    }

                    if ($wire.mobileThreadOpen || $wire.selectedConversationId) {
                        document.body.dataset.inboxDesiredPane = 'list';
                        delete document.body.dataset.inboxDesiredId;
                        document.body.dataset.inboxClosingThread = '1';
                        document.body.dataset.inboxMobileThread = '0';
                        window.history.replaceState(listState(), '', listUrl(window.location.href));
                        $wire.clearConversationFromUrl();
                    }
                });
                document.addEventListener('alpine:navigate', function (event) {
                    if (typeof window.__inboxOnAlpineNavigate === 'function') {
                        window.__inboxOnAlpineNavigate(event);

                        return;
                    }

                    const dest = event.detail && event.detail.url;
                    if (! dest) {
                        return;
                    }

                    try {
                        const inboxPath = function (path) {
                            const trimmed = (path || '').replace(/\/+$/, '');

                            return /\/admin\/inbox$/.test(trimmed) || /\/admin\/inbox\/c\/\d+$/.test(trimmed);
                        };
                        const destPath = (dest.pathname ? dest.pathname : new URL(String(dest), window.location.href).pathname);
                        const here = window.location.pathname;
                        const inboxOpen = Boolean(document.querySelector('[data-inbox-snapshot-root]'));
                        if (! inboxOpen) {
                            return;
                        }
                        if (inboxPath(here) && inboxPath(destPath)) {
                            event.preventDefault();
                        }
                        // history:true = browser Back restoring a cached page.
                        // Do not block wire:navigate clicks (history: false) on top nav.
                        if (event.detail && event.detail.history
                            && document.body.dataset.inboxClosingThread === '1'
                            && ! inboxPath(destPath)) {
                            event.preventDefault();
                        }
                    } catch (error) {
                        return;
                    }
                });
            }

            if (isMobile() && ($wire.mobileThreadOpen || $wire.selectedConversationId) && cloneState().inboxPane !== 'thread') {
                window.__inboxPrepareThreadHistory(false, $wire.selectedConversationId);
            }
        })();

        const attachInboxThreadHistory = function () {
            if (typeof window.installInboxThreadHistory !== 'function') {
                return false;
            }

            window.installInboxThreadHistory($wire);

            return true;
        };

        if (! attachInboxThreadHistory()) {
            document.addEventListener('inbox-thread-history-ready', attachInboxThreadHistory);
            let tries = 0;
            const timer = setInterval(function () {
                tries += 1;
                if (attachInboxThreadHistory() || tries >= 40) {
                    clearInterval(timer);
                }
            }, 50);
        }
    </script>
    @endscript

    @if ($syncToast)
        <x-admin.toast
            :message="$syncToast"
            type="error"
            prefix="Sync failed: "
            dismiss-method="dismissSyncToast"
            :ms="8000"
            dismissable
            bottom="bottom-4"
        />
    @endif

    @if ($statusMessage)
        <x-admin.toast
            :message="$statusMessage"
            type="success"
            dismiss-method="dismissStatusMessage"
            :ms="2500"
            bottom="bottom-16"
        />
    @endif

    @if ($error)
        <x-admin.toast
            :message="$error"
            type="error"
            dismiss-method="clearInboxError"
            :ms="6000"
            dismissable
            bottom="bottom-28"
            data-inbox-error-toast
        />
    @endif

    {{-- Invalid Facebook token banner host (component teleports here). Valid token is an icon beside Filters. --}}
    <div id="inbox-fb-token-banner" class="shrink-0 px-4 pt-2 empty:hidden empty:p-0 xl:px-0 xl:pt-0"></div>

    {{-- Header: on small screens, Inbox title + icon actions share one row.
         Visibility follows body[data-inbox-mobile-thread] immediately (same as the list)
         so swipe-back / first paint cannot show conversations before this panel. --}}
    <div
        data-inbox-page-header
        x-data="{ filtersOpen: @js($mobileFiltersOpen) }"
        @class([
            'relative shrink-0 flex flex-col gap-2 px-4 pt-2 xl:gap-3 xl:px-0 xl:pt-0',
            'hidden xl:flex' => $mobileThreadOpen,
        ])
    >
        <div class="flex items-center justify-between gap-3 xl:items-end">
            <div class="min-w-0">
                <h1 class="font-serif text-2xl font-semibold xl:text-3xl">Inbox</h1>
                <p
                    class="mt-0.5 text-[11px] tabular-nums text-[#8C8474] xl:mt-1"
                    wire:key="auto-sync-countdown-{{ $graphPollSeconds }}"
                    x-data="{
                        interval: {{ (int) $graphPollSeconds }},
                        remaining: {{ (int) $graphPollSeconds }},
                        lastAt: @js($lastSyncedAt),
                        timer: null,
                        label() {
                            if (this.remaining <= 0) {
                                return 'Auto syncing…';
                            }

                            return 'Auto sync in ' + this.remaining + 's';
                        },
                        refreshFromLastSync() {
                            if (! this.lastAt) {
                                return;
                            }

                            const nextAt = Date.parse(this.lastAt) + (this.interval * 1000);
                            if (Number.isNaN(nextAt)) {
                                return;
                            }

                            this.remaining = Math.max(0, Math.ceil((nextAt - Date.now()) / 1000));
                        },
                        init() {
                            this.refreshFromLastSync();
                            this.timer = setInterval(() => {
                                if (this.lastAt) {
                                    this.refreshFromLastSync();
                                } else {
                                    this.remaining = Math.max(0, this.remaining - 1);
                                }
                            }, 1000);
                        },
                        destroy() {
                            if (this.timer) {
                                clearInterval(this.timer);
                            }
                        },
                    }"
                    x-effect="lastAt = $wire.lastSyncedAt; refreshFromLastSync()"
                >
                    <span x-text="label()">Auto sync in {{ (int) $graphPollSeconds }}s</span>
                </p>
                @if ($lastSyncError)
                    <p class="mt-0.5 text-[11px] text-rose-700">Last sync failed</p>
                @endif
            </div>

            <div class="flex shrink-0 items-center gap-1.5 xl:flex-col xl:items-end xl:gap-2">
                <div class="flex items-center gap-1.5 xl:gap-2">
                    <x-admin.inbox-sync-button />

                    <a href="{{ route('admin.inbox.quick-replies') }}" wire:navigate
                        title="Quick replies"
                        aria-label="Quick replies"
                        class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-[#E0D6C2] bg-white text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227] xl:h-auto xl:w-auto xl:px-4 xl:py-2 xl:text-sm xl:font-semibold">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5 xl:hidden" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 3c-4.31 0-8 3.033-8 7 0 2.024.978 3.825 2.499 5.085a3.478 3.478 0 0 1-.522 1.756.75.75 0 0 0 .584 1.143 5.976 5.976 0 0 0 3.936-1.108c.542.142 1.112.22 1.703.22 4.31 0 8-3.033 8-7s-3.69-7-8-7Zm0 8a1 1 0 1 0 0-2 1 1 0 0 0 0 2Zm-2-1a1 1 0 1 1-2 0 1 1 0 0 1 2 0Zm5 1a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                        </svg>
                        <span class="hidden xl:inline">Q-Reply</span>
                    </a>

                    {{-- Valid token: icon beside Filters. Invalid: teleports to #inbox-fb-token-banner. --}}
                    <livewire:admin.admin-facebook-token-gate />

                    <button type="button"
                        data-inbox-filter-toggle
                        x-on:click.stop="filtersOpen = ! filtersOpen; $wire.set('mobileFiltersOpen', filtersOpen)"
                        aria-expanded="{{ $mobileFiltersOpen ? 'true' : 'false' }}"
                        x-bind:aria-expanded="filtersOpen.toString()"
                        aria-label="Filters"
                        title="Filters"
                        class="relative inline-flex h-10 w-10 items-center justify-center rounded-full border border-[#E0D6C2] bg-white text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227]"
                        x-bind:class="{ 'border-[#C9A227] text-[#C9A227]': filtersOpen }">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                            <path fill-rule="evenodd" d="M2.628 1.601C5.028 1.206 7.49 1 10 1s4.973.206 7.372.601a.75.75 0 0 1 .628.74v2.288a2.25 2.25 0 0 1-.659 1.59l-4.682 4.683a2.25 2.25 0 0 0-.659 1.59v3.037c0 .684-.31 1.33-.844 1.757l-1.937 1.55A.75.75 0 0 1 8 18.25v-5.757a2.25 2.25 0 0 0-.659-1.591L2.659 6.22A2.25 2.25 0 0 1 2 4.629V2.34a.75.75 0 0 1 .628-.74Z" clip-rule="evenodd" />
                        </svg>
                        @if ($activeFilterCount > 0)
                            <span class="absolute -right-1 -top-1 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-[#C9A227] px-1 text-[10px] font-bold text-white">
                                {{ $activeFilterCount }}
                            </span>
                        @endif
                    </button>
                </div>
            </div>
        </div>

        <div
            data-inbox-filters
            @class(['inbox-mobile-filters', 'is-open' => $mobileFiltersOpen])
            x-bind:class="{ 'is-open': filtersOpen }"
            x-on:click.outside="if (filtersOpen) { filtersOpen = false; $wire.set('mobileFiltersOpen', false); }"
            x-on:keydown.escape.window="if (filtersOpen) { filtersOpen = false; $wire.set('mobileFiltersOpen', false); }"
        >
            <select wire:model.live="channel" class="rounded-lg border border-[#E0D6C2] px-2.5 py-2 xl:px-3">
                <option value="">All channels</option>
                <option value="messenger">Messenger</option>
            </select>
            <select wire:model.live="unread" class="rounded-lg border border-[#E0D6C2] px-2.5 py-2 xl:px-3">
                <option value="">All reads</option>
                <option value="1">Unread only</option>
            </select>
            <select wire:model.live="window" class="rounded-lg border border-[#E0D6C2] px-2.5 py-2 xl:px-3">
                <option value="">All windows</option>
                <option value="1">Within 24h only</option>
            </select>
            <select wire:model.live="linked" class="rounded-lg border border-[#E0D6C2] px-2.5 py-2 xl:px-3">
                <option value="">All links</option>
                <option value="1">Linked draft/order</option>
            </select>
            <div class="col-span-2 flex items-center gap-2 xl:col-span-1">
                @if ($activeFilterCount > 0)
                    <button type="button" wire:click="clearFilters"
                        class="flex-1 rounded-full border border-[#E0D6C2] bg-[#FAF6EF] px-3 py-2 text-xs font-semibold text-[#6B6459]">
                        Clear filters
                    </button>
                @endif
                <button type="button"
                    x-on:click="filtersOpen = false; $wire.set('mobileFiltersOpen', false)"
                    class="flex-1 rounded-full border border-[#E0D6C2] bg-white px-3 py-2 text-xs font-semibold text-[#1E1E1E] xl:hidden">
                    Done
                </button>
            </div>
        </div>
    </div>

    @if ($conversations->isEmpty() || $diagnostics['severity'] !== 'ok')
        @php
            $isEmptyInboxStatus = $conversations->isEmpty();
            $messengerNotesStorageKey = 'admin-inbox-messenger-notes:'.$diagnostics['severity'];
            $box = match ($diagnostics['severity']) {
                'error' => 'border-rose-200 bg-rose-50 text-rose-900',
                'warning' => 'border-amber-200 bg-amber-50 text-amber-950',
                default => 'border-[#E0D6C2] bg-[#FAF6EF] text-[#1E1E1E]',
            };
        @endphp
        <div
            @unless ($isEmptyInboxStatus)
                wire:key="messenger-notes-{{ $diagnostics['severity'] }}"
                x-data="{
                    storageKey: @js($messengerNotesStorageKey),
                    open: true,
                    init() {
                        try {
                            this.open = localStorage.getItem(this.storageKey) !== '1';
                        } catch (e) {}
                    },
                    dismiss() {
                        this.open = false;
                        try {
                            localStorage.setItem(this.storageKey, '1');
                        } catch (e) {}
                    },
                }"
                x-show="open"
                x-cloak
            @endunless
            @class([
                'shrink-0 mx-4 mt-2 max-h-40 overflow-y-auto rounded-xl border p-3 sm:p-4 xl:mx-0 xl:mt-0 xl:max-h-48 xl:p-5',
                $box,
                'hidden xl:block' => $mobileThreadOpen && $conversations->isNotEmpty(),
            ])
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="font-semibold">
                        @if ($isEmptyInboxStatus)
                            Inbox status
                        @else
                            Messenger connection notes
                        @endif
                    </h2>
                    <p class="mt-1 text-sm opacity-90">{{ $diagnostics['summary'] }}</p>
                    <details class="mt-2 xl:hidden">
                        <summary class="cursor-pointer text-xs font-medium opacity-80">Connection details</summary>
                        <p class="mt-2 text-xs opacity-80">
                            Messenger webhook:
                            <code class="rounded bg-white/70 px-1.5 py-0.5">{{ $diagnostics['webhook_url'] }}</code>
                            (subscribe <code class="rounded bg-white/70 px-1.5 py-0.5">messages</code> +
                            <code class="rounded bg-white/70 px-1.5 py-0.5">standby</code>).
                            Use <strong>Sync Messenger</strong> for Graph backfill while the app can see those threads.
                        </p>
                    </details>
                    <p class="mt-2 hidden text-xs opacity-80 xl:block">
                        Messenger webhook:
                        <code class="rounded bg-white/70 px-1.5 py-0.5">{{ $diagnostics['webhook_url'] }}</code>
                        · Use <strong>Sync Messenger</strong> to import threads Graph can currently see.
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    @if ($diagnostics['filters_active'] && $isEmptyInboxStatus)
                        <button type="button" wire:click="clearFilters"
                            class="rounded-full border border-current/20 bg-white px-3 py-1.5 text-xs font-semibold hover:bg-white/80">
                            Clear filters
                        </button>
                    @endif
                    @unless ($isEmptyInboxStatus)
                        <button
                            type="button"
                            @click="dismiss()"
                            aria-label="Dismiss Messenger connection notes"
                            class="rounded-full border border-current/20 bg-white px-3 py-1.5 text-xs font-semibold hover:bg-white/80"
                        >
                            Dismiss
                        </button>
                    @endunless
                </div>
            </div>

            <ul class="mt-3 space-y-2 text-sm xl:mt-4">
                @foreach ($diagnostics['checks'] as $check)
                    <li class="flex gap-2">
                        <span class="mt-0.5 shrink-0 {{ $check['ok'] ? 'text-emerald-700' : 'text-rose-700' }}">
                            {{ $check['ok'] ? '✓' : '!' }}
                        </span>
                        <div class="min-w-0">
                            <div class="font-medium">{{ $check['label'] }}</div>
                            <div class="break-words text-xs opacity-80">{{ $check['detail'] }}</div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($diagnostics['filters_active'] && $conversations->count() !== $diagnostics['total_conversations'])
        <div @class([
            'shrink-0 mx-4 mt-2 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-950 xl:mx-0 xl:mt-0 xl:px-4 xl:py-3',
            'hidden xl:flex' => $mobileThreadOpen,
        ])>
            <p>
                Showing {{ $conversations->count() }} of {{ $diagnostics['total_conversations'] }} conversations
                because filters are active.
            </p>
            <button type="button" wire:click="clearFilters"
                class="rounded-full border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold hover:bg-amber-100">
                Clear filters
            </button>
        </div>
    @endif

    <div
        data-inbox-panes
        @class([
        'grid min-h-0 flex-1 grid-rows-1 xl:grid-cols-[22rem_minmax(0,1fr)] xl:gap-6',
        $mobileThreadOpen ? 'mt-0' : 'mt-2 xl:mt-0',
    ])>
        {{-- Conversation list --}}
        <div
            data-inbox-conversation-list
            @class([
            'flex min-h-0 flex-col overflow-hidden bg-white',
            'border-y border-[#EFE7D6] xl:rounded-2xl xl:border',
            'h-full max-h-full',
            $mobileThreadOpen ? 'hidden xl:flex' : 'flex',
        ])>
            <div class="hidden shrink-0 border-b border-[#E7DFCF] px-4 py-3 text-sm font-medium xl:block">
                Conversations
                <span class="ml-1 text-xs font-normal text-[#8C8474]">
                    ({{ $conversations->count() }} shown
                    @if ($diagnostics['total_conversations'] !== $conversations->count())
                        / {{ $diagnostics['total_conversations'] }} total
                    @endif
                    )
                </span>
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto divide-y divide-[#F0E9DC]">
                @forelse ($conversations as $conversation)
                    @php
                        $selected = $selectedConversation?->id === $conversation->id;
                        $latest = $conversation->latestMessage;
                        $displayName = $conversation->customer_name ?: $conversation->customer_phone ?: $conversation->external_user_id;
                        $timestamp = optional($conversation->last_inbound_at ?: $conversation->last_outbound_at ?: $conversation->created_at)
                            ->timezone('Asia/Dhaka');
                    @endphp
                    <button type="button"
                        wire:key="inbox-conversation-{{ $conversation->id }}"
                        data-inbox-conversation-id="{{ $conversation->id }}"
                        data-inbox-conversation-name="{{ $displayName }}"
                        data-inbox-latest-message-id="{{ $latest?->id ?? 0 }}"
                        style="content-visibility: auto; contain-intrinsic-size: auto 68px;"
                        wire:loading.class="opacity-60"
                        wire:target="selectConversation({{ $conversation->id }})"
                        @click="window.__inboxNavSeq = (window.__inboxNavSeq || 0) + 1; $wire.navSeq = window.__inboxNavSeq; typeof window.__inboxPrepareThreadHistory === 'function' && window.__inboxPrepareThreadHistory($wire.mobileThreadOpen, {{ $conversation->id }}); $wire.selectConversation({{ $conversation->id }})"
                        @class([
                            'block w-full px-4 py-3 text-left transition',
                            $selected ? 'bg-[#FAF6EF]' : 'active:bg-[#FAF6EF] hover:bg-[#FAF6EF]/60',
                        ])>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p @class([
                                    'min-w-0 flex-1 truncate text-sm text-[#1E1E1E]',
                                    'font-semibold' => $conversation->isUnread(),
                                    'font-medium' => ! $conversation->isUnread(),
                                ])>
                                    {{ $displayName }}
                                </p>
                                <span class="shrink-0 text-[10px] tabular-nums text-[#8C8474]">
                                    {{ $timestamp?->format('d M h:i A') }}
                                </span>
                            </div>
                            <div class="mt-0.5 flex items-center gap-1.5">
                                @if ($conversation->isUnread())
                                    <span class="h-2 w-2 shrink-0 rounded-full bg-[#C9A227]" title="Unread" aria-label="Unread"></span>
                                @endif
                                @if ($conversation->draftOrder)
                                    <span class="shrink-0 truncate text-[10px] font-semibold text-[#315AA9]">
                                        {{ $conversation->draftOrder->order_number }}
                                    </span>
                                @elseif ($block = $conversation->draftCatchBlock())
                                    <span class="shrink-0 truncate text-[10px] font-semibold text-amber-800" data-inbox-draft-blocked-list>
                                        {{ $block['label'] }} {{ $block['order_number'] }}
                                    </span>
                                @endif
                                @if ($latest)
                                    @if ($latest->isImageAttachment())
                                        <img
                                            src="{{ $latest->staffMediaUrl() }}"
                                            alt=""
                                            class="h-5 w-5 shrink-0 rounded object-cover bg-[#F1EADB]"
                                            loading="lazy">
                                    @endif
                                    <p class="min-w-0 flex-1 truncate text-xs text-[#8C8474] inbox-msg-body">
                                        {{ $latest->direction === 'outbound' ? 'You: ' : '' }}{{ $latest->body ?: $latest->previewText() }}
                                    </p>
                                @else
                                    <p class="min-w-0 flex-1 truncate text-xs text-[#8C8474]">No messages yet</p>
                                @endif
                            </div>
                        </div>
                        <span class="sr-only">
                            @if ($conversation->isUnread()) Unread @endif
                            {{ $conversation->channel }}
                        </span>
                    </button>
                @empty
                    <div class="px-4 py-10 text-center text-sm text-[#8C8474]">
                        @if ($diagnostics['filtered_out'])
                            No conversations match the current filters.
                        @else
                            No conversations stored yet.
                        @endif
                    </div>
                @endforelse
                @if ($hasMoreConversations ?? false)
                    <div class="p-3 text-center">
                        <button type="button"
                            wire:click="loadMoreConversations"
                            wire:loading.attr="disabled"
                            wire:target="loadMoreConversations"
                            class="w-full rounded-full border border-[#E0D6C2] bg-[#FAF6EF] px-4 py-2 text-xs font-semibold text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E] disabled:opacity-60">
                            <span wire:loading.remove wire:target="loadMoreConversations">Load more conversations</span>
                            <span wire:loading wire:target="loadMoreConversations">Loading…</span>
                        </button>
                    </div>
                @endif
            </div>
        </div>

        {{-- Thread: fullscreen messenger sheet on mobile --}}
        <div
            data-inbox-mobile-thread-sheet
            @class([
            'flex min-h-0 flex-col overflow-hidden',
            'fixed z-30 xl:relative xl:inset-auto xl:z-auto xl:h-full xl:max-h-full xl:min-h-0 xl:rounded-2xl xl:border xl:border-[#EFE7D6] xl:bg-white',
            $mobileThreadOpen
                ? 'inset-0 flex bg-white'
                : 'inset-x-0 bottom-0 hidden bg-[#F7F3EA] xl:flex xl:bg-white',
        ])>
            <style>
                [data-inbox-skip-opening] [data-inbox-opening-overlay] { display: none !important; }
            </style>
            <div
                data-inbox-opening-overlay
                wire:loading
                wire:target="selectConversation"
                class="absolute inset-0 z-10 flex items-center justify-center bg-white/70 backdrop-blur-[1px] xl:rounded-2xl"
                aria-live="polite"
                aria-busy="true">
                <p class="text-sm font-medium text-[#6B6459]">Opening conversation…</p>
            </div>
            <div
                data-inbox-cache-thread
                hidden
                aria-hidden="true"
                class="absolute inset-0 z-20 flex flex-col bg-white xl:rounded-2xl"
            >
                <div class="shrink-0 border-b border-[#E7DFCF] bg-white px-3 py-2.5 xl:px-4 xl:py-3">
                    <h2 data-inbox-cache-thread-name class="truncate text-base font-semibold text-[#1E1E1E]"></h2>
                    <p data-inbox-cache-thread-window class="mt-0.5 truncate text-[11px] text-[#8C8474]"></p>
                </div>
                <div data-inbox-cache-thread-messages class="min-h-0 flex-1 space-y-2 overflow-y-auto px-3 py-3 xl:px-4 xl:py-4"></div>
                <p class="shrink-0 border-t border-[#E7DFCF] px-3 py-2 text-[11px] text-[#8C8474]">Updating from server…</p>
            </div>

            @if ($selectedConversation)
                @php
                    $latestInboundMatchId = null;
                    foreach (array_reverse($selectedConversation->messages->all()) as $composerHintMessage) {
                        if ($composerHintMessage->direction !== 'inbound') {
                            continue;
                        }
                        $matchId = $quickReplyMatches[$composerHintMessage->id]['id'] ?? null;
                        if ($matchId === null) {
                            continue;
                        }
                        $latestInboundMatchId = $matchId;
                        break;
                    }
                @endphp
                <div
                    data-inbox-live-thread
                    data-inbox-live-thread-id="{{ $selectedConversation->id }}"
                    class="flex min-h-0 flex-1 flex-col overflow-hidden">
                <div
                    data-inbox-thread-header
                    class="shrink-0 border-b border-[#E7DFCF] bg-white px-3 pb-2.5 pt-[env(safe-area-inset-top,0px)] backdrop-blur max-xl:pt-[max(0.375rem,env(safe-area-inset-top,0px))] max-xl:pr-[max(0.75rem,env(safe-area-inset-right))] xl:bg-white/95 xl:px-4 xl:py-3">
                    <div class="flex min-w-0 max-w-full items-center gap-1 xl:gap-2">
                        <button type="button"
                            wire:click="closeMobileThread"
                            @click="window.__inboxNavSeq = (window.__inboxNavSeq || 0) + 1; $wire.navSeq = window.__inboxNavSeq; typeof window.__inboxPrepareList === 'function' && window.__inboxPrepareList()"
                            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-[#6B6459] hover:bg-[#FAF6EF] xl:hidden"
                            aria-label="Back to conversations">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                                <path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.56l3.22 3.22a.75.75 0 1 1-1.06 1.06l-4.5-4.5a.75.75 0 0 1 0-1.06l4.5-4.5a.75.75 0 0 1 1.06 1.06L5.56 9.25H16.25A.75.75 0 0 1 17 10Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                        <div class="min-w-0 flex-1 overflow-hidden">
                            <div class="flex min-w-0 items-center gap-1.5">
                                <h2 class="min-w-0 truncate text-base font-semibold text-[#1E1E1E]">
                                    {{ $selectedConversation->customer_name ?: $selectedConversation->customer_phone ?: $selectedConversation->external_user_id }}
                                </h2>
                                @if (($pendingPickerSendCount ?? 0) > 0)
                                    <span
                                        data-inbox-pending-send-badge
                                        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800"
                                        title="Queued messages currently sending in the background">
                                        <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-amber-500"></span>
                                        {{ $pendingPickerSendCount }} sending
                                    </span>
                                @endif
                            </div>
                            <p class="mt-0.5 truncate text-[11px] text-[#8C8474]">
                                {{ ucfirst($selectedConversation->channel) }}
                                ·
                                @if ($selectedConversation->isWithinMessagingWindow())
                                    Within 24h
                                @else
                                    Outside 24h window
                                @endif
                                @if ($selectedConversation->draftOrder)
                                    ·
                                    <a href="{{ route('admin.orders.show', $selectedConversation->draftOrder) }}" class="text-[#C9A227] hover:underline">
                                        {{ $selectedConversation->draftOrder->order_number }}
                                    </a>
                                @endif
                                @if ($selectedConversation->needsMessengerSeenSync())
                                    ·
                                    <span title="{{ $messengerSeenPendingHint }}">
                                        Messenger seen pending
                                    </span>
                                @endif
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            @if ($prevConversationId || $nextConversationId)
                                <div class="inline-flex h-10 items-center divide-x divide-[#EFE7D6] overflow-hidden rounded-full border border-[#E0D6C2] bg-white shadow-2xs">
                                    <button type="button"
                                        @disabled(! $prevConversationId)
                                        @if ($prevConversationId)
                                            @click="window.__inboxNavSeq = (window.__inboxNavSeq || 0) + 1; $wire.navSeq = window.__inboxNavSeq; typeof window.__inboxPrepareThreadHistory === 'function' && window.__inboxPrepareThreadHistory($wire.mobileThreadOpen, {{ $prevConversationId }}); $wire.selectConversation({{ $prevConversationId }})"
                                        @endif
                                        class="inline-flex h-full w-9 items-center justify-center text-[#4B453C] transition hover:bg-[#FAF6EF] hover:text-[#C9A227] active:bg-[#F3EBDC] disabled:pointer-events-none disabled:opacity-30"
                                        title="Previous conversation"
                                        aria-label="Previous conversation">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4.5 w-4.5" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M11.78 5.22a.75.75 0 0 1 0 1.06L8.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06l-4.25-4.25a.75.75 0 0 1 0-1.06l4.25-4.25a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                    <button type="button"
                                        @disabled(! $nextConversationId)
                                        @if ($nextConversationId)
                                            @click="window.__inboxNavSeq = (window.__inboxNavSeq || 0) + 1; $wire.navSeq = window.__inboxNavSeq; typeof window.__inboxPrepareThreadHistory === 'function' && window.__inboxPrepareThreadHistory($wire.mobileThreadOpen, {{ $nextConversationId }}); $wire.selectConversation({{ $nextConversationId }})"
                                        @endif
                                        class="inline-flex h-full w-9 items-center justify-center text-[#4B453C] transition hover:bg-[#FAF6EF] hover:text-[#C9A227] active:bg-[#F3EBDC] disabled:pointer-events-none disabled:opacity-30"
                                        title="Next conversation"
                                        aria-label="Next conversation">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4.5 w-4.5" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06l-4.25 4.25a.75.75 0 0 1-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </div>
                            @endif
                            @php
                                $threadPhone = trim((string) (
                                    $selectedConversation->customer_phone
                                    ?: $selectedConversation->draftOrder?->phone
                                    ?: ($recentConversationOrders->first()?->phone ?? '')
                                ));
                                $threadDigits = preg_replace('/\D+/', '', $threadPhone) ?? '';
                                $threadWa = str_starts_with($threadDigits, '88')
                                    ? $threadDigits
                                    : ($threadDigits !== '' ? '88'.ltrim($threadDigits, '0') : '');
                            @endphp
                            @if ($threadPhone !== '')
                                <a href="tel:{{ $threadPhone }}"
                                    title="Call {{ $threadPhone }}"
                                    aria-label="Call {{ $threadPhone }}"
                                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-[#E0D6C2] bg-white text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227]">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true">
                                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" />
                                    </svg>
                                </a>
                            @endif
                            @if ($threadWa !== '')
                                <a href="https://wa.me/{{ $threadWa }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="WhatsApp {{ $threadPhone }}"
                                    aria-label="WhatsApp {{ $threadPhone }}"
                                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                        <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0 0 12.04 2m5.81 13.97c-.24.69-1.41 1.32-1.95 1.4-.5.07-1.13.1-1.82-.11-.42-.13-.96-.31-1.65-.61-2.9-1.25-4.79-4.18-4.94-4.38-.14-.2-1.18-1.57-1.18-2.99 0-1.42.75-2.12 1.01-2.41.27-.29.58-.36.77-.36.19 0 .39 0 .56.01.18.01.42-.07.66.5.24.58.83 2.02.9 2.17.07.14.12.31.02.5-.1.2-.14.31-.29.48-.14.17-.3.38-.43.51-.14.14-.3.3-.13.59.17.29.75 1.24 1.62 2.01 1.11.99 2.05 1.3 2.34 1.44.29.14.46.12.63-.07.17-.19.72-.84.91-1.13.19-.29.39-.24.65-.14.27.1 1.69.8 1.98.94.29.14.48.22.55.34.07.12.07.7-.17 1.39Z" />
                                    </svg>
                                </a>
                            @endif
                            <x-admin.inbox-thread-quick-replies
                                :quick-replies="$quickReplies"
                                :latest-inbound-match-id="$latestInboundMatchId"
                            />
                        </div>
                    </div>
                    @if ($inboxDraftBlocked)
                        <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px]" data-inbox-draft-blocked>
                            <span class="font-semibold text-amber-900">Already has a {{ $inboxDraftBlocked['label'] }} order</span>
                            <a href="{{ $inboxDraftBlocked['show_url'] }}"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex h-6 items-center rounded-full border border-amber-700 bg-amber-50 px-2 font-semibold text-amber-900 hover:bg-amber-100">
                                {{ $inboxDraftBlocked['order_number'] }}
                            </a>
                            <span class="text-[#6B6459]">Not drafting another</span>
                        </div>
                    @endif
                    @if ($inboxDraftReady)
                        <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px]" data-inbox-draft-ready>
                            <span class="font-semibold text-[#1E1E1E]">Draft ready</span>
                            @if ($inboxDraftReady['items'] !== '')
                                <span class="min-w-0 truncate text-[#6B6459]">{{ $inboxDraftReady['items'] }}</span>
                            @endif
                            <span class="text-[#6B6459]">{{ $inboxDraftReady['phone'] }}</span>
                            @if ($inboxDraftReady['area'] !== '')
                                <span class="text-[#6B6459]">{{ $inboxDraftReady['area'] }}</span>
                            @endif
                            @if (! empty($inboxDraftReady['steadfast_fraud']['is_bad']))
                                <span class="inline-flex h-6 items-center rounded-full border border-rose-200 bg-rose-50 px-2 font-semibold text-rose-700"
                                    title="Minimum required: {{ $inboxDraftReady['steadfast_fraud']['min_required_ratio'] ?? '' }}%">
                                    SF {{ $inboxDraftReady['steadfast_fraud']['delivered'] ?? 0 }}/{{ $inboxDraftReady['steadfast_fraud']['total'] ?? 0 }} ({{ $inboxDraftReady['steadfast_fraud']['delivery_ratio'] ?? 0 }}%)
                                </span>
                                <button type="button"
                                    wire:click="declineConversationDraft"
                                    wire:confirm="Send high-return decline message and cancel this draft order?"
                                    class="inline-flex h-6 items-center rounded-full border border-rose-600 bg-rose-600 px-2 font-semibold text-white hover:bg-rose-700">
                                    Decline
                                </button>
                            @endif
                            <a href="{{ $inboxDraftReady['edit_url'] }}"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex h-6 items-center rounded-full border border-[#E0D6C2] bg-white px-2 font-semibold text-[#C9A227] hover:border-[#C9A227]">
                                Edit
                            </a>
                            <button type="button"
                                wire:click="confirmConversationDraft"
                                class="inline-flex h-6 items-center rounded-full border border-[#C9A227] bg-[#C9A227] px-2 font-semibold text-white hover:bg-[#b89220]">
                                Confirm
                            </button>
                        </div>
                    @endif
                    @if ($recentConversationOrders->isNotEmpty())
                        <div class="mt-1.5 flex flex-wrap items-center gap-x-0.5 gap-y-1 text-[11px]" data-inbox-recent-orders>
                            @foreach ($recentConversationOrders as $recentOrder)
                                @if (! $loop->first)
                                    <span class="pr-0.5 text-[#8C8474]">,</span>
                                @endif
                                <div
                                    wire:key="inbox-recent-order-{{ $recentOrder->id }}"
                                    class="relative"
                                    x-data="{ open: false, top: 0, left: 0, ignoreOutside: false }"
                                    @keydown.escape.window="open = false"
                                >
                                    <button type="button"
                                        data-inbox-recent-order-trigger="{{ $recentOrder->id }}"
                                        @click="
                                            open = ! open;
                                            ignoreOutside = true;
                                            if (open) {
                                                const rect = $el.getBoundingClientRect();
                                                top = rect.bottom + 4;
                                                left = Math.max(8, Math.min(rect.left, window.innerWidth - 220));
                                            }
                                            $nextTick(() => ignoreOutside = false);
                                        "
                                        class="font-semibold text-[#C9A227] hover:underline"
                                        x-bind:aria-expanded="open.toString()"
                                        aria-haspopup="menu"
                                        title="Order {{ $recentOrder->order_number }}">
                                        {{ $recentOrder->order_number }}
                                    </button>
                                    {{-- Thread pane is overflow-hidden; teleport so the menu is not clipped or offset. --}}
                                    <template x-teleport="body">
                                        <div
                                            x-show="open"
                                            x-cloak
                                            x-bind:style="'position:fixed;top:' + top + 'px;left:' + left + 'px;z-index:80'"
                                            @click.outside="if (! ignoreOutside) open = false"
                                            x-transition.opacity.duration.100ms
                                            role="menu"
                                            data-inbox-recent-order-menu="{{ $recentOrder->id }}"
                                            class="min-w-[12.5rem] rounded-xl border border-[#E7DFCF] bg-white p-1.5 text-left text-[#1E1E1E] shadow-lg"
                                        >
                                            <a href="{{ route('admin.orders.show', $recentOrder) }}"
                                                target="_blank"
                                                rel="noopener"
                                                role="menuitem"
                                                class="block rounded-lg px-2 py-1.5 text-xs font-medium hover:bg-[#FAF6EF]"
                                                @click="open = false">
                                                Order details
                                            </a>
                                            <button type="button"
                                                role="menuitem"
                                                class="block w-full rounded-lg px-2 py-1.5 text-left text-xs font-medium hover:bg-[#FAF6EF]"
                                                @click="
                                                    open = false;
                                                    $wire.fillOrderConfirmMessage({{ $recentOrder->id }});
                                                ">
                                                Order confirm msg
                                            </button>
                                            <button type="button"
                                                role="menuitem"
                                                class="block w-full rounded-lg px-2 py-1.5 text-left text-xs font-medium hover:bg-[#FAF6EF]"
                                                @click="
                                                    open = false;
                                                    $wire.openCustomerInvoicePreview({{ $recentOrder->id }});
                                                ">
                                                Customer invoice
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if ($mappingField !== 'product')
                        @if ($hasOlderMessages && ! $threadHistoryExpanded)
                            <button type="button"
                                wire:click="loadOlderThreadHistory"
                                class="mt-1.5 text-[11px] font-medium text-[#8C8474] underline-offset-2 hover:text-[#C9A227] hover:underline">
                                load older messages
                            </button>
                        @elseif ($threadHistoryExpanded)
                            <p class="mt-1.5 text-[10px] text-[#8C8474]">Showing full conversation history</p>
                        @endif
                    @endif
                    @foreach ($imageMatchNotices as $notice)
                        <p class="mt-1.5 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-[11px] leading-snug text-amber-900"
                            wire:key="image-match-notice-{{ $loop->index }}"
                            role="status">
                            {{ $notice['message'] }}
                            @if (! empty($notice['action_url']))
                                <a href="{{ $notice['action_url'] }}" wire:navigate class="ml-1 font-semibold text-[#8A6D12] underline underline-offset-2 hover:text-[#1E1E1E]">{{ $notice['action_label'] }} →</a>
                            @endif
                        </p>
                    @endforeach
                    @if (collect($inboundImageMatchState)->contains(fn (array $row): bool => ($row['status'] ?? null) === 'pending'))
                        {{-- Re-read results even if the browser queue never reports back; stalled photos turn into errors server-side. --}}
                        <div wire:poll.10s="refreshInboundImageMatches" class="hidden" aria-hidden="true"></div>
                    @endif
                </div>

                @if ($orderPanelOpen && $selectedConversation->draftOrder)
                    @php $draft = $selectedConversation->draftOrder; @endphp
                    <div class="absolute left-0 right-0 top-[3.25rem] z-20 mx-2 max-h-[40%] overflow-y-auto rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/95 px-3 py-2.5 text-xs text-[#6B6459] shadow-lg backdrop-blur xl:top-[3.5rem] xl:mx-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 space-y-0.5">
                                <p class="font-semibold text-[#1E1E1E]">
                                    <a href="{{ route('admin.orders.show', $draft) }}" class="text-[#315AA9] hover:underline">
                                        {{ $draft->order_number }}
                                    </a>
                                    <span class="font-normal text-[#8C8474]">draft</span>
                                </p>
                                <p class="truncate">{{ $draft->name ?: '—' }} · {{ $draft->phone ?: '—' }}</p>
                                <p class="truncate">{{ $draft->address ?: 'No address yet' }}</p>
                                @if ($draft->items->isNotEmpty())
                                    <p class="truncate">
                                        {{ $draft->items->pluck('name')->filter()->take(2)->implode(', ') }}
                                        @if ($draft->items->count() > 2)
                                            +{{ $draft->items->count() - 2 }}
                                        @endif
                                    </p>
                                @endif
                            </div>
                            <div class="flex shrink-0 items-start gap-2">
                                <a href="{{ route('admin.orders.edit', $draft) }}"
                                    class="font-semibold text-[#C9A227] hover:underline">
                                    Edit
                                </a>
                                <button type="button"
                                    wire:click="toggleOrderPanel"
                                    class="text-[10px] font-semibold text-[#8C8474] hover:text-[#1E1E1E]"
                                    aria-label="Close order panel">
                                    Close
                                </button>
                            </div>
                        </div>
                        <p class="mt-1.5 text-[10px] text-[#8C8474]">
                            Right-click or long-press a message → Add to order fields.
                            Select text first to map only that snippet (name, address, phone).
                        </p>
                    </div>
                @endif

                <div
                    wire:key="thread-{{ $selectedConversation->id }}"
                    data-inbox-thread-scroller
                    wire:loading.class="opacity-70"
                    wire:target="selectConversation,loadOlderThreadHistory"
                    x-data="{
                        stick: true,
                        threshold: 96,
                        lastCount: 0,
                        init() {
                            this.lastCount = this.$el.querySelectorAll('[data-inbox-msg]').length;
                            this.scrollBottom();
                            const obs = new MutationObserver(() => {
                                const count = this.$el.querySelectorAll('[data-inbox-msg]').length;
                                if (count === this.lastCount) {
                                    return;
                                }
                                this.lastCount = count;
                                if (this.stick) {
                                    this.$nextTick(() => this.scrollBottom());
                                }
                            });
                            obs.observe(this.$el, { childList: true, subtree: true });
                            this.$el.addEventListener('load', (e) => {
                                if (e.target.tagName === 'IMG' && this.stick) {
                                    this.scrollBottom();
                                }
                            }, true);
                        },
                        onScroll() {
                            const el = this.$el;
                            this.stick = el.scrollHeight - el.scrollTop - el.clientHeight < this.threshold;
                        },
                        scrollBottom() {
                            this.$el.scrollTop = this.$el.scrollHeight;
                        },
                    }"
                    @scroll.passive="onScroll()"
                    class="min-h-0 flex-1 overflow-y-auto space-y-2 px-3 py-3 xl:px-4 xl:py-4">
                    @foreach ($selectedConversation->messages as $messageRow)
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
                                                class="h-12 w-12 object-contain select-none"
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
                    @endforeach

                    <div wire:ignore data-inbox-pending-dots-host>
                        <div
                            data-inbox-pending-dots
                            hidden
                            aria-hidden="true"
                            aria-live="polite"
                            aria-label="Sending"
                            class="flex w-full justify-end"
                        >
                            <div class="inbox-pending-dots-bubble">
                                <span class="inbox-pending-dots" aria-hidden="true">
                                    <span></span><span></span><span></span>
                                </span>
                            </div>
                        </div>
                        <div
                            data-inbox-failed-send
                            hidden
                            aria-hidden="true"
                            class="flex w-full justify-end"
                        >
                            <div class="inbox-failed-send-bubble">
                                <p data-inbox-failed-send-message class="text-left text-sm leading-relaxed">Couldn't send</p>
                                <div class="mt-1.5 flex items-center gap-3 text-[11px] font-semibold">
                                    <button type="button" data-inbox-failed-send-retry class="underline decoration-white/50 underline-offset-2">Retry</button>
                                    <button type="button" data-inbox-failed-send-dismiss class="text-white/80">Remove</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if ($this->isSendingInOpenThread())
                        <div class="flex w-full justify-end" wire:key="pending-outbound" data-inbox-pending-outbound>
                            <div class="max-w-[82%] rounded-2xl rounded-br-md bg-[#C9A227]/80 px-3 py-2 text-sm text-white shadow-sm sm:max-w-[70%]">
                                @if (filled($pendingReplyText))
                                    <p class="whitespace-pre-wrap break-words leading-relaxed">{{ $pendingReplyText }}</p>
                                @endif
                                @if ($pendingReplyImages !== [])
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        @foreach ($pendingReplyImages as $pendingImage)
                                            <img src="{{ $pendingImage->temporaryUrl() }}" alt="" class="max-h-32 max-w-[7.5rem] rounded-xl object-cover">
                                        @endforeach
                                    </div>
                                @endif
                                <p class="mt-1 text-[10px] font-medium text-white/80">Sending…</p>
                            </div>
                        </div>
                    @endif

                    @if ($this->isFailedInOpenThread())
                        <div class="flex w-full justify-end" wire:key="failed-outbound" data-inbox-failed-outbound>
                            <div class="max-w-[82%] rounded-2xl rounded-br-md bg-[#C9A227]/70 px-3 py-2 text-sm text-white shadow-sm sm:max-w-[70%]">
                                @if (filled($failedReplyText))
                                    <p class="whitespace-pre-wrap break-words leading-relaxed">{{ $failedReplyText }}</p>
                                @endif
                                @if ($failedReplyImages !== [])
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        @foreach ($failedReplyImages as $failedImage)
                                            <img src="{{ $failedImage->temporaryUrl() }}" alt="" class="max-h-32 max-w-[7.5rem] rounded-xl object-cover">
                                        @endforeach
                                    </div>
                                @endif
                                <p class="mt-1 text-[10px] font-medium text-white/90">Couldn't send</p>
                                @if (filled($failedOutboundError))
                                    <p class="mt-0.5 text-[10px] text-white/70">{{ $failedOutboundError }}</p>
                                @endif
                                <div class="mt-1.5 flex items-center gap-3 text-[11px] font-semibold">
                                    <button type="button" wire:click="retryFailedOutbound" class="underline decoration-white/50 underline-offset-2">Retry</button>
                                    <button type="button" wire:click="dismissFailedOutbound" class="text-white/80">Remove</button>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                <div
                    data-inbox-composer
                    class="shrink-0 border-t border-[#E7DFCF] bg-white px-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-2.5 xl:px-4 xl:py-3">
                    @if ($error)
                        <p class="mb-2 text-xs text-rose-600">{{ $error }}</p>
                    @endif

                    @if ($replyToMessage)
                        <div class="mb-2 flex items-start justify-between gap-3 rounded-2xl border border-[#E7DFCF] bg-[#FAF6EF] px-3 py-2">
                            <a href="#inbox-msg-{{ $replyToMessage->id }}"
                                class="flex min-w-0 flex-1 items-center gap-2 text-left no-underline"
                                data-inbox-quote-target="{{ $replyToMessage->id }}">
                                @if ($replyToMessage->isImageAttachment())
                                    <img src="{{ $replyToMessage->staffMediaUrl() }}" alt="" class="h-10 w-10 shrink-0 rounded-lg object-cover" loading="lazy">
                                @elseif ($replyToMessage->isVideoAttachment())
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-[#1E1E1E] text-white" aria-hidden="true">▶</span>
                                @elseif ($replyToMessage->isAudioAttachment())
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-[#E7DFCF] text-[#1E1E1E]" aria-hidden="true">♪</span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block text-[11px] font-semibold text-[#6B6459]">Replying to</span>
                                    <span class="inbox-msg-body block truncate text-xs text-[#1E1E1E]">{{ $replyToMessage->previewText(120) }}</span>
                                </span>
                            </a>
                            <button type="button" wire:click="clearReplyTo" class="shrink-0 text-xs text-[#8C8474] hover:text-[#1E1E1E]">
                                Cancel
                            </button>
                        </div>
                    @endif

                    @if ($replyImages !== [])
                        <div class="mb-2 rounded-2xl border border-[#E7DFCF] bg-[#FAF6EF] px-3 py-2">
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <p class="text-[11px] font-semibold text-[#6B6459]">Tap a photo to edit before sending</p>
                                <button type="button" wire:click="clearReplyImages" class="text-xs text-[#8C8474] hover:text-[#1E1E1E]">
                                    Clear
                                </button>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @foreach ($replyImages as $index => $image)
                                    @php
                                        $composerPreviewUrl = $this->composerImagePreviewUrl($image);
                                        $composerImageEditable = $this->isEditableComposerImage($image);
                                    @endphp
                                    <div class="relative" wire:key="reply-image-{{ $index }}-{{ method_exists($image, 'getFilename') ? $image->getFilename() : $index }}">
                                        @if ($composerImageEditable)
                                            <button type="button"
                                                wire:click="openComposerImageEdit({{ $index }})"
                                                title="Edit photo"
                                                aria-label="Edit photo"
                                                class="group relative block overflow-hidden rounded-xl">
                                                @if ($composerPreviewUrl)
                                                    <img src="{{ $composerPreviewUrl }}" alt="" class="h-20 w-20 object-cover">
                                                @else
                                                    <span class="flex h-20 w-20 items-center justify-center bg-[#E7DFCF] text-[10px] font-semibold text-[#6B6459]">Photo</span>
                                                @endif
                                                <span class="absolute inset-x-0 bottom-0 flex items-center justify-center gap-1 bg-black/50 py-0.5 text-[10px] font-semibold text-white">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3" aria-hidden="true">
                                                        <path d="M2.695 14.763l-1.262 3.154a.5.5 0 00.65.65l3.155-1.262a4 4 0 001.343-.885L17.5 5.5a2.121 2.121 0 00-3-3L3.58 13.42a4 4 0 00-.885 1.343z"/>
                                                    </svg>
                                                    Edit
                                                </span>
                                            </button>
                                        @elseif ($composerPreviewUrl)
                                            <img src="{{ $composerPreviewUrl }}" alt="" class="h-20 w-20 rounded-xl object-cover">
                                        @endif
                                        <button type="button"
                                            wire:click="removeReplyImage({{ $index }})"
                                            class="absolute -right-1.5 -top-1.5 inline-flex h-5 w-5 items-center justify-center rounded-full bg-[#1E1E1E] text-[10px] font-bold text-white hover:bg-rose-600"
                                            title="Remove image"
                                            aria-label="Remove image">
                                            ×
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    @error('replyImages')
                        <p class="mb-2 text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                    @error('replyImages.*')
                        <p class="mb-2 text-xs text-rose-600">{{ $message }}</p>
                    @enderror

                    @if ($bulkPricedImageTargets !== [])
                        <div class="mb-2 flex items-center gap-1.5 overflow-x-auto pb-0.5">
                            <button type="button"
                                data-inbox-priced-image-send-all
                                data-inbox-priced-image-targets='@json($bulkPricedImageTargets)'
                                wire:click="sendUnrepliedPricedImages"
                                wire:loading.attr="disabled"
                                wire:target="sendUnrepliedPricedImages"
                                class="shrink-0 rounded-full border border-[#C9A227] bg-[#C9A227] px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-[#b8911f] disabled:opacity-60"
                                title="Send priced images for every unreplied photo matching above 84%">
                                <span data-inbox-priced-image-send-all-label>Send priced images</span>
                                <span class="tabular-nums">({{ count($bulkPricedImageTargets) }})</span>
                            </button>
                        </div>
                    @endif

                    <div class="flex min-w-0 max-w-full items-center gap-1.5 max-xl:gap-2 xl:gap-2">
                        <label
                            class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full border border-[#E0D6C2] bg-[#FAF6EF] text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227] xl:h-11 xl:w-11"
                            title="Attach images"
                            x-data="{
                                busy: false,
                                async resizeFile(file) {
                                    if (!file || file.type === 'image/gif' || file.size <= 350 * 1024) {
                                        return file;
                                    }
                                    try {
                                        const url = URL.createObjectURL(file);
                                        const img = await new Promise((resolve, reject) => {
                                            const el = new Image();
                                            el.onload = () => resolve(el);
                                            el.onerror = reject;
                                            el.src = url;
                                        });
                                        URL.revokeObjectURL(url);
                                        const maxDim = 1600;
                                        let w = img.naturalWidth || img.width;
                                        let h = img.naturalHeight || img.height;
                                        if (w > maxDim || h > maxDim) {
                                            if (w >= h) {
                                                h = Math.round((h * maxDim) / w);
                                                w = maxDim;
                                            } else {
                                                w = Math.round((w * maxDim) / h);
                                                h = maxDim;
                                            }
                                        }
                                        const canvas = document.createElement('canvas');
                                        canvas.width = w;
                                        canvas.height = h;
                                        const ctx = canvas.getContext('2d');
                                        ctx.fillStyle = '#FFFFFF';
                                        ctx.fillRect(0, 0, w, h);
                                        ctx.drawImage(img, 0, 0, w, h);
                                        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.84));
                                        if (!blob || blob.size >= file.size) {
                                            return file;
                                        }
                                        const baseName = (file.name || 'image').replace(/\.[^.]+$/, '');
                                        return new File([blob], baseName + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                                    } catch (e) {
                                        return file;
                                    }
                                },
                                async handleFiles(event) {
                                    const files = Array.from(event.target.files || []);
                                    event.target.value = '';
                                    if (!files.length) return;
                                    this.busy = true;
                                    try {
                                        const resized = [];
                                        for (const f of files) {
                                            resized.push(await this.resizeFile(f));
                                        }
                                        $wire.uploadMultiple(
                                            'replyImages',
                                            resized,
                                            () => { this.busy = false; },
                                            () => { this.busy = false; $wire.reportReplyImageUploadError(); }
                                        );
                                    } catch (e) {
                                        this.busy = false;
                                        $wire.reportReplyImageUploadError();
                                    }
                                }
                            }"
                            :class="busy ? 'opacity-50 pointer-events-none' : ''"
                        >
                            <input type="file" class="hidden" accept="image/jpeg,image/png,image/webp,image/gif" multiple @change="handleFiles($event)">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                                <path fill-rule="evenodd" d="M1 5.25A2.25 2.25 0 0 1 3.25 3h13.5A2.25 2.25 0 0 1 19 5.25v9.5A2.25 2.25 0 0 1 16.75 17H3.25A2.25 2.25 0 0 1 1 14.75v-9.5Zm4.78 1.47a.75.75 0 0 0-1.06 1.06l2.5 2.5a.75.75 0 0 0 1.06 0l1.72-1.72 3.22 3.22a.75.75 0 1 0 1.06-1.06l-3.75-3.75a.75.75 0 0 0-1.06 0L7.28 8.72 5.78 7.22Z" clip-rule="evenodd" />
                            </svg>
                        </label>
                        <button type="button"
                            wire:click="openComposerProductPicker"
                            @click="window.__inboxPickerClosed = false"
                            title="Send product (images, link, price)"
                            aria-label="Send product"
                            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-[#E0D6C2] bg-[#FAF6EF] text-sm font-bold text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227] xl:h-11 xl:w-11">
                            +P
                        </button>
                        @if (! empty($categoryReplyNotes))
                            <div
                                data-inbox-category-notes
                                x-data="{ open: false }"
                                @click.outside="open = false"
                                @keydown.escape.window="open = false"
                                class="relative shrink-0"
                            >
                                <button type="button"
                                    @click="open = ! open"
                                    :aria-expanded="open ? 'true' : 'false'"
                                    title="Category quick notes"
                                    aria-label="Category quick notes"
                                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-[#E0D6C2] bg-[#FAF6EF] text-[#6B6459] transition hover:border-[#C9A227] hover:text-[#C9A227] xl:h-11 xl:w-11"
                                    :class="open ? 'border-[#C9A227] bg-white text-[#C9A227]' : ''">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M4.5 2A2.5 2.5 0 0 0 2 4.5v3.879a2.5 2.5 0 0 0 .732 1.767l7.5 7.5a2.5 2.5 0 0 0 3.536 0l3.878-3.878a2.5 2.5 0 0 0 0-3.536l-7.5-7.5A2.5 2.5 0 0 0 8.38 2H4.5ZM5 6a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                                <div
                                    x-show="open"
                                    x-cloak
                                    x-transition.opacity.duration.120ms
                                    class="absolute bottom-full -left-24 z-30 mb-2 max-h-64 w-72 max-w-[calc(100vw-2rem)] overflow-y-auto rounded-2xl border border-[#E0D6C2] bg-white p-2 shadow-xl sm:left-0"
                                >
                                    @foreach ($categoryReplyNotes as $group)
                                        <div class="mb-1.5 last:mb-0">
                                            <div class="px-2 py-1 text-[10px] font-semibold uppercase tracking-wide text-[#8C8474]">
                                                {{ $group['category'] }}
                                            </div>
                                            <div class="space-y-1">
                                                @foreach ($group['bullets'] as $bullet)
                                                    <button type="button"
                                                        @click="$wire.set('replyText', ($wire.replyText ? $wire.replyText + '\n' : '') + @js($bullet)); open = false"
                                                        class="block w-full rounded-xl px-2.5 py-2 text-left text-xs leading-snug text-[#1E1E1E] transition hover:bg-[#FAF6EF]">
                                                        {{ $bullet }}
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        <div class="min-w-0 flex-1 self-center">
                            @if ($selectedConversation && ! $selectedConversation->isWithinMessagingWindow())
                                <button type="button"
                                    wire:click="sendDeliveryFailedNotification"
                                    wire:loading.attr="disabled"
                                    wire:target="sendDeliveryFailedNotification"
                                    class="mb-1.5 block text-left text-xs font-semibold text-[#C9A227] underline underline-offset-2 hover:text-[#a8841b] disabled:opacity-60">
                                    <span wire:loading.remove wire:target="sendDeliveryFailedNotification">Send delivery failed notification</span>
                                    <span wire:loading wire:target="sendDeliveryFailedNotification">Sending delivery failed notification…</span>
                                </button>
                            @endif
                            <div wire:loading wire:target="replyImages" class="mb-1 text-[11px] text-[#8C8474]">Uploading images…</div>
                            @php
                                $replyRows = max(1, min(8, substr_count((string) $replyText, "\n") + 1));
                                $queuedForThread = $this->queuedOutboundForOpenThread();
                                $failedBgForThread = $this->backgroundFailedSendsForOpenThread();
                            @endphp
                            @if ($failedBgForThread !== [])
                                <div class="mb-1.5 space-y-1">
                                    @foreach ($failedBgForThread as $failedItem)
                                        <div wire:key="failed-bg-outbound-{{ $failedItem['id'] }}"
                                            class="flex items-center justify-between gap-2 rounded-xl border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-[11px] text-rose-900">
                                            <div class="min-w-0">
                                                <p class="truncate"><span class="font-semibold">Failed:</span> {{ $failedItem['text'] }}</p>
                                                <p class="truncate text-[10px] text-rose-700">{{ $failedItem['error'] }}</p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-2">
                                                <button type="button"
                                                    wire:click="retryBackgroundFailedSend('{{ $failedItem['id'] }}')"
                                                    class="font-semibold text-rose-800 underline">
                                                    Retry
                                                </button>
                                                <button type="button"
                                                    wire:click="dismissBackgroundFailedSend('{{ $failedItem['id'] }}')"
                                                    class="font-semibold text-rose-600 hover:underline">
                                                    Remove
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            @if ($queuedForThread !== [])
                                <div class="mb-1.5 space-y-1">
                                    @foreach ($queuedForThread as $queuedItem)
                                        <div wire:key="queued-outbound-{{ $queuedItem['id'] }}"
                                            class="flex items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50/80 px-2.5 py-1 text-[11px] text-amber-900">
                                            <span class="min-w-0 truncate">
                                                <span class="font-semibold">Queued:</span> {{ $queuedItem['text'] }}
                                            </span>
                                            <button type="button"
                                                wire:click="removeQueuedOutbound('{{ $queuedItem['id'] }}')"
                                                class="shrink-0 font-semibold text-amber-800 hover:underline">
                                                Remove
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            <div class="relative min-w-0">
                            <textarea
                                data-inbox-reply-text
                                wire:key="inbox-reply-text"
                                wire:model="replyText"
                                rows="{{ $replyRows }}"
                                placeholder="{{ $replyToMessage ? 'Write a reply…' : 'Message…' }}"
                                class="block w-full min-w-0 min-h-10 resize-none rounded-2xl border border-[#E0D6C2] bg-[#FAF6EF] py-2 pl-4 pr-12 text-sm leading-5 focus:border-[#C9A227] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#C9A227] xl:min-h-11 xl:py-2.5 xl:pr-4"
                                wire:keydown.enter.exact.prevent="sendReply({{ $selectedConversation->id }})"
                                x-on:keydown.enter.exact="window.__inboxClearComposer?.()"
                                title="Enter to send · Shift+Enter for a new line"
                            ></textarea>
                            <button type="button"
                                wire:click="sendReply({{ $selectedConversation->id }})"
                                wire:loading.attr="disabled"
                                wire:target="sendReply"
                                x-on:pointerdown.prevent
                                x-on:click="window.__inboxClearComposer?.()"
                                data-inbox-keep-composer-focus
                                class="absolute right-1.5 top-1/2 inline-flex h-8 w-8 shrink-0 -translate-y-1/2 items-center justify-center rounded-full bg-[#C9A227] text-white hover:bg-[#b89220] disabled:opacity-60 xl:hidden"
                                aria-label="Send">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                    <path d="M3.105 2.288a.75.75 0 0 0-.826.95l1.414 4.926A1.5 1.5 0 0 0 5.135 9.25h6.115a.75.75 0 0 1 0 1.5H5.135a1.5 1.5 0 0 0-1.442 1.086l-1.414 4.926a.75.75 0 0 0 .826.95 28.897 28.897 0 0 0 15.293-7.154.75.75 0 0 0 0-1.115A28.897 28.897 0 0 0 3.105 2.288Z" />
                                </svg>
                            </button>
                            </div>
                        </div>
                        <button type="button"
                            wire:click="sendReply({{ $selectedConversation->id }})"
                            wire:loading.attr="disabled"
                            wire:target="sendReply"
                            x-on:pointerdown.prevent
                            x-on:click="window.__inboxClearComposer?.()"
                            data-inbox-keep-composer-focus
                            class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#C9A227] text-white hover:bg-[#b89220] disabled:opacity-60 xl:inline-flex"
                            aria-label="Send">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                                <path d="M3.105 2.288a.75.75 0 0 0-.826.95l1.414 4.926A1.5 1.5 0 0 0 5.135 9.25h6.115a.75.75 0 0 1 0 1.5H5.135a1.5 1.5 0 0 0-1.442 1.086l-1.414 4.926a.75.75 0 0 0 .826.95 28.897 28.897 0 0 0 15.293-7.154.75.75 0 0 0 0-1.115A28.897 28.897 0 0 0 3.105 2.288Z" />
                            </svg>
                        </button>
                    </div>
                </div>
                </div>
            @else
                <div class="flex flex-1 items-center justify-center bg-white px-4 py-16 text-center text-sm text-[#8C8474] xl:rounded-2xl">
                    @if ($conversations->isEmpty())
                        Once a Messenger webhook arrives, conversations will appear in the list.
                    @else
                        Select a conversation to read and reply.
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($mappingField === 'product' && $mappingMessage)
        {{-- x-data required so Livewire @teleport (Alpine x-teleport) actually mounts to body --}}
        <div x-data="{ open: true }" wire:key="product-map-teleport-{{ $mappingMessage->id }}">
            @teleport('body')
                <div
                    x-show="open"
                    data-inbox-product-map-modal
                    wire:key="product-map-modal-{{ $mappingMessage->id }}"
                    @click.self="open = false"
                    @keydown.escape.window="if (open) { open = false; $wire.closeMessageMapMenu(); }"
                    wire:click.self="closeMessageMapMenu"
                    class="fixed inset-0 flex items-end justify-center overflow-y-auto overscroll-contain bg-black/50 p-0 sm:items-center sm:p-4"
                    style="z-index: 100000;"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="inbox-product-map-title"
                >
                    <div
                        class="relative flex w-full max-w-xl flex-col overflow-hidden rounded-t-2xl border border-[#E7DFCF] bg-white shadow-2xl sm:rounded-2xl"
                        style="max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); max-height: calc(100svh - 1rem); min-height: 0;"
                        @click.stop
                    >
                        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#E7DFCF] px-4 py-3">
                            <div class="min-w-0">
                                <h3 id="inbox-product-map-title" class="text-base font-semibold text-[#1E1E1E]">
                                    {{ $mappingMode === 'tag' ? 'Tag product on photo' : 'Add product to order' }}
                                </h3>
                                <p class="mt-0.5 text-xs text-[#8C8474]">
                                    @if ($mappingMode === 'tag')
                                        Search the catalog{{ $mappingMessage->isImageAttachment() ? ', or crop the chat image to match' : '' }}. You can send a priced image or add it to the order after tagging.
                                    @else
                                        Search the catalog{{ $mappingMessage->isImageAttachment() ? ', or crop the chat image to match' : '' }}.
                                    @endif
                                </p>
                            </div>
                            <button type="button" @click="open = false" wire:click="closeMessageMapMenu" class="text-2xl leading-none text-[#8C8474] hover:text-[#1E1E1E]" aria-label="Close">&times;</button>
                        </div>

                        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-4" style="-webkit-overflow-scrolling: touch;">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Search products</label>
                                <input type="search"
                                    wire:model.live.debounce.250ms="mappingProductSearch"
                                    placeholder="Name, SKU, or price…"
                                    class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                    aria-label="Search products">
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    <select wire:model.live="mappingProductCategory"
                                        class="w-full rounded-xl border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                        aria-label="Filter by category">
                                        <option value="">All categories</option>
                                        @foreach ($mappingProductCategories as $category)
                                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                    <select wire:model.live="mappingProductStock"
                                        class="w-full rounded-xl border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                        aria-label="Filter by stock">
                                        <option value="">Any stock</option>
                                        <option value="in">In stock</option>
                                        <option value="out">Out of stock</option>
                                    </select>
                                    <input type="text"
                                        wire:model.live.debounce.250ms="mappingProductPriceMin"
                                        inputmode="numeric"
                                        placeholder="Min price"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                        aria-label="Minimum price">
                                    <input type="text"
                                        wire:model.live.debounce.250ms="mappingProductPriceMax"
                                        inputmode="numeric"
                                        placeholder="Max price"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                        aria-label="Maximum price">
                                </div>
                                @if ($mappingProductSuggestions !== [])
                                    <p class="mt-2 text-[11px] font-medium text-[#8C8474]">
                                        {{ count($mappingProductSuggestions) }} {{ count($mappingProductSuggestions) === 1 ? 'product' : 'products' }} found
                                    </p>
                                @endif
                                <div class="mt-1.5 max-h-60 space-y-1.5 overflow-y-auto overscroll-contain sm:max-h-64">
                                    @forelse ($mappingProductSuggestions as $suggestion)
                                        <button type="button"
                                            wire:click="chooseMappingProduct({{ $suggestion['id'] }})"
                                            class="flex w-full items-center gap-2.5 rounded-xl border border-[#EFE7D6] px-2.5 py-2 text-left hover:border-[#C9A227] hover:bg-[#FAF6EF]">
                                            @if (! empty($suggestion['image_url']))
                                                <img src="{{ $suggestion['image_url'] }}" alt="" class="h-11 w-11 shrink-0 rounded-lg object-cover bg-[#FAF6EF]">
                                            @else
                                                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] text-[10px] text-[#8C8474]">No img</div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-medium text-[#1E1E1E]">{{ $suggestion['name'] }}</p>
                                                <p class="truncate text-[11px] text-[#8C8474]">
                                                    {{ $suggestion['sku'] ?? '—' }}
                                                    · ৳{{ number_format($suggestion['price']) }}
                                                    @if (isset($suggestion['stock_quantity']))
                                                        · Stock {{ $suggestion['stock_quantity'] }}
                                                    @endif
                                                </p>
                                            </div>
                                        </button>
                                    @empty
                                        @if ($this->mappingProductSearchIsActive())
                                            <p class="text-xs text-[#8C8474]">No products match that search.</p>
                                        @elseif ($mappingMode !== 'tag' && ! $mappingMessage->isImageAttachment())
                                            <button type="button"
                                                wire:click="applyMapField('product')"
                                                class="w-full rounded-xl border border-dashed border-[#E0D6C2] px-3 py-2 text-left text-xs text-[#6B6459] hover:border-[#C9A227]">
                                                Use message text as unmatched product
                                            </button>
                                        @else
                                            <p class="text-xs text-[#8C8474]">Type at least 2 characters, pick a category, filter by stock, or set a price range.</p>
                                        @endif
                                    @endforelse
                                </div>
                            </div>

                            @if ($mappingMessage->isImageAttachment())
                                <div
                                    wire:ignore
                                    x-data="inboxProductCrop(@js(route('admin.inbox.media', $mappingMessage)), @js(route('admin.inbox.crop-suggestion', $mappingMessage)))"
                                    class="rounded-xl border border-[#E7DFCF] bg-[#FAF6EF] p-3"
                                >
                                    <p class="mb-2 text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Crop chat image</p>
                                    <div
                                        data-inbox-cropper-stage
                                        class="relative overflow-hidden rounded-lg bg-black/5 p-2"
                                        style="height: min(52vh, 26rem); max-height: min(52vh, 26rem); touch-action: none; overscroll-behavior: none;"
                                    >
                                        <img
                                            x-ref="cropImage"
                                            src="{{ route('admin.inbox.media', $mappingMessage) }}"
                                            alt="Chat image"
                                            class="block max-w-full"
                                            draggable="false"
                                        >
                                    </div>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <button type="button" @click="rotate(-90)" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">↺</button>
                                        <button type="button" @click="rotate(90)" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">↻</button>
                                        <button type="button" @click="resetCrop()" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">Reset</button>
                                        <button type="button"
                                            x-show="suggestion"
                                            x-cloak
                                            @click="applyAutoCrop()"
                                            class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">
                                            Auto-detect
                                        </button>
                                        <button type="button"
                                            @click="findMatch()"
                                            :disabled="busy"
                                            class="ml-auto rounded-full bg-[#C9A227] px-3 py-1 text-[11px] font-semibold text-white hover:bg-[#b89220] disabled:opacity-60">
                                            <span x-show="!busy">Find match</span>
                                            <span x-show="busy" x-cloak>Matching…</span>
                                        </button>
                                    </div>
                                    <p x-show="error" x-text="error" class="mt-2 text-xs text-rose-600" x-cloak></p>
                                </div>
                            @endif

                            @if ($mappingImageMatchError)
                                <p class="text-xs text-rose-600">{{ $mappingImageMatchError }}</p>
                            @endif

                            @if ($mappingImageMatches !== [])
                                <div class="space-y-2">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Image matches</p>
                                    @foreach ($mappingImageMatches as $match)
                                        <div wire:key="inbox-image-match-{{ $match['product_id'] }}" class="flex items-center gap-2.5 rounded-xl border border-[#E7DFCF] p-2.5">
                                            @if ($match['image_url'])
                                                <img src="{{ $match['image_url'] }}" alt="" class="h-12 w-12 shrink-0 rounded-lg object-cover bg-[#FAF6EF]">
                                            @else
                                                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] text-[10px] text-[#8C8474]">No img</div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-medium">{{ $match['name'] }}</p>
                                                <p class="text-[11px] text-[#8C8474]">
                                                    {{ $match['sku'] ?: '—' }} · ৳{{ number_format($match['price']) }}
                                                </p>
                                                <p class="text-[11px] font-semibold text-emerald-700">{{ number_format($match['match_percent'], 1) }}% match</p>
                                            </div>
                                            <button type="button"
                                                wire:click="selectMappingImageMatch({{ $match['product_id'] }})"
                                                class="shrink-0 rounded-lg bg-[#C9A227] px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-[#b89220]">
                                                {{ $mappingMode === 'tag' ? 'Tag' : 'Add' }}
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endteleport
        </div>
    @endif

    @php
        $composerEditImage = $composerImageEditIndex !== null
            ? ($replyImages[$composerImageEditIndex] ?? null)
            : null;
        $composerEditUrl = $composerEditImage ? $this->composerImagePreviewUrl($composerEditImage) : null;
        $imageEditMode = ($imageEditMessage && $imageEditMessage->isImageAttachment())
            ? 'send'
            : ($composerEditUrl ? 'composer' : null);
        $imageEditSrc = $imageEditMode === 'send'
            ? route('admin.inbox.media', $imageEditMessage)
            : $composerEditUrl;
        $closeImageEditAction = $imageEditMode === 'composer' ? 'closeComposerImageEdit' : 'closeImageEdit';
        $imageEditKey = $imageEditMode === 'send'
            ? 'send-'.$imageEditMessage->id
            : 'composer-'.$composerImageEditIndex.'-'.(
                is_object($composerEditImage) && method_exists($composerEditImage, 'getFilename')
                    ? $composerEditImage->getFilename()
                    : 'file'
            );
    @endphp
    @if ($imageEditSrc)
        <div x-data="{ open: true }" wire:key="image-edit-teleport-{{ $imageEditKey }}">
            @teleport('body')
                <div
                    x-show="open"
                    data-inbox-image-edit-modal
                    data-inbox-image-edit-mode="{{ $imageEditMode }}"
                    wire:key="image-edit-modal-{{ $imageEditKey }}"
                    @click.self="open = false"
                    @keydown.escape.window="if (open) { open = false; $wire.{{ $closeImageEditAction }}(); }"
                    wire:click.self="{{ $closeImageEditAction }}"
                    class="fixed inset-0 flex items-end justify-center overflow-y-auto overscroll-contain bg-black/50 p-0 sm:items-center sm:p-4"
                    style="z-index: 100000;"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="inbox-image-edit-title"
                >
                    <div
                        class="relative flex w-full max-w-3xl flex-col overflow-hidden rounded-t-2xl border border-[#E7DFCF] bg-white shadow-2xl sm:rounded-2xl"
                        style="max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); max-height: calc(100svh - 1rem); min-height: 0;"
                        @click.stop
                        wire:ignore.self
                        x-data="inboxImageEdit(@js($imageEditSrc), @js($this->getId()), @js($imageEditMode))"
                    >
                        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#E7DFCF] px-4 py-3">
                            <div class="min-w-0">
                                <h3 id="inbox-image-edit-title" class="text-base font-semibold text-[#1E1E1E]">
                                    {{ $imageEditMode === 'composer' ? 'Edit photo' : 'Edit & send image' }}
                                </h3>
                                <p class="mt-0.5 text-xs text-[#8C8474]">
                                    {{ $imageEditMode === 'composer'
                                        ? 'Crop, rotate, or add text, then save. Send from the composer when you are ready.'
                                        : 'Crop, add text, then send back to the customer.' }}
                                </p>
                            </div>
                            <button type="button" @click="open = false" wire:click="{{ $closeImageEditAction }}" class="text-2xl leading-none text-[#8C8474] hover:text-[#1E1E1E]" aria-label="Close">&times;</button>
                        </div>

                        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-4" style="-webkit-overflow-scrolling: touch;">
                            <div
                                data-inbox-cropper-stage
                                class="relative overflow-hidden rounded-lg bg-black/5 p-2"
                                style="height: min(42vh, 22rem); max-height: min(42vh, 22rem); touch-action: none; overscroll-behavior: none;"
                            >
                                <img
                                    x-ref="editImage"
                                    src="{{ $imageEditSrc }}"
                                    alt="{{ $imageEditMode === 'composer' ? 'Photo to send' : 'Customer image' }}"
                                    class="block max-w-full"
                                    draggable="false"
                                >
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button type="button" @click="rotate(-90)" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">Rotate left</button>
                                <button type="button" @click="rotate(90)" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">Rotate right</button>
                                <button type="button" @click="resetCrop()" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">Reset crop</button>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Text on image</label>
                                    <input type="text"
                                        x-model="overlayText"
                                        maxlength="80"
                                        placeholder="e.g. Available · Tk 2500"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                </div>
                                <div>
                                    <div class="mb-1 flex items-center justify-between gap-2">
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Text size</label>
                                        <span class="text-[11px] font-semibold tabular-nums text-[#6B6459]" x-text="`${overlayTextSize}px`">48px</span>
                                    </div>
                                    <input type="range" min="24" max="240" step="2" x-model.number="overlayTextSize" class="w-full">
                                </div>
                            </div>

                            <div class="flex gap-1.5" role="group" aria-label="Text position">
                                @foreach ([
                                    'top-left' => 'Top left',
                                    'top-right' => 'Top right',
                                    'bottom-left' => 'Bottom left',
                                    'bottom-right' => 'Bottom right',
                                    'center' => 'Center',
                                ] as $value => $label)
                                    <button type="button"
                                        @click="overlayTextPosition = '{{ $value }}'"
                                        title="{{ $label }}"
                                        aria-label="{{ $label }}"
                                        :aria-pressed="overlayTextPosition === '{{ $value }}' ? 'true' : 'false'"
                                        :class="overlayTextPosition === '{{ $value }}'
                                            ? 'border-[#1E1E1E] bg-[#1E1E1E] text-white'
                                            : 'border-[#E0D6C2] bg-white text-[#1E1E1E] hover:bg-[#FAF6EF]'"
                                        class="inline-flex h-9 flex-1 items-center justify-center rounded-lg border transition">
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

                            <div x-show="previewUrl" x-cloak class="rounded-xl border border-[#E7DFCF] bg-[#FAF6EF] p-2">
                                <p class="mb-1 text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Preview</p>
                                <img :src="previewUrl" alt="Edited preview" class="mx-auto max-h-40 rounded-lg object-contain">
                            </div>

                            <p x-show="error" x-text="error" class="text-xs text-rose-600" x-cloak></p>
                        </div>

                        <div class="flex shrink-0 items-center justify-end gap-2 border-t border-[#E7DFCF] px-4 py-3">
                            <button type="button" @click="open = false" wire:click="{{ $closeImageEditAction }}" class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm font-semibold text-[#6B6459]">Cancel</button>
                            <button type="button"
                                @click="sendEdited()"
                                :disabled="busy"
                                class="rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b89220] disabled:opacity-60">
                                @if ($imageEditMode === 'composer')
                                    <span x-show="!busy">Save</span>
                                    <span x-show="busy" x-cloak>Saving…</span>
                                @else
                                    <span x-show="!busy">Send to customer</span>
                                    <span x-show="busy" x-cloak>Sending…</span>
                                @endif
                            </button>
                        </div>
                    </div>
                </div>
            @endteleport
        </div>
    @endif

    @php
        $customerInvoicePreviewOrder = $customerInvoicePreviewOrderId
            ? $recentConversationOrders->firstWhere('id', $customerInvoicePreviewOrderId)
            : null;
        $customerInvoicePreviewUrl = ($customerInvoicePreviewOrder && $customerInvoicePreviewPath)
            ? app(\App\Services\Admin\InboxCustomerInvoiceImageService::class)->publicUrl($customerInvoicePreviewPath)
            : null;
    @endphp
    @if ($customerInvoicePreviewUrl)
        <div x-data="{ open: true }" wire:key="customer-invoice-preview-teleport-{{ $customerInvoicePreviewOrder->id }}">
            @teleport('body')
                <div
                    x-show="open"
                    data-inbox-customer-invoice-preview
                    wire:key="customer-invoice-preview-modal-{{ $customerInvoicePreviewOrder->id }}"
                    @click.self="open = false"
                    @keydown.escape.window="if (open) { open = false; $wire.closeCustomerInvoicePreview(); }"
                    wire:click.self="closeCustomerInvoicePreview"
                    class="fixed inset-0 flex items-end justify-center overflow-y-auto overscroll-contain bg-black/50 p-0 sm:items-center sm:p-4"
                    style="z-index: 100000;"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="inbox-customer-invoice-title"
                >
                    <div
                        class="relative flex w-full max-w-3xl flex-col overflow-hidden rounded-t-2xl border border-[#E7DFCF] bg-white shadow-2xl sm:rounded-2xl"
                        style="max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); max-height: calc(100svh - 1rem); min-height: 0;"
                        @click.stop
                    >
                        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#E7DFCF] px-4 py-3">
                            <div class="min-w-0">
                                <h3 id="inbox-customer-invoice-title" class="text-base font-semibold text-[#1E1E1E]">Customer invoice</h3>
                                <p class="mt-0.5 text-xs text-[#8C8474]">Detailed invoice for order {{ $customerInvoicePreviewOrder->order_number }}.</p>
                            </div>
                            <button type="button" @click="open = false" wire:click="closeCustomerInvoicePreview" class="text-2xl leading-none text-[#8C8474] hover:text-[#1E1E1E]" aria-label="Close">&times;</button>
                        </div>
                        <div class="min-h-0 flex-1 overflow-y-auto bg-[#EDE8DC] p-3" style="-webkit-overflow-scrolling: touch;">
                            <img
                                data-inbox-customer-invoice-image
                                src="{{ $customerInvoicePreviewUrl }}"
                                alt="Customer invoice {{ $customerInvoicePreviewOrder->order_number }}"
                                class="mx-auto block w-full max-w-2xl rounded-lg border border-[#E7DFCF] bg-white shadow-sm"
                            >
                        </div>
                        <div class="flex shrink-0 items-center justify-end gap-2 border-t border-[#E7DFCF] px-4 py-3">
                            <button type="button" @click="open = false" wire:click="closeCustomerInvoicePreview" class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm font-semibold text-[#6B6459]">Cancel</button>
                            <button type="button"
                                wire:click="sendCustomerInvoiceImage"
                                wire:loading.attr="disabled"
                                wire:target="sendCustomerInvoiceImage"
                                class="rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b89220] disabled:opacity-60">
                                <span wire:loading.remove wire:target="sendCustomerInvoiceImage">Send</span>
                                <span wire:loading wire:target="sendCustomerInvoiceImage">Sending…</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endteleport
        </div>
    @endif

    @if ($composerProductPickerOpen || $pricedSendMessage)
        @php
            $productPickerKey = $pricedSendMessage?->id ?? 'composer';
            $productPickerTitle = $pricedSendMessage
                ? 'Send priced product image'
                : 'Send product';
            $productPickerSubtitle = $pricedSendMessage
                ? 'Filter by category or price, then send catalog options as a reply.'
                : 'Search the catalog, then send images, link, price text, or a priced image.';
        @endphp
        <div x-data="{ open: ! window.__inboxPickerClosed }" wire:key="product-picker-teleport-{{ $productPickerKey }}">
            @teleport('body')
                <div
                    x-show="open"
                    data-inbox-product-picker-modal
                    data-inbox-priced-send-modal
                    data-inbox-priced-image-url="{{ route('admin.inbox.send-priced-image') }}"
                    data-inbox-priced-image-wire="{{ $this->getId() }}"
                    data-inbox-priced-image-conversation="{{ $selectedConversationId ?? '' }}"
                    data-inbox-priced-image-reply-to="{{ $pricedSendMessageId ?: $replyToMessageId }}"
                    wire:key="product-picker-modal-{{ $productPickerKey }}"
                    @click.self="open = false; window.__inboxPickerClosed = true"
                    @keydown.escape.window="if (open) { open = false; window.__inboxPickerClosed = true; $wire.closePricedImageSend(); }"
                    wire:click.self="closePricedImageSend"
                    class="fixed inset-0 flex items-end justify-center overflow-y-auto overscroll-contain bg-black/50 p-0 sm:items-center sm:p-4"
                    style="z-index: 100000;"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="inbox-product-picker-title"
                >
                    <div
                        class="relative flex w-full max-w-xl flex-col overflow-hidden rounded-t-2xl border border-[#E7DFCF] bg-white shadow-2xl sm:rounded-2xl"
                        style="max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); max-height: calc(100svh - 1rem); min-height: 0;"
                        @click.stop
                        @mousedown.stop
                    >
                        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#E7DFCF] px-4 py-3">
                            <div class="min-w-0">
                                <h3 id="inbox-product-picker-title" class="text-base font-semibold text-[#1E1E1E]">{{ $productPickerTitle }}</h3>
                                <p class="mt-0.5 text-xs text-[#8C8474]">{{ $productPickerSubtitle }}</p>
                                @if ($statusMessage)
                                    <p class="mt-1 text-xs text-emerald-700">{{ $statusMessage }}</p>
                                @endif
                                @if ($error)
                                    <p class="mt-1 text-xs text-rose-700">{{ $error }}</p>
                                @endif
                            </div>
                            <button type="button" @click="open = false; window.__inboxPickerClosed = true" wire:click="closePricedImageSend" class="text-2xl leading-none text-[#8C8474] hover:text-[#1E1E1E]" aria-label="Close">&times;</button>
                        </div>

                        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-4" style="-webkit-overflow-scrolling: touch;">
                            @if ($pricedSendCategories->isNotEmpty())
                                <div class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1" data-inbox-category-links>
                                    @foreach ($pricedSendCategories as $category)
                                        @php
                                            $categoryThumb = \App\Support\StorefrontAssets::url($category->thumb_image);
                                        @endphp
                                        <button type="button"
                                            wire:click="sendProductPickerCategoryLink({{ $category->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="sendProductPickerCategoryLink({{ $category->id }})"
                                            title="Send {{ $category->name }} collection link"
                                            aria-label="Send {{ $category->name }} collection link"
                                            class="flex w-16 shrink-0 flex-col items-center gap-1 disabled:opacity-60">
                                            @if ($categoryThumb)
                                                <img src="{{ $categoryThumb }}" alt="" class="h-12 w-12 rounded-full border border-[#E7DFCF] object-cover bg-[#FAF6EF]">
                                            @else
                                                <span class="flex h-12 w-12 items-center justify-center rounded-full border border-[#E7DFCF] bg-[#FAF6EF] text-lg text-[#C9A227]">&#9670;</span>
                                            @endif
                                            <span class="w-full truncate text-center text-[10px] leading-tight text-[#6B6459]">{{ $category->name }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif

                            <div>
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Search</label>
                                <input type="search"
                                    wire:model.live.debounce.250ms="pricedSendSearch"
                                    placeholder="Name or SKU…"
                                    class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                                    aria-label="Search products">
                            </div>

                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Category</label>
                                    <select wire:model.live="pricedSendCategory"
                                        class="w-full rounded-xl border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                        <option value="">All</option>
                                        @foreach ($pricedSendCategories as $category)
                                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Min price</label>
                                    <input type="text"
                                        wire:model.live.debounce.250ms="pricedSendPriceMin"
                                        inputmode="numeric"
                                        placeholder="0"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Max price</label>
                                    <input type="text"
                                        wire:model.live.debounce.250ms="pricedSendPriceMax"
                                        inputmode="numeric"
                                        placeholder="Any"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                </div>
                            </div>

                            <div class="space-y-2">
                                @forelse ($pricedSendResults as $row)
                                    <div wire:key="product-picker-row-{{ $row['id'] }}" class="flex items-center gap-3 rounded-xl border border-[#E7DFCF] p-2.5">
                                        @if (! empty($row['image_url']))
                                            <img src="{{ $row['image_url'] }}" alt="" class="h-24 w-24 shrink-0 rounded-xl object-cover bg-[#FAF6EF]">
                                        @else
                                            <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-xl border border-[#E7DFCF] bg-[#FAF6EF] text-[10px] text-[#8C8474]">No img</div>
                                        @endif
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-medium text-[#1E1E1E]">{{ $row['name'] }}</p>
                                            <p class="truncate text-[11px] text-[#8C8474]">
                                                {{ $row['category'] ?? '—' }}
                                                · ৳{{ number_format($row['price']) }}
                                                @if ($row['sku'])
                                                    · {{ $row['sku'] }}
                                                @endif
                                            </p>
                                            <p class="text-[11px] {{ $row['has_priced_image'] ? 'text-emerald-700' : 'text-[#8C8474]' }}">
                                                {{ $row['has_priced_image'] ? 'Priced image ready' : 'Will generate priced image' }}
                                            </p>
                                            <div class="mt-1.5 flex flex-wrap gap-2">
                                                <button type="button"
                                                    data-inbox-instant-send="album"
                                                    wire:click="sendProductPickerAlbumImages({{ $row['id'] }})"
                                                    title="Send all catalog images"
                                                    class="text-[11px] font-semibold text-[#C9A227] hover:underline">
                                                    A.Img
                                                </button>
                                                <button type="button"
                                                    wire:click="sendProductPickerLink({{ $row['id'] }})"
                                                    title="Send store product link"
                                                    class="text-[11px] font-semibold text-[#C9A227] hover:underline">
                                                    Link
                                                </button>
                                                <button type="button"
                                                    data-inbox-instant-send="price"
                                                    wire:click="sendProductPickerPrice({{ $row['id'] }})"
                                                    title="Send price as text"
                                                    class="text-[11px] font-semibold text-[#C9A227] hover:underline">
                                                    Price
                                                </button>
                                                <button type="button"
                                                    data-inbox-priced-image-send
                                                    data-product-id="{{ $row['id'] }}"
                                                    data-conversation-id="{{ $selectedConversationId }}"
                                                    title="Send priced product image"
                                                    class="text-[11px] font-semibold text-[#C9A227] hover:underline disabled:opacity-60">
                                                    <span data-inbox-priced-image-label>P.img</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-xs text-[#8C8474]">No products match these filters.</p>
                                @endforelse

                                @if ($pricedSendHasMore)
                                    <div class="pt-1" wire:intersect="loadMorePricedSendResults">
                                        <button type="button"
                                            wire:click="loadMorePricedSendResults"
                                            wire:loading.attr="disabled"
                                            wire:target="loadMorePricedSendResults"
                                            class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E] disabled:opacity-60">
                                            <span wire:loading.remove wire:target="loadMorePricedSendResults">Load more</span>
                                            <span wire:loading wire:target="loadMorePricedSendResults">Loading…</span>
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endteleport
        </div>
    @endif
</div>
