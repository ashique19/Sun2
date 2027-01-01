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
