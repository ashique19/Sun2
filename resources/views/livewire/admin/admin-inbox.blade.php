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

    @if ($conversationCount === 0 || $diagnostics['severity'] !== 'ok')
        @php
            $isEmptyInboxStatus = $conversationCount === 0;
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
                'hidden xl:block' => $mobileThreadOpen && $conversationCount > 0,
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

    @if ($diagnostics['filters_active'] && $conversationCount !== $diagnostics['total_conversations'])
        <div @class([
            'shrink-0 mx-4 mt-2 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-950 xl:mx-0 xl:mt-0 xl:px-4 xl:py-3',
            'hidden xl:flex' => $mobileThreadOpen,
        ])>
            <p>
                Showing {{ $conversationCount }} of {{ $diagnostics['total_conversations'] }} conversations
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
            <livewire:admin.inbox.conversation-list
                :channel="$channel"
                :unread="$unread"
                :window="$window"
                :linked="$linked"
                :selected-conversation-id="$selectedConversation?->id"
                :conversation-list-limit="$conversationListLimit"
            />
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
                        @include('livewire.admin.inbox._message-row')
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

                @include('livewire.admin.inbox._composer')
                </div>
            @else
                <div class="flex flex-1 items-center justify-center bg-white px-4 py-16 text-center text-sm text-[#8C8474] xl:rounded-2xl">
                    @if ($conversationCount === 0)
                        Once a Messenger webhook arrives, conversations will appear in the list.
                    @else
                        Select a conversation to read and reply.
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($mappingField === 'product' && $mappingMessage)
        <livewire:admin.inbox.tag-product-modal
            :key="'tag-product-modal-'.$mappingMessage->id.'-'.$mappingMode"
            :conversation-id="$selectedConversationId"
            :message-id="$mappingMessage->id"
            :mapping-mode="$mappingMode"
            :selected-text="$mappingSelectedText"
        />
    @endif
    @if ($imageEditMessage || $composerImageEditIndex !== null)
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
            $imageEditKey = $imageEditMode === 'send'
                ? 'send-'.$imageEditMessage->id
                : 'composer-'.$composerImageEditIndex.'-'.(
                    is_object($composerEditImage) && method_exists($composerEditImage, 'getFilename')
                        ? $composerEditImage->getFilename()
                        : 'file'
                );
        @endphp
        @if ($imageEditSrc)
            <livewire:admin.inbox.image-edit-modal
                :key="'image-edit-modal-'.$imageEditKey"
                :image-edit-src="$imageEditSrc"
                :image-edit-mode="$imageEditMode"
                :parent-wire-id="$this->getId()"
            />
        @endif
    @endif
    @if ($customerInvoicePreviewOrderId && $customerInvoicePreviewPath)
        @php
            $customerInvoicePreviewOrder = $recentConversationOrders->firstWhere('id', $customerInvoicePreviewOrderId);
        @endphp
        @if ($customerInvoicePreviewOrder)
            <livewire:admin.inbox.invoice-preview-modal
                :key="'invoice-preview-modal-'.$customerInvoicePreviewOrder->id"
                :order-id="$customerInvoicePreviewOrder->id"
                :order-number="$customerInvoicePreviewOrder->order_number"
                :preview-path="$customerInvoicePreviewPath"
            />
        @endif
    @endif
    @if ($composerProductPickerOpen || $pricedSendMessage)
        <livewire:admin.inbox.send-product-modal
            :key="'send-product-modal-'.($selectedConversationId ?? 0).'-'.($pricedSendMessage?->id ?? 'composer')"
            :conversation-id="$selectedConversationId"
            :reply-to-message-id="$pricedSendMessageId ?: $replyToMessageId"
            :priced-send-message-id="$pricedSendMessage?->id"
            :parent-wire-id="$this->getId()"
        />
    @endif
</div>
