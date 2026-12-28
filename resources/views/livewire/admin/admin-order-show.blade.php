<div>
    <div class="mb-4 space-y-2">
        {{-- Top row: Back icon + #OrderID + Status + Action icon buttons --}}
        <div class="flex flex-nowrap items-center gap-1.5 sm:gap-2">
            <a href="{{ route('admin.orders.new') }}"
                wire:navigate
                aria-label="Back to orders"
                title="Back to orders"
                class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227] sm:h-8 sm:w-8">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5 sm:h-4 sm:w-4" aria-hidden="true">
                    <path d="M19 12H5" />
                    <path d="m12 19-7-7 7-7" />
                </svg>
            </a>
            <h1 class="shrink-0 font-serif text-base font-semibold text-[#1E1E1E] sm:text-2xl">#{{ $order->order_number }}</h1>
            <span @class([
                'inline-flex h-6 shrink-0 items-center rounded-full border px-2 text-[11px] font-medium capitalize sm:h-7 sm:px-2.5 sm:text-xs',
                'border-amber-200 bg-amber-50 text-amber-800' => $order->status === 'draft',
                'border-[#E7DFCF] bg-[#FAF6EF] text-[#1E1E1E]' => $order->status !== 'draft',
            ])>{{ $order->status === 'draft' ? 'Draft by AI' : $order->status }}</span>
            @if ($order->is_replacement)
                <span title="Exchange order"
                    class="inline-flex shrink-0 items-center rounded border border-sky-200 bg-sky-50 px-1 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-sky-700 sm:px-1.5">
                    Exc
                </span>
            @endif

            <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-1.5">
                <x-admin.order-print-menu :order="$order" />
                @unless ($readOnly)
                    <a href="{{ route('admin.orders.create', ['repeat' => $order->id]) }}"
                        title="Repeat order"
                        aria-label="Repeat order"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white opacity-80 hover:bg-[#FAF6EF] hover:opacity-100 sm:h-9 sm:w-9">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="15" height="15" aria-hidden="true">
                            <path fill="#6B6459" d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z"/>
                        </svg>
                    </a>
                    <a href="{{ route('admin.orders.edit', $order) }}"
                        title="Edit order"
                        aria-label="Edit order"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227] sm:h-9 sm:w-9">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5 sm:h-4 sm:w-4" aria-hidden="true">
                            <path d="M12 20h9" />
                            <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" />
                        </svg>
                    </a>
                    @if ($order->channelConversation)
                        <a href="{{ route('admin.inbox', ['conversation' => $order->channelConversation->id]) }}"
                            wire:navigate
                            aria-label="Open conversation in Inbox"
                            title="Open conversation in Inbox"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227] sm:h-9 sm:w-9">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5 sm:h-4 sm:w-4" aria-hidden="true">
                                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
                            </svg>
                        </a>
                    @endif
                @endunless
            </div>
        </div>

        {{-- Tiny metadata lines --}}
        <div class="space-y-0.5 text-[11px] leading-snug text-[#8C8474]">
            <p>
                Placed on {{ $order->placed_at?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}
                <span class="text-[#D8CDB6]">&middot;</span>
                by {{ $order->placedByLabel() }}
            </p>
            @if ($order->dispatch_date)
                <p>Dispatched on {{ $order->dispatch_date->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</p>
            @endif
            <x-admin.order-exchange-links :order="$order" />
        </div>

        {{-- Status & courier action buttons --}}
        <div class="flex items-center gap-1.5 overflow-x-auto pt-1 sm:flex-wrap sm:gap-2">
            @if ($steadfastUrl = $order->steadfastConsignmentUrl())
                @php
                    $courierFull = $order->courier?->name ?? 'Courier';
                    $courierShort = match (strtolower(trim($courierFull))) {
                        'steadfast' => 'SF',
                        'pathao' => 'PT',
                        'redx' => 'RX',
                        'carrybee' => 'CB',
                        default => \Illuminate\Support\Str::limit($courierFull, 6, ''),
                    };
                @endphp
                <a href="{{ $steadfastUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-order-courier-link
                    title="Open {{ $courierFull }} consignment"
                    class="inline-flex h-8 shrink-0 items-center whitespace-nowrap rounded-lg border border-[#E0D6C2] bg-white px-2 text-[11px] font-semibold text-[#C9A227] hover:bg-[#FAF6EF] sm:px-3 sm:text-xs">
                    <span class="sm:hidden">{{ $courierShort }} ↗</span>
                    <span class="hidden sm:inline">{{ $courierFull }} ↗</span>
                </a>
            @endif
            @unless ($readOnly)
                @if ($order->isAiDraft())
                    <button type="button"
                        wire:click="confirmDraft"
                        wire:confirm="Confirm this AI draft and move it to New for moderators?"
                        class="inline-flex h-8 shrink-0 items-center whitespace-nowrap rounded-lg bg-emerald-600 px-2.5 text-[11px] font-semibold text-white hover:bg-emerald-700 sm:px-3 sm:text-xs">
                        Confirm → New
                    </button>
                @endif
                @if ($order->status === 'dispatched')
                    <button type="button"
                        wire:click="markDelivered"
                        wire:confirm="Mark order #{{ $order->order_number }} as delivered?"
                        class="inline-flex h-8 shrink-0 items-center whitespace-nowrap rounded-lg border border-emerald-200 bg-white px-2 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-50 sm:px-2.5 sm:text-xs">
                        Delivered
                    </button>
                    <button type="button"
                        wire:click="openPartialReturn"
                        class="inline-flex h-8 shrink-0 items-center whitespace-nowrap rounded-lg border border-[#E0D6C2] bg-white px-2 text-[11px] font-semibold text-[#6B6459] hover:bg-[#FAF6EF] sm:px-2.5 sm:text-xs">
                        Partial
                    </button>
                    <button type="button"
                        wire:click="cancelAndReturn"
                        wire:confirm="Cancel &amp; return order #{{ $order->order_number }} with no delivery charge collected?"
                        title="Cancel/Return"
                        class="inline-flex h-8 shrink-0 items-center whitespace-nowrap rounded-lg border border-rose-200 bg-white px-2 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 sm:px-2.5 sm:text-xs">
                        <span class="sm:hidden">Cancel</span>
                        <span class="hidden sm:inline">Cancel/Return</span>
                    </button>
                @endif
                @if ($order->status === 'delivered' && ! $order->has_return)
                    <button type="button"
                        wire:click="toggleHasReturn"
                        class="inline-flex h-8 items-center rounded-lg border border-[#E0D6C2] bg-white px-2.5 text-xs font-semibold text-[#6B6459] hover:bg-[#FAF6EF]"
                        title="Flag returned units (moves to Return Pending)">
                        H/R
                    </button>
                @endif
                @if ($order->has_return)
                    @php $hasPendingReturn = (bool) $order->has_return; @endphp
                    @php $hasReceivedReturn = $order->items->contains(fn ($item) => (bool) $item->return_received); @endphp
                    <button type="button"
                        wire:click="markReturnReceived"
                        @disabled(! $hasPendingReturn)
                        class="inline-flex h-8 items-center rounded-lg border border-emerald-200 bg-white px-2.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-40">
                        Received
                    </button>
                    <button type="button"
                        wire:click="undoReturnReceived"
                        @disabled(! $hasReceivedReturn)
                        class="inline-flex h-8 items-center rounded-lg border border-amber-200 bg-white px-2.5 text-xs font-semibold text-amber-700 hover:bg-amber-50 disabled:opacity-40">
                        Undo
                    </button>
                    <button type="button"
                        wire:click="toggleHasReturn"
                        @class([
                            'inline-flex h-8 items-center rounded-lg border px-2.5 text-xs font-semibold',
                            'border-[#C9A227] bg-[#C9A227] text-white' => $order->has_return,
                            'border-[#E0D6C2] bg-white text-[#6B6459] hover:bg-[#FAF6EF]' => ! $order->has_return,
                        ])>
                        H/R
                    </button>
                @endif
            @endunless
        </div>
    </div>

    @if ($order->isAiDraft() && ! $readOnly)
        <x-admin.open-new-order-offer :orders="$openNewOrders" class="mb-4" />
    @endif

    @if ($message)
        <div class="rounded-lg bg-emerald-50 text-emerald-700 text-sm px-4 py-3 mb-4">{{ $message }}</div>
    @endif
    @if ($error)
        <div class="rounded-lg bg-rose-50 text-rose-700 text-sm px-4 py-3 mb-4">{{ $error }}</div>
    @endif

    @if ($showConversation && $order->channelConversation)
        <div class="mb-6 rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">
                    {{ ucfirst($order->channelConversation->channel) }} conversation
                </h2>
                <p class="text-xs text-[#8C8474]">
                    @if ($order->channelConversation->isWithinMessagingWindow())
                        Within 24h reply window
                    @else
                        Outside 24h window
                    @endif
                </p>
            </div>
            <div class="mb-4 max-h-80 space-y-3 overflow-y-auto rounded-lg border border-[#EFE7D6] bg-[#FAF6EF]/40 p-3">
                @forelse ($order->channelConversation->messages as $message)
                    <div @class([
                        'max-w-[90%] rounded-lg px-3 py-2 text-sm',
                        'ml-auto bg-[#C9A227]/15' => $message->direction === 'outbound',
                        'mr-auto bg-white border border-[#EFE7D6]' => $message->direction !== 'outbound',
                    ])>
                        @if (filled($message->body))
                            <p class="whitespace-pre-wrap break-words">{{ $message->body }}</p>
                        @endif
                        @if (filled($message->media_url))
                            <a href="{{ $message->media_url }}" target="_blank" rel="noopener" class="mt-1 inline-block text-xs text-[#C9A227] hover:underline">View attachment</a>
                        @endif
                        <p class="mt-1 text-[10px] text-[#8C8474]">{{ $message->sent_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</p>
                    </div>
                @empty
                    <p class="text-sm text-[#8C8474]">No messages stored.</p>
                @endforelse
            </div>
            @unless ($readOnly)
                <div class="flex gap-2">
                    <input type="text" wire:model="replyText" placeholder="Reply to customer…"
                        class="min-w-0 flex-1 rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                        wire:keydown.enter.prevent="sendConversationReply">
                    <button type="button" wire:click="sendConversationReply"
                        class="rounded-lg bg-[#C9A227] px-3 py-2 text-sm font-semibold text-white hover:bg-[#b89220]">
                        Send
                    </button>
                </div>
            @endunless
        </div>
    @endif

    <div x-data="{ activeTab: 'overview' }">
        {{-- Mobile-first tab bar (desktop xl+ shows full 2-column layout) --}}
        <div class="mb-4 grid grid-cols-3 gap-1.5 rounded-xl border border-[#EFE7D6] bg-white p-1 xl:hidden">
            <button type="button"
                @click="activeTab = 'overview'"
                :class="activeTab === 'overview' ? 'bg-[#C9A227] text-white shadow-sm' : 'text-[#6B6459] hover:bg-[#FAF6EF]'"
                class="rounded-lg px-2 py-2 text-xs font-semibold transition">
                Overview
            </button>
            <button type="button"
                @click="activeTab = 'payments'"
                :class="activeTab === 'payments' ? 'bg-[#C9A227] text-white shadow-sm' : 'text-[#6B6459] hover:bg-[#FAF6EF]'"
                class="rounded-lg px-2 py-2 text-xs font-semibold transition">
                Payments
                @if ($order->paymentTransactions->count() > 0)
                    <span class="ml-0.5 opacity-80">({{ $order->paymentTransactions->count() }})</span>
                @endif
            </button>
            <button type="button"
                @click="activeTab = 'history'"
                :class="activeTab === 'history' ? 'bg-[#C9A227] text-white shadow-sm' : 'text-[#6B6459] hover:bg-[#FAF6EF]'"
                class="rounded-lg px-2 py-2 text-xs font-semibold transition">
                History
                @if ($previousOrders->count() > 0)
                    <span class="ml-0.5 opacity-80">({{ $previousOrders->count() }})</span>
                @endif
            </button>
        </div>

        <div class="grid items-start gap-4 sm:gap-6 xl:grid-cols-3">
        <div class="space-y-4 sm:space-y-6 xl:col-span-2">
            <div :class="activeTab === 'overview' ? 'block' : 'hidden xl:block'" class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
                <h2 class="mb-4 font-semibold">Customer &amp; Delivery</h2>
                <dl class="grid gap-3 text-sm sm:grid-cols-2 sm:gap-4">
                    <div>
                        <dt class="text-[#8C8474]">Name</dt>
                        <dd class="font-medium break-words">
                            @if ($order->user_id && \App\Support\AdminAccess::isStaffAdmin())
                                <a href="{{ route('admin.customers.show', $order->user_id) }}" wire:navigate
                                    class="text-[#C9A227] hover:underline">
                                    {{ $order->name }}
                                </a>
                            @else
                                {{ $order->name }}
                            @endif
                        </dd>
                    </div>
                    <div><dt class="text-[#8C8474]">Phone</dt><dd class="font-medium">{{ $order->phone }}</dd></div>
                    <div><dt class="text-[#8C8474]">Email</dt><dd class="break-all">{{ $order->email ?: '—' }}</dd></div>
                    <div><dt class="text-[#8C8474]">City</dt><dd class="break-words">{{ $order->city }}@if($order->area), {{ $order->area }}@endif</dd></div>
                    <div class="sm:col-span-2"><dt class="text-[#8C8474]">Address</dt><dd class="break-words">{{ $order->address }}</dd></div>
                    <div class="sm:col-span-2">
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-[#8C8474]">Customer note</dt>
                            @unless ($readOnly)
                                @if (trim($customerNote) !== '')
                                    <button type="button"
                                        wire:click="clearCustomerNote"
                                        wire:confirm="Clear this customer note?"
                                        class="text-xs font-semibold text-[#8C8474] hover:text-rose-700">
                                        Clear
                                    </button>
                                @endif
                            @endunless
                        </div>
                        @unless ($readOnly)
                            <dd class="mt-1 space-y-2">
                                <textarea wire:model="customerNote" rows="3"
                                    placeholder="e.g. Call before delivery, leave at gate…"
                                    class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"></textarea>
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button"
                                        wire:click="saveCustomerNote"
                                        wire:loading.attr="disabled"
                                        wire:target="saveCustomerNote,clearCustomerNote"
                                        class="inline-flex h-8 items-center rounded-lg bg-[#C9A227] px-3 text-xs font-semibold text-white hover:bg-[#b89220] disabled:opacity-60">
                                        Save note
                                    </button>
                                    <p class="text-[11px] text-[#8C8474]">Also sent to the courier when dispatching.</p>
                                </div>
                            </dd>
                        @else
                            <dd class="mt-1 break-words whitespace-pre-line">{{ $order->customer_note ?: '—' }}</dd>
                        @endunless
                    </div>
                </dl>
            </div>

            <div :class="activeTab === 'overview' ? 'block' : 'hidden xl:block'" class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
                <h2 class="mb-4 font-semibold">Items</h2>
                <div class="space-y-3 text-sm">
                    @foreach ($order->items as $item)
                        <div class="flex items-start gap-3">
                            <x-order-product-thumb :item="$item" size="sm" class="mt-0.5" />
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-3">
                                    @if ($item->product_id)
                                        <a href="{{ route('admin.products.show', $item->product_id) }}" wire:navigate
                                            class="font-medium leading-snug break-words text-[#1E1E1E] hover:text-[#7A6114] hover:underline">
                                            {{ $item->displayName() }}
                                        </a>
                                    @else
                                        <p class="font-medium leading-snug break-words">{{ $item->displayName() }}</p>
                                    @endif
                                    <span class="shrink-0 font-medium tabular-nums">&#2547; {{ number_format($item->line_total, 0) }}</span>
                                </div>
                                <p class="mt-1 text-[#8C8474] {{ $item->quantity > 1 ? 'text-rose-600 font-medium' : '' }}">
                                    Qty: {{ $item->quantity }}
                                    @if ((float) $item->price > 0 && (int) $item->quantity > 1)
                                        <span class="text-[#8C8474]">&middot; &#2547; {{ number_format($item->price, 0) }} each</span>
                                    @endif
                                    @php($lineCogs = $item->effectiveUnitCost() * max(0, (int) $item->quantity - (int) ($item->returned_quantity ?? 0)))
                                    @if ($lineCogs > 0)
                                        <span class="text-[#8C8474]">&middot; COGS &#2547;{{ number_format($lineCogs, 0) }}</span>
                                    @endif
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-4 space-y-4 border-t border-[#E7DFCF] pt-4 text-sm">
                    @php($money = $order->moneyTotals())

                    <div class="space-y-2">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Bill to customer</p>
                        <div class="flex justify-between gap-3"><span class="text-[#6B6459]">Product price</span><span class="tabular-nums">&#2547; {{ number_format($money->subtotal, 0) }}</span></div>
                        <div class="flex justify-between gap-3"><span class="text-[#6B6459]">+ Customer delivery</span><span class="tabular-nums">&#2547; {{ number_format($money->deliveryCharge, 0) }}</span></div>
                        @foreach ($order->adjustments->where('type', 'charge') as $adj)
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">+ {{ $adj->label }}</span><span class="tabular-nums">&#2547; {{ number_format($adj->amount, 0) }}</span></div>
                        @endforeach
                        @if ($order->adjustments->isEmpty() && (float) $order->charge > 0)
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">+ Other charges</span><span class="tabular-nums">&#2547; {{ number_format($order->charge, 0) }}</span></div>
                        @endif
                        @foreach ($order->adjustments->whereIn('type', ['discount', 'coupon']) as $adj)
                            <div class="flex justify-between gap-3 text-emerald-700"><span>− {{ $adj->label }}</span><span class="tabular-nums">&#2547; {{ number_format($adj->amount, 0) }}</span></div>
                        @endforeach
                        @if ($order->adjustments->isEmpty() && (float) $order->discount > 0)
                            <div class="flex justify-between gap-3 text-emerald-700"><span>− Discounts / coupons</span><span class="tabular-nums">&#2547; {{ number_format($order->discount, 0) }}</span></div>
                        @endif
                        <div class="flex justify-between gap-3 border-t border-[#F0EBE0] pt-2 font-semibold">
                            <span>Bill to customer</span>
                            <span class="tabular-nums">&#2547; {{ number_format($money->billToCustomer, 0) }}</span>
                        </div>
                        <div class="flex justify-between gap-3 font-semibold text-[#C9A227]">
                            <span>Amount to collect</span>
                            <span class="tabular-nums">&#2547; {{ number_format($order->collectableAmount(), 0) }}</span>
                        </div>
                        @php($recognizedPaid = $order->trustedPaidAmount())
                        @if ($recognizedPaid > 0)
                            <p class="text-xs text-[#8C8474]">
                                After &#2547;{{ number_format($recognizedPaid, 0) }} paid
                                (due &#2547;{{ number_format(max(0, $money->billToCustomer - $recognizedPaid), 0) }}).
                            </p>
                        @endif
                    </div>

                    @php($lastCourierChargeLog = $order->adjustmentLogs->firstWhere('field', 'courier_charge'))

                    @php($isCancelReturn = in_array($order->status, ['cancelled', 'returned'], true))
                    @php($hasPartialReturns = $order->items->contains(fn ($item) => (int) ($item->returned_quantity ?? 0) > 0))
                    @php($keptMerchandise = max(0.0, (float) $money->subtotal - (float) $money->discounts + (float) $money->charges))

                    <div class="space-y-2 border-t border-[#E7DFCF] pt-3">
                        @if ($isCancelReturn)
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">After cancel / return</p>
                            <p class="text-xs text-[#8C8474]">
                                Parcel was dispatched then cancelled or fully returned. Net is cash collected (usually delivery only) minus courier and packaging — not merchandise write-offs.
                            </p>
                            <div class="flex justify-between gap-3">
                                <span class="text-[#6B6459]">Cash collected</span>
                                <span class="tabular-nums">&#2547; {{ number_format($money->remittanceBase, 0) }}</span>
                            </div>
                            @if ($money->courierCharge > 0)
                                <div class="flex justify-between gap-3">
                                    <span class="text-[#6B6459]">
                                        − Courier cost
                                        @if ($lastCourierChargeLog?->phase)
                                            <span class="text-[11px] font-normal text-[#8C8474]">({{ $lastCourierChargeLog->phase }})</span>
                                        @endif
                                    </span>
                                    <span class="tabular-nums">&#2547; {{ number_format($money->courierCharge, 0) }}</span>
                                </div>
                            @endif
                            @if ($money->packagingCost > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− Packaging</span><span class="tabular-nums">&#2547; {{ number_format($money->packagingCost, 0) }}</span></div>
                            @endif
                            @if ($money->codCharge > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− COD charge</span><span class="tabular-nums">&#2547; {{ number_format($money->codCharge, 2) }}</span></div>
                            @endif
                            <div class="flex justify-between gap-3 border-t border-[#F0EBE0] pt-2 text-base font-semibold">
                                <span>Net</span>
                                <span @class(['tabular-nums', 'text-rose-600' => $money->netRevenue < 0])>&#2547; {{ number_format($money->netRevenue, 0) }}</span>
                            </div>
                            @if ((float) ($order->collected_amount ?? 0) <= 0)
                                <p class="text-xs text-[#8C8474]">No cash collected → net equals −(courier + packaging).</p>
                            @else
                                <p class="text-xs text-[#8C8474]">Collected delivery cash − courier − packaging (and COD % if any).</p>
                            @endif
                        @elseif ($hasPartialReturns)
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">After partial delivery</p>
                            <p class="text-xs text-[#8C8474]">
                                Some items kept after dispatch; returned lines are written off. Rider collection drives remittance.
                            </p>
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">Original merchandise</span><span class="tabular-nums">&#2547; {{ number_format($money->subtotal, 0) }}</span></div>
                            @foreach ($order->adjustments->whereIn('type', ['discount', 'coupon']) as $adj)
                                <div class="flex justify-between gap-3 text-emerald-700"><span>− {{ $adj->label }}</span><span class="tabular-nums">&#2547; {{ number_format($adj->amount, 0) }}</span></div>
                            @endforeach
                            @if ($order->adjustments->whereIn('type', ['discount', 'coupon'])->isEmpty() && (float) $order->discount > 0)
                                <div class="flex justify-between gap-3 text-emerald-700"><span>− Returned / discounts</span><span class="tabular-nums">&#2547; {{ number_format($order->discount, 0) }}</span></div>
                            @endif
                            @if ($money->cogs > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− COGS (kept)</span><span class="tabular-nums">&#2547; {{ number_format($money->cogs, 0) }}</span></div>
                            @endif
                            @foreach ($order->adjustments->where('type', 'charge') as $adj)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">+ {{ $adj->label }}</span><span class="tabular-nums">&#2547; {{ number_format($adj->amount, 0) }}</span></div>
                            @endforeach
                            @if ($money->deliveryCharge > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">+ Customer delivery</span><span class="tabular-nums">&#2547; {{ number_format($money->deliveryCharge, 0) }}</span></div>
                            @endif
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">Cash collected</span><span class="tabular-nums">&#2547; {{ number_format($money->remittanceBase, 0) }}</span></div>
                            @if ($money->courierCharge > 0)
                                <div class="flex justify-between gap-3">
                                    <span class="text-[#6B6459]">
                                        − Courier cost
                                        @if ($lastCourierChargeLog?->phase)
                                            <span class="text-[11px] font-normal text-[#8C8474]">({{ $lastCourierChargeLog->phase }})</span>
                                        @endif
                                    </span>
                                    <span class="tabular-nums">&#2547; {{ number_format($money->courierCharge, 0) }}</span>
                                </div>
                            @endif
                            @if ($money->packagingCost > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− Packaging</span><span class="tabular-nums">&#2547; {{ number_format($money->packagingCost, 0) }}</span></div>
                            @endif
                            @if ($money->codCharge > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− COD charge</span><span class="tabular-nums">&#2547; {{ number_format($money->codCharge, 2) }}</span></div>
                            @endif
                            <div class="flex justify-between gap-3 border-t border-[#F0EBE0] pt-2 text-base font-semibold">
                                <span>Net revenue</span>
                                <span @class(['tabular-nums', 'text-rose-600' => $money->netRevenue < 0])>&#2547; {{ number_format($money->netRevenue, 0) }}</span>
                            </div>
                        @else
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Net revenue</p>
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">Revenue</span><span class="tabular-nums">&#2547; {{ number_format($money->subtotal, 0) }}</span></div>
                            @if ($money->cogs > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− COGS</span><span class="tabular-nums">&#2547; {{ number_format($money->cogs, 0) }}</span></div>
                            @endif
                            @foreach ($order->adjustments->where('type', 'charge') as $adj)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">+ {{ $adj->label }}</span><span class="tabular-nums">&#2547; {{ number_format($adj->amount, 0) }}</span></div>
                            @endforeach
                            @if ($order->adjustments->isEmpty() && (float) $order->charge > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">+ Charges</span><span class="tabular-nums">&#2547; {{ number_format($order->charge, 0) }}</span></div>
                            @endif
                            @foreach ($order->adjustments->whereIn('type', ['discount', 'coupon']) as $adj)
                                <div class="flex justify-between gap-3 text-emerald-700"><span>− {{ $adj->label }}</span><span class="tabular-nums">&#2547; {{ number_format($adj->amount, 0) }}</span></div>
                            @endforeach
                            @if ($order->adjustments->isEmpty() && (float) $order->discount > 0)
                                <div class="flex justify-between gap-3 text-emerald-700"><span>− Discounts / coupons</span><span class="tabular-nums">&#2547; {{ number_format($order->discount, 0) }}</span></div>
                            @endif
                            @if ($money->deliveryCharge > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">+ Customer delivery</span><span class="tabular-nums">&#2547; {{ number_format($money->deliveryCharge, 0) }}</span></div>
                            @endif
                            @if ($money->courierCharge > 0)
                                <div class="flex justify-between gap-3">
                                    <span class="text-[#6B6459]">
                                        − Courier cost
                                        @if ($lastCourierChargeLog?->phase)
                                            <span class="text-[11px] font-normal text-[#8C8474]">({{ $lastCourierChargeLog->phase }})</span>
                                        @endif
                                    </span>
                                    <span class="tabular-nums">&#2547; {{ number_format($money->courierCharge, 0) }}</span>
                                </div>
                            @endif
                            @if ($money->packagingCost > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− Packaging</span><span class="tabular-nums">&#2547; {{ number_format($money->packagingCost, 0) }}</span></div>
                            @endif
                            @if ($money->codCharge > 0)
                                <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− COD charge</span><span class="tabular-nums">&#2547; {{ number_format($money->codCharge, 2) }}</span></div>
                            @endif
                            <div class="flex justify-between gap-3 border-t border-[#F0EBE0] pt-2 text-base font-semibold">
                                <span>Net revenue</span>
                                <span @class(['tabular-nums', 'text-rose-600' => $money->netRevenue < 0])>&#2547; {{ number_format($money->netRevenue, 0) }}</span>
                            </div>
                            @if ($money->deliveryCharge > 0 || $money->courierCharge > 0)
                                <div class="flex justify-between gap-3 text-xs text-[#8C8474]">
                                    <span>Delivery margin</span>
                                    <span @class(['tabular-nums', 'text-rose-600' => $money->deliveryMargin < 0])>&#2547; {{ number_format($money->deliveryMargin, 0) }}</span>
                                </div>
                            @endif
                        @endif
                    </div>

                    <div class="space-y-2 border-t border-[#E7DFCF] pt-3">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Receivable from courier</p>
                        <div class="flex justify-between gap-3">
                            <span class="text-[#6B6459]">
                                {{ (float) ($order->collected_amount ?? 0) > 0 ? 'Collected by courier' : 'COD through courier' }}
                            </span>
                            <span class="tabular-nums">&#2547; {{ number_format($money->remittanceBase, 0) }}</span>
                        </div>
                        <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− Courier charge</span><span class="tabular-nums">&#2547; {{ number_format($money->courierCharge, 0) }}</span></div>
                        <div class="flex justify-between gap-3">
                            <span class="text-[#6B6459]">
                                − COD charge
                                @if ($order->courier)
                                    <span class="text-[11px] font-normal text-[#8C8474]">
                                        ({{ rtrim(rtrim(number_format((float) $order->courier->cod_percentage, 2, '.', ''), '0'), '.') ?: '0' }}%{{ $order->courier->slug === 'steadfast' ? ' of collected − courier delivery fee' : ' of collected' }})
                                    </span>
                                @endif
                            </span>
                            <span class="tabular-nums">&#2547; {{ number_format($money->codCharge, 2) }}</span>
                        </div>
                        <div class="flex justify-between gap-3 border-t border-[#F0EBE0] pt-2 font-semibold">
                            <span>Receivable from courier</span>
                            <span @class(['tabular-nums', 'text-rose-600' => $money->courierReceivable < 0])>&#2547; {{ number_format($money->courierReceivable, 0) }}</span>
                        </div>
                    </div>

                    <div class="space-y-2 border-t border-[#E7DFCF] pt-3">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Gross profit</p>
                        @if ($money->inHouseReceived > 0)
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">Paid in-house</span><span class="tabular-nums">&#2547; {{ number_format($money->inHouseReceived, 0) }}</span></div>
                        @endif
                        <div class="flex justify-between gap-3"><span class="text-[#6B6459]">Receivable from courier</span><span class="tabular-nums">&#2547; {{ number_format($money->courierReceivable, 0) }}</span></div>
                        <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− COGS</span><span class="tabular-nums">&#2547; {{ number_format($money->cogs, 0) }}</span></div>
                        <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− Packaging</span><span class="tabular-nums">&#2547; {{ number_format($money->packagingCost, 0) }}</span></div>
                        <div class="flex justify-between gap-3 border-t border-[#F0EBE0] pt-2 text-base font-semibold">
                            <span>Gross profit</span>
                            <span @class(['tabular-nums', 'text-rose-600' => $money->grossProfit < 0])>&#2547; {{ number_format($money->grossProfit, 0) }}</span>
                        </div>
                    </div>

                    @php($exchangePair = $order->exchangePairEconomics())
                    @if ($exchangePair)
                        <div class="space-y-2 border-t border-[#E7DFCF] pt-3">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Exchange pair P/L</p>
                            <p class="text-xs text-[#8C8474]">
                                Original sale kept; replacement adds its own logistics. Combined:
                                @foreach ($exchangePair['orders'] as $member)
                                    <a href="{{ route('admin.orders.show', $member) }}" wire:navigate
                                        class="font-medium text-sky-700 hover:underline">#{{ $member->order_number }}</a>@if (! $loop->last), @endif
                                @endforeach
                            </p>
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">Collected</span><span class="tabular-nums">&#2547; {{ number_format($exchangePair['collected'], 0) }}</span></div>
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− Combined COGS</span><span class="tabular-nums">&#2547; {{ number_format($exchangePair['cogs'], 0) }}</span></div>
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− Combined packaging</span><span class="tabular-nums">&#2547; {{ number_format($exchangePair['packaging'], 0) }}</span></div>
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− Combined courier</span><span class="tabular-nums">&#2547; {{ number_format($exchangePair['courier'], 0) }}</span></div>
                            <div class="flex justify-between gap-3"><span class="text-[#6B6459]">− Combined COD %</span><span class="tabular-nums">&#2547; {{ number_format($exchangePair['cod'], 2) }}</span></div>
                            <div class="flex justify-between gap-3 border-t border-[#F0EBE0] pt-2 text-base font-semibold">
                                <span>Pair gross profit</span>
                                <span @class(['tabular-nums', 'text-rose-600' => $exchangePair['gross_profit'] < 0])>&#2547; {{ number_format($exchangePair['gross_profit'], 0) }}</span>
                            </div>
                        </div>
                    @endif

                    <div class="space-y-2 border-t border-[#E7DFCF] pt-3">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Payment</p>
                        <div class="flex justify-between gap-3 text-[#6B6459]"><span>Paid</span><span class="tabular-nums">&#2547; {{ number_format($order->paid_amount, 0) }}</span></div>
                        <div class="flex justify-between gap-3 text-[#6B6459]"><span>Due</span><span class="tabular-nums">&#2547; {{ number_format($order->due_amount, 0) }}</span></div>
                        <div class="flex justify-between gap-3 text-[#6B6459] capitalize"><span>Payment</span><span>{{ $order->payment_status }}</span></div>
                    </div>
                </div>
            </div>

            <div :class="activeTab === 'payments' ? 'block' : 'hidden xl:block'" class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
                <h2 class="mb-4 font-semibold">Payments</h2>
                @if ($order->paymentTransactions->isNotEmpty())
                    <div class="space-y-3 text-sm mb-4">
                        @foreach ($order->paymentTransactions as $txn)
                            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#F0EBE0] pb-3 last:border-0 last:pb-0">
                                <div>
                                    <p class="font-medium uppercase">{{ $txn->method }}
                                        @if ($txn->kind)
                                            <span class="text-[#8C8474] normal-case">&middot; {{ $txn->kind }}</span>
                                        @endif
                                        <span class="text-[#8C8474] normal-case"> &middot; {{ $txn->status }}</span>
                                    </p>
                                    <p class="text-xs text-[#8C8474]">{{ ($txn->paid_at ?? $txn->created_at)?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}
                                        @if ($txn->receivedBy) &middot; {{ $txn->receivedBy->name }} @endif
                                    </p>
                                    @if ($txn->reference)
                                        <p class="text-xs text-[#8C8474]">Ref: {{ $txn->reference }}</p>
                                    @endif
                                    @if (is_array($txn->meta) && filled($txn->meta['note'] ?? null))
                                        <p class="text-xs text-[#6B6459] mt-0.5">{{ $txn->meta['note'] }}</p>
                                    @endif
                                </div>
                                <span class="font-semibold tabular-nums">&#2547; {{ number_format($txn->amount, 0) }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-[#8C8474] mb-4">No payments recorded yet.</p>
                @endif

                @unless ($readOnly)
                    <form wire:submit="recordPayment" class="space-y-3 border-t border-[#E7DFCF] pt-4 text-sm">
                        <p class="text-xs font-medium uppercase tracking-wide text-[#8C8474]">Record payment</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="block text-[#6B6459] mb-1">Amount (&#2547;)</label>
                                <input type="number" min="0" step="1" wire:model="paymentAmount"
                                    class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                @error('paymentAmount') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-[#6B6459] mb-1">Method</label>
                                <select wire:model="paymentMethod"
                                    class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                    @foreach ($paymentMethods as $method)
                                        <option value="{{ $method->code }}">{{ $method->name }}</option>
                                    @endforeach
                                </select>
                                @error('paymentMethod') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div>
                            <label class="block text-[#6B6459] mb-1">Kind</label>
                            <select wire:model="paymentKind"
                                class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                <option value="advance">Advance</option>
                                <option value="partial">Partial</option>
                                <option value="settlement">Settlement</option>
                            </select>
                            @error('paymentKind') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-[#6B6459] mb-1">Note (optional)</label>
                            <input type="text" wire:model="paymentNote" placeholder="Internal note"
                                class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                        </div>
                        <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="recordPayment"
                            class="rounded-full bg-[#1E1E1E] px-5 py-2 text-sm font-semibold text-white hover:bg-black transition disabled:opacity-60">
                            <span wire:loading.remove wire:target="recordPayment">Record payment</span>
                            <span wire:loading wire:target="recordPayment">Saving…</span>
                        </button>
                    </form>
                @endunless
            </div>

            <div :class="activeTab === 'history' ? 'block' : 'hidden xl:block'" class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
                <h2 class="mb-4 font-semibold">Previous Orders ({{ $previousOrders->count() }})</h2>
                @if ($previousOrders->isEmpty())
                    <p class="text-sm text-[#8C8474]">No previous orders for this customer.</p>
                @else
                    <div class="divide-y divide-[#F0EBE0] text-sm">
                        @foreach ($previousOrders as $prevOrder)
                            <a href="{{ route('admin.orders.show', $prevOrder) }}"
                                wire:navigate
                                class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0 hover:text-[#C9A227]">
                                <div class="min-w-0">
                                    <p class="font-medium text-[#1E1E1E]">#{{ $prevOrder->order_number }}</p>
                                    <p class="text-xs text-[#8C8474]">{{ $prevOrder->placed_at?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="font-semibold tabular-nums text-[#1E1E1E]">&#2547; {{ number_format((float) $prevOrder->total, 0) }}</p>
                                    <span class="text-[11px] capitalize text-[#8C8474]">{{ $prevOrder->status === 'draft' ? 'Draft by AI' : $prevOrder->status }}</span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            <div :class="activeTab === 'history' ? 'block' : 'hidden xl:block'" class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
                <h2 class="mb-4 font-semibold">Money history</h2>
                @if ($order->adjustmentLogs->isEmpty())
                    <p class="text-sm text-[#8C8474]">No money changes logged yet.</p>
                @else
                    <div class="space-y-3 text-sm max-h-80 overflow-y-auto">
                        @foreach ($order->adjustmentLogs as $log)
                            <div class="border-l-2 border-[#E7DFCF] pl-3">
                                <p class="font-medium text-[#1E1E1E]">
                                    @if ($log->field === 'courier_charge')
                                        Courier charge
                                    @elseif ($log->field === 'delivery_charge')
                                        Customer delivery
                                    @elseif ($log->label)
                                        {{ $log->label }}
                                    @else
                                        Adjustment
                                    @endif
                                    <span class="font-normal text-[#8C8474]">&middot; {{ str_replace('_', ' ', $log->action) }}</span>
                                </p>
                                <p class="text-xs text-[#8C8474]">
                                    {{ $log->created_at?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}
                                    @if ($log->actor) &middot; {{ $log->actor->name }} @endif
                                    @if ($log->phase) &middot; {{ $log->phase }} @endif
                                </p>
                                @if ($log->amount_before !== null || $log->amount_after !== null)
                                    <p class="text-xs text-[#6B6459] mt-0.5 tabular-nums">
                                        &#2547; {{ number_format((float) ($log->amount_before ?? 0), 0) }}
                                        &rarr; &#2547; {{ number_format((float) ($log->amount_after ?? 0), 0) }}
                                    </p>
                                @endif
                                @if ($log->order_total_before !== null || $log->order_total_after !== null)
                                    <p class="text-xs text-[#8C8474] tabular-nums">
                                        Order total: &#2547;{{ number_format((float) ($log->order_total_before ?? 0), 0) }}
                                        &rarr; &#2547;{{ number_format((float) ($log->order_total_after ?? 0), 0) }}
                                    </p>
                                @endif
                                @if ($log->note)
                                    <p class="text-xs text-[#6B6459] mt-0.5">{{ $log->note }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div :class="activeTab === 'history' ? 'block' : 'hidden xl:block'" class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
                <h2 class="mb-4 font-semibold">Order Timeline</h2>
                @if ($order->statusHistory->isEmpty())
                    <p class="text-sm text-[#8C8474]">No history recorded.</p>
                @else
                    <div class="space-y-4">
                        @foreach ($order->statusHistory as $entry)
                            <div class="border-l-2 border-[#C9A227] pl-4">
                                <p class="font-medium capitalize">{{ $entry->status }}</p>
                                <p class="text-xs text-[#8C8474]">{{ $entry->created_at?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}
                                    @if ($entry->changedBy) &middot; {{ $entry->changedBy->name }} @endif
                                </p>
                                @if ($entry->note)
                                    <p class="text-sm text-[#6B6459] mt-1">{{ $entry->note }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div :class="activeTab === 'overview' ? 'block' : 'hidden xl:block'" class="space-y-4 sm:space-y-6">
            @unless ($readOnly)
            <form wire:submit="saveStatus" class="space-y-4 rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
                <h2 class="font-semibold">Manage Order</h2>
                <div>
                    <label class="block text-sm font-medium mb-1">Status</label>
                    <select wire:model="status"
                        class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                        @foreach (['draft', 'new', 'confirmed', 'dispatched', 'delivered', 'returned', 'cancelled'] as $statusOption)
                            @if ($statusOption === 'draft' && ! $order->isAiDraft())
                                @continue
                            @endif
                            <option value="{{ $statusOption }}">{{ $statusOption === 'draft' ? 'Draft by AI' : ucfirst($statusOption) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Admin note</label>
                    <textarea wire:model="adminNote" rows="4"
                        class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"></textarea>
                </div>
                <button type="submit"
                    class="w-full rounded-full bg-[#C9A227] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#b8931f] transition">
                    Save Changes
                </button>
            </form>

            <div class="space-y-4 rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">Courier Dispatch</h2>
                    @if ($steadfastUrl = $order->steadfastConsignmentUrl())
                        <a href="{{ $steadfastUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            data-order-courier-link
                            title="Open {{ $order->courier?->name ?? 'Steadfast' }} consignment"
                            class="text-sm font-semibold text-[#C9A227] hover:underline">
                            {{ $order->courier?->name ?? 'Courier' }} ↗
                        </a>
                    @endif
                </div>

                <form wire:submit="updateCourierCharge" class="space-y-3 border-b border-[#E7DFCF] pb-4 text-sm">
                    <p class="text-xs font-medium uppercase tracking-wide text-[#8C8474]">Courier cost override</p>
                    @if ($order->isCourierChargeConfirmed())
                        <p class="rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-700">
                            Confirmed {{ $order->courier_charge_confirmed_at?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}
                            @if ($order->courierChargeConfirmedBy)
                                by {{ $order->courierChargeConfirmedBy->name }}
                            @endif
                        </p>
                    @elseif ($order->status === 'dispatched')
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                            Not confirmed yet. Check the courier panel for the final weight-based charge, then confirm.
                        </p>
                    @endif
                    <div>
                        <label class="block text-[#6B6459] mb-1">Courier charge (&#2547;)</label>
                        <input type="number" min="0" step="1" wire:model="courierChargeOverride"
                            class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                        @error('courierChargeOverride') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-[#6B6459] mb-1">Reason (optional)</label>
                        <input type="text" wire:model="courierChargeReason" placeholder="Why this override?"
                            class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="updateCourierCharge"
                            class="w-full rounded-full border border-[#C9A227] px-4 py-2 text-sm font-medium text-[#C9A227] hover:bg-[#FAF6EF] transition disabled:opacity-60">
                            <span wire:loading.remove wire:target="updateCourierCharge">Update courier cost</span>
                            <span wire:loading wire:target="updateCourierCharge">Saving…</span>
                        </button>
                        @if (! $order->isCourierChargeConfirmed() && in_array($order->status, ['dispatched', 'delivered'], true))
                            <button type="button"
                                wire:click="confirmCourierCharge"
                                wire:loading.attr="disabled"
                                wire:target="confirmCourierCharge"
                                class="w-full rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b8931f] transition disabled:opacity-60">
                                <span wire:loading.remove wire:target="confirmCourierCharge">Confirm charge</span>
                                <span wire:loading wire:target="confirmCourierCharge">Confirming…</span>
                            </button>
                        @endif
                    </div>
                </form>

                @if ($showCourierTracking)
                    <div class="space-y-3"
                        @if ($courierApiAvailable && ! $readOnly)
                            data-admin-courier-live-root
                            data-admin-courier-live-url="{{ route('admin.orders.live-courier-status') }}"
                            data-admin-courier-live-pending-ids='@json($courierLivePendingIds)'
                        @endif
                    >
                        @if ($courierApiAvailable && ! $readOnly)
                            <button type="button"
                                wire:click="clearCourierLiveStatus"
                                @disabled($courierLivePending)
                                class="rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs font-medium text-[#6B6459] hover:bg-[#FAF6EF] disabled:opacity-60">
                                {{ $courierLivePending ? 'Refreshing…' : 'Refresh tracking' }}
                            </button>
                        @endif
                        <x-admin.order-courier-tracking
                            :order="$order"
                            :events="$trackingEvents"
                            :courier-status="$courierStatus"
                            :pending="$courierLivePending"
                        />
                        @if ($order->dispatch_date)
                            <p class="text-xs text-[#8C8474]">Dispatched {{ $order->dispatch_date->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</p>
                        @endif
                    </div>
                    @unless ($readOnly)
                        @include('livewire.admin.partials.order-courier-tracking-edit')
                    @endunless
                @elseif ($order->isDispatchable())
                    @if ($apiCouriers->isNotEmpty())
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-medium text-[#6B6459] mb-1">Dispatch via API</label>
                                <select wire:model="apiCourierSlug"
                                    class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                                    @foreach ($apiCouriers as $apiCourier)
                                        <option value="{{ $apiCourier->slug }}">{{ $apiCourier->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="button" wire:click="dispatchViaApi" wire:loading.attr="disabled"
                                class="w-full rounded-full bg-[#1E1E1E] px-6 py-2.5 text-sm font-semibold text-white hover:bg-black transition disabled:opacity-60">
                                <span wire:loading.remove wire:target="dispatchViaApi">Dispatch via API</span>
                                <span wire:loading wire:target="dispatchViaApi">Dispatching…</span>
                            </button>
                        </div>
                    @else
                        <p class="text-sm text-[#8C8474]">No courier APIs are configured. Add credentials in <code class="text-xs">.env</code> to enable API dispatch.</p>
                    @endif

                    <div class="border-t border-[#E7DFCF] pt-4 space-y-3">
                        <p class="text-xs text-[#8C8474]">Or assign another courier manually:</p>
                        <select wire:model="courierId"
                            class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                            @foreach ($couriers as $courier)
                                <option value="{{ $courier->id }}">{{ $courier->name }}</option>
                            @endforeach
                        </select>
                        <input type="text" wire:model="manualTracker" placeholder="Tracking code"
                            class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                        @error('manualTracker') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        <button type="button" wire:click="dispatchManual"
                            class="w-full rounded-full border border-[#C9A227] px-6 py-2.5 text-sm font-medium text-[#C9A227] hover:bg-[#FAF6EF] transition">
                            Save Manual Dispatch
                        </button>
                    </div>
                @else
                    @unless ($readOnly)
                        @include('livewire.admin.partials.order-courier-tracking-edit')
                    @else
                        <p class="text-sm text-[#8C8474]">Dispatch is only available for new or confirmed orders without a tracker.</p>
                    @endunless
                @endif
            </div>
            @else
                @if (filled($order->admin_note))
                    <div class="space-y-2 rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
                        <h2 class="font-semibold">Admin note</h2>
                        <p class="text-sm text-[#6B6459] whitespace-pre-line">{{ $order->admin_note }}</p>
                    </div>
                @endif
            @endunless
        </div>
        </div>
    </div>

    @unless ($readOnly)
        @if ($showPartialModal)
            <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" wire:click.self="closePartialModal">
                <div class="w-full max-w-lg space-y-4 max-h-[85vh] overflow-y-auto rounded-xl border border-[#EFE7D6] bg-white p-6 shadow-xl" wire:click.stop>
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-semibold">
                                {{ $partialMode === 'delivered' ? 'Flag return (H/R)' : 'Partial return' }}
                            </h2>
                            <p class="mt-1 text-xs text-[#8C8474]">Order #{{ $order->order_number }}</p>
                        </div>
                        <button type="button" wire:click="closePartialModal" class="text-sm text-[#8C8474] hover:text-[#1E1E1E]">Close</button>
                    </div>

                    <div class="space-y-3">
                        @forelse ($partialItems as $item)
                            <div wire:key="show-partial-item-{{ $item['id'] }}" class="flex items-center gap-3 rounded-lg border border-[#EFE7D6] px-3 py-2">
                                @if ($item['image'])
                                    <img src="{{ $item['image'] }}" alt="" class="h-10 w-10 rounded object-cover">
                                @else
                                    <div class="h-10 w-10 rounded bg-[#FAF6EF]"></div>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium">{{ $item['name'] }}</p>
                                    <p class="text-xs text-[#8C8474]">Ordered: {{ $item['quantity'] }}</p>
                                </div>
                                <div class="w-24">
                                    <label class="mb-0.5 block text-[10px] uppercase tracking-wide text-[#8C8474]">Returned</label>
                                    <input type="number" min="0" max="{{ $item['quantity'] }}"
                                        wire:model="partialReturns.{{ $item['id'] }}"
                                        class="w-full rounded-lg border border-[#E0D6C2] px-2 py-1.5 text-sm">
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-[#8C8474]">No products on this order.</p>
                        @endforelse
                        @error('partialReturns') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        @error('partialReturns.*') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    @if ($partialMode === 'delivered')
                        <p class="text-xs text-[#8C8474]">
                            Status stays Delivered. Returned value is written off and the order moves to Return Pending until stock is received.
                        </p>
                    @else
                        <div>
                            <label class="mb-1 block text-sm font-medium">Collected Tk</label>
                            <input type="number" min="0" step="1" wire:model="partialCollectedTk"
                                class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                            @error('partialCollectedTk') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            <p class="mt-1 text-xs text-[#8C8474]">
                                Amount the rider collected (gross). Courier fee is not subtracted here.
                            </p>
                            <p class="mt-1 text-xs text-[#8C8474]">
                                Expected COD &#2547;{{ number_format((float) $partialExpectedCod, 0) }}
                                · Courier charge &#2547;{{ number_format((float) $partialCourierCharge, 0) }}
                            </p>
                            <p class="mt-1 text-xs text-[#8C8474]">
                                All products returned → Cancelled (net = collected − courier − packaging). Some kept → Delivered.
                            </p>
                        </div>
                    @endif

                    <div class="flex flex-wrap gap-3 pt-1">
                        <button type="button" wire:click="submitPartialReturn"
                            class="rounded-full bg-[#1E1E1E] px-6 py-2.5 text-sm font-semibold text-white hover:bg-black">
                            {{ $partialMode === 'delivered' ? 'Flag return' : 'Submit partial' }}
                        </button>
                        <button type="button" wire:click="closePartialModal"
                            class="rounded-full border border-[#E0D6C2] px-6 py-2.5 text-sm font-medium text-[#6B6459] hover:bg-[#FAF6EF]">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        @endif
    @endunless
</div>
