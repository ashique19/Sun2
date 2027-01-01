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

        @include('livewire.admin.inbox._thread')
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
