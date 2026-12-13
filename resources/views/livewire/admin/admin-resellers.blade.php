<div class="space-y-4" x-data @open-whatsapp.window="window.open($event.detail.url, '_blank', 'noopener,noreferrer')">
    <div class="flex items-center justify-between gap-3">
        <div>
            <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#1E1E1E]">Resellers</h1>
            <p class="text-xs text-[#8C8474]">Manage reseller applications, active partners, orders &amp; payouts</p>
        </div>
    </div>

    @if ($statusMessage)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-900">
            <span class="font-medium break-words">{{ $statusMessage }}</span>
            <div class="flex items-center gap-2 shrink-0">
                @if ($approvalWhatsappUrl)
                    <a href="{{ $approvalWhatsappUrl }}" target="_blank" rel="noopener noreferrer"
                        class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
                        Send Login on WhatsApp
                    </a>
                @endif
                <button type="button" wire:click="$set('statusMessage', null); $set('approvalWhatsappUrl', null)" class="text-emerald-700 hover:text-emerald-900 text-base leading-none">&times;</button>
            </div>
        </div>
    @endif

    {{-- Top 3 Tabs: Pending (default), Active, Suspended --}}
    <div class="grid grid-cols-3 gap-1.5 rounded-xl border border-[#EFE7D6] bg-white p-1.5">
        <button type="button" wire:click="setTab('pending')"
            class="flex items-center justify-center gap-1.5 rounded-lg px-2 py-2 text-xs sm:text-sm font-medium transition {{ $tab === 'pending' ? 'bg-[#C9A227] text-white shadow-sm' : 'text-[#6B6459] hover:bg-[#FAF6EF]' }}">
            <span>Pending</span>
            <span class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $tab === 'pending' ? 'bg-white/25 text-white' : 'bg-[#FAF6EF] text-[#7A6114]' }}">
                {{ $pendingCount }}
            </span>
        </button>

        <button type="button" wire:click="setTab('active')"
            class="flex items-center justify-center gap-1.5 rounded-lg px-2 py-2 text-xs sm:text-sm font-medium transition {{ $tab === 'active' ? 'bg-[#C9A227] text-white shadow-sm' : 'text-[#6B6459] hover:bg-[#FAF6EF]' }}">
            <span>Active</span>
            <span class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $tab === 'active' ? 'bg-white/25 text-white' : 'bg-[#FAF6EF] text-[#7A6114]' }}">
                {{ $activeCount }}
            </span>
        </button>

        <button type="button" wire:click="setTab('suspended')"
            class="flex items-center justify-center gap-1.5 rounded-lg px-2 py-2 text-xs sm:text-sm font-medium transition {{ $tab === 'suspended' ? 'bg-[#C9A227] text-white shadow-sm' : 'text-[#6B6459] hover:bg-[#FAF6EF]' }}">
            <span>Suspended</span>
            <span class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $tab === 'suspended' ? 'bg-white/25 text-white' : 'bg-[#FAF6EF] text-[#7A6114]' }}">
                {{ $suspendedCount }}
            </span>
        </button>
    </div>

    {{-- Reseller Detail View (when a reseller is clicked) --}}
    @if ($selectedReseller)
        @php
            $selDigits = preg_replace('/\D+/', '', (string) ($selectedReseller->phone ?? ''));
            $selWa = str_starts_with($selDigits, '88') ? $selDigits : ($selDigits !== '' ? '88' . ltrim($selDigits, '0') : '');
        @endphp

        <div class="space-y-4">
            <a href="{{ route('admin.users.resellers', ['tab' => $tab]) }}" wire:navigate
                class="inline-flex items-center gap-1.5 rounded-lg border border-[#E7DFCF] bg-white px-3 py-1.5 text-xs font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]">
                &larr; Back to {{ ucfirst($tab) }} list
            </a>

            {{-- Reseller Summary Card --}}
            <div class="rounded-2xl border border-[#EFE7D6] bg-white p-4 sm:p-5 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h2 class="text-lg font-semibold text-[#1E1E1E] truncate">{{ $selectedReseller->name }}</h2>
                            @if ($selectedReseller->is_active)
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">Active</span>
                            @else
                                <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-semibold text-rose-700">Suspended</span>
                            @endif
                        </div>
                        <div class="mt-1 space-y-0.5 text-xs text-[#6B6459]">
                            @if ($selectedReseller->phone)
                                <div>{{ $selectedReseller->phone }}</div>
                            @endif
                            <div class="truncate text-[#8C8474]">{{ $selectedReseller->email }}</div>
                        </div>
                    </div>

                    <div class="rounded-xl bg-[#FAF6EF] px-3.5 py-2 text-right">
                        <div class="text-[10px] font-medium uppercase tracking-wide text-[#8C8474]">Wallet Balance</div>
                        <div class="text-lg font-bold text-[#7A6114]">৳ {{ number_format($selectedBalance, 0) }}</div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-t border-[#F4EFE4] pt-3">
                    @if ($selWa !== '')
                        <a href="https://wa.me/{{ $selWa }}" target="_blank" rel="noopener noreferrer"
                            class="inline-flex items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-700 hover:bg-emerald-100">
                            WhatsApp
                        </a>
                    @endif
                    <button type="button"
                        wire:click="toggleResellerStatus({{ $selectedReseller->id }})"
                        wire:confirm="{{ $selectedReseller->is_active ? 'Suspend this reseller?' : 'Reactivate this reseller?' }}"
                        class="inline-flex items-center justify-center rounded-lg border px-3 py-1.5 text-xs font-medium {{ $selectedReseller->is_active ? 'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100' : 'border-emerald-200 bg-emerald-600 text-white hover:bg-emerald-700' }}">
                        {{ $selectedReseller->is_active ? 'Suspend' : 'Reactivate' }}
                    </button>
                </div>
            </div>

            {{-- 3 Detail Tabs Underneath: Active orders, Order history, Withdraw history --}}
            <div class="grid grid-cols-3 gap-1.5 rounded-xl border border-[#EFE7D6] bg-white p-1.5">
                <button type="button" wire:click="setDetailTab('active_orders')"
                    class="rounded-lg px-2 py-2 text-xs font-medium transition {{ $detailTab === 'active_orders' ? 'bg-[#1E1E1E] text-white' : 'text-[#6B6459] hover:bg-[#FAF6EF]' }}">
                    Active orders ({{ $activeOrders->count() }})
                </button>
                <button type="button" wire:click="setDetailTab('order_history')"
                    class="rounded-lg px-2 py-2 text-xs font-medium transition {{ $detailTab === 'order_history' ? 'bg-[#1E1E1E] text-white' : 'text-[#6B6459] hover:bg-[#FAF6EF]' }}">
                    Order history ({{ $orderHistory->count() }})
                </button>
                <button type="button" wire:click="setDetailTab('withdraw_history')"
                    class="rounded-lg px-2 py-2 text-xs font-medium transition {{ $detailTab === 'withdraw_history' ? 'bg-[#1E1E1E] text-white' : 'text-[#6B6459] hover:bg-[#FAF6EF]' }}">
                    Withdraw history ({{ $withdrawHistory->count() }})
                </button>
            </div>

            {{-- Detail Tab Content --}}
            @if ($detailTab === 'active_orders')
                @if ($activeOrders->isEmpty())
                    <div class="rounded-xl border border-dashed border-[#D8CDB6] bg-white p-8 text-center text-xs text-[#8C8474]">
                        No active orders right now.
                    </div>
                @else
                    <div class="space-y-2.5">
                        @foreach ($activeOrders as $order)
                            <a href="{{ route('admin.orders.show', $order) }}" wire:navigate
                                class="block rounded-xl border border-[#EFE7D6] bg-white p-3.5 hover:border-[#C9A227] transition">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-sm font-semibold text-[#1E1E1E]">#{{ $order->order_number ?? $order->id }}</span>
                                    <span class="rounded-full bg-[#FAF6EF] px-2 py-0.5 text-[10px] font-semibold uppercase text-[#7A6114]">
                                        {{ str_replace('_', ' ', (string) $order->status) }}
                                    </span>
                                </div>
                                <div class="mt-1 text-xs text-[#6B6459]">{{ $order->name }} · {{ $order->phone }}</div>
                                <div class="mt-2 flex items-center justify-between text-xs">
                                    <span class="text-[#8C8474]">{{ $order->created_at?->format('d M Y, h:i A') }}</span>
                                    <span class="font-semibold text-[#1E1E1E]">
                                        ৳ {{ number_format((float) $order->total, 0) }}
                                        @if ((float) ($order->reseller_margin ?? 0) > 0)
                                            <span class="text-emerald-700">(+৳{{ number_format((float) $order->reseller_margin, 0) }})</span>
                                        @endif
                                    </span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            @elseif ($detailTab === 'order_history')
                @if ($orderHistory->isEmpty())
                    <div class="rounded-xl border border-dashed border-[#D8CDB6] bg-white p-8 text-center text-xs text-[#8C8474]">
                        No orders placed by this reseller yet.
                    </div>
                @else
                    <div class="space-y-2.5">
                        @foreach ($orderHistory as $order)
                            <a href="{{ route('admin.orders.show', $order) }}" wire:navigate
                                class="block rounded-xl border border-[#EFE7D6] bg-white p-3.5 hover:border-[#C9A227] transition">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-sm font-semibold text-[#1E1E1E]">#{{ $order->order_number ?? $order->id }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase {{ $order->status === 'delivered' ? 'bg-emerald-100 text-emerald-700' : (in_array($order->status, ['cancelled', 'returned'], true) ? 'bg-rose-100 text-rose-700' : 'bg-[#FAF6EF] text-[#7A6114]') }}">
                                        {{ str_replace('_', ' ', (string) $order->status) }}
                                    </span>
                                </div>
                                <div class="mt-1 text-xs text-[#6B6459]">{{ $order->name }} · {{ $order->phone }}</div>
                                <div class="mt-2 flex items-center justify-between text-xs">
                                    <span class="text-[#8C8474]">{{ $order->created_at?->format('d M Y') }}</span>
                                    <span class="font-semibold text-[#1E1E1E]">
                                        ৳ {{ number_format((float) $order->total, 0) }}
                                        @if ((float) ($order->reseller_margin ?? 0) > 0)
                                            <span class="text-emerald-700">(+৳{{ number_format((float) $order->reseller_margin, 0) }})</span>
                                        @endif
                                    </span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            @elseif ($detailTab === 'withdraw_history')
                @if ($pendingPayoutRequests->isNotEmpty())
                    <div class="space-y-2">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-[#8C8474]">Pending Withdraw Requests</h3>
                        @foreach ($pendingPayoutRequests as $req)
                            <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-3.5 text-xs">
                                <div class="font-semibold text-[#1E1E1E]">{{ $req->title }}</div>
                                <div class="mt-0.5 text-[#6B6459]">{{ $req->description }}</div>
                                <div class="mt-1 text-[11px] text-[#8C8474]">{{ $req->created_at?->diffForHumans() }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($withdrawHistory->isEmpty())
                    <div class="rounded-xl border border-dashed border-[#D8CDB6] bg-white p-8 text-center text-xs text-[#8C8474]">
                        No completed withdrawals yet.
                    </div>
                @else
                    <div class="space-y-2.5">
                        @foreach ($withdrawHistory as $entry)
                            <div class="rounded-xl border border-[#EFE7D6] bg-white p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-sm font-semibold text-rose-700">- ৳ {{ number_format(abs((float) $entry->amount), 0) }}</span>
                                    <span class="text-[11px] text-[#8C8474]">{{ $entry->created_at?->format('d M Y, h:i A') }}</span>
                                </div>
                                @if ($entry->note)
                                    <p class="mt-1 text-xs text-[#6B6459]">{{ $entry->note }}</p>
                                @endif
                                <div class="mt-1.5 text-[11px] text-[#8C8474]">
                                    Balance after: ৳ {{ number_format((float) $entry->balance_after, 0) }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    @elseif ($selectedApplication)
        @php
            $selAppData = is_array($selectedApplication->data) ? $selectedApplication->data : [];
            $selAppPhone = (string) ($selAppData['phone'] ?? '');
            $selAppDigits = preg_replace('/\D+/', '', $selAppPhone);
            $selAppWa = str_starts_with($selAppDigits, '88') ? $selAppDigits : ($selAppDigits !== '' ? '88' . ltrim($selAppDigits, '0') : '');
        @endphp

        <div class="space-y-4">
            <button type="button" wire:click="closeDetail"
                class="inline-flex items-center gap-1.5 rounded-lg border border-[#E7DFCF] bg-white px-3 py-1.5 text-xs font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]">
                &larr; Back to Pending list
            </button>

            <div class="rounded-2xl border border-[#EFE7D6] bg-white p-4 sm:p-5 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h2 class="text-lg font-semibold text-[#1E1E1E]">{{ $selAppData['name'] ?? $selectedApplication->title }}</h2>
                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Pending</span>
                        </div>
                        @if ($selAppPhone !== '')
                            <p class="mt-0.5 text-sm font-medium text-[#7A6114]">{{ $selAppPhone }}</p>
                        @endif
                        <p class="mt-0.5 text-[11px] text-[#8C8474]">Applied {{ $selectedApplication->created_at?->format('d M Y, h:i A') }} ({{ $selectedApplication->created_at?->diffForHumans() }})</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl bg-[#FAF6EF] p-3.5 text-xs text-[#6B6459]">
                    <div>
                        <div class="text-[10px] font-semibold uppercase tracking-wide text-[#8C8474]">Facebook Page / Shop</div>
                        <div class="mt-0.5 font-medium text-[#1E1E1E]">{{ $selAppData['page_name'] ?: '—' }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-semibold uppercase tracking-wide text-[#8C8474]">City / District</div>
                        <div class="mt-0.5 font-medium text-[#1E1E1E]">{{ $selAppData['city'] ?: '—' }}</div>
                    </div>
                    @if (! empty($selAppData['note']))
                        <div class="sm:col-span-2">
                            <div class="text-[10px] font-semibold uppercase tracking-wide text-[#8C8474]">Note</div>
                            <div class="mt-0.5 text-[#1E1E1E]">{{ $selAppData['note'] }}</div>
                        </div>
                    @endif
                </div>

                @if ($selectedApplicationExistingUser)
                    <div class="rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2.5 text-xs text-sky-900">
                        Existing account found: <strong>{{ $selectedApplicationExistingUser->name }}</strong> ({{ $selectedApplicationExistingUser->email }}). Approving will add the <strong>reseller</strong> role to this existing account.
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-2 border-t border-[#F4EFE4] pt-3">
                    <button type="button"
                        wire:click="approveApplication({{ $selectedApplication->id }})"
                        wire:confirm="Approve and activate this reseller account?"
                        wire:loading.attr="disabled"
                        class="flex-1 sm:flex-none inline-flex items-center justify-center rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                        Approve Reseller
                    </button>
                    @if ($selAppWa !== '')
                        <a href="https://wa.me/{{ $selAppWa }}" target="_blank" rel="noopener noreferrer"
                            class="flex-1 sm:flex-none inline-flex items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-100">
                            WhatsApp
                        </a>
                    @endif
                    <button type="button"
                        wire:click="rejectApplication({{ $selectedApplication->id }})"
                        wire:confirm="Dismiss this reseller application?"
                        class="inline-flex items-center justify-center rounded-lg border border-[#E7DFCF] px-3 py-2 text-xs font-medium text-[#6B6459] hover:border-rose-300 hover:text-rose-700">
                        Reject
                    </button>
                    <button type="button"
                        wire:click="deleteApplication({{ $selectedApplication->id }})"
                        wire:confirm="Permanently delete this reseller application?"
                        title="Delete application"
                        aria-label="Delete application"
                        class="inline-flex items-center justify-center rounded-lg border border-rose-200 bg-rose-50 p-2 text-rose-600 hover:bg-rose-100 hover:text-rose-700">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    @else
        {{-- TAB 1: PENDING APPLICATIONS --}}
        @if ($tab === 'pending')
            @if ($pendingApplications->isEmpty())
                <div class="rounded-2xl border border-dashed border-[#D8CDB6] bg-white p-10 text-center">
                    <p class="text-sm font-medium text-[#6B6459]">No pending reseller applications.</p>
                    <p class="mt-1 text-xs text-[#8C8474]">New applications from /reseller-program will appear here.</p>
                </div>
            @else
                <div class="space-y-3">
                    @foreach ($pendingApplications as $item)
                        @php
                            $data = is_array($item->data) ? $item->data : [];
                            $appPhone = (string) ($data['phone'] ?? '');
                            $appDigits = preg_replace('/\D+/', '', $appPhone);
                            $appWa = str_starts_with($appDigits, '88') ? $appDigits : ($appDigits !== '' ? '88' . ltrim($appDigits, '0') : '');
                        @endphp
                        <div wire:click="selectApplication({{ $item->id }})"
                            class="cursor-pointer rounded-2xl border border-[#EFE7D6] bg-white p-4 space-y-3 hover:border-[#C9A227] hover:shadow-sm transition">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h3 class="text-base font-semibold text-[#1E1E1E]">{{ $data['name'] ?? $item->title }}</h3>
                                    @if ($appPhone !== '')
                                        <p class="text-xs font-medium text-[#7A6114]">{{ $appPhone }}</p>
                                    @endif
                                </div>
                                <div class="shrink-0 text-right">
                                    <span class="block text-[11px] text-[#8C8474]">{{ $item->created_at?->diffForHumans() }}</span>
                                    <span class="text-[11px] font-semibold text-[#C9A227]">Details &rarr;</span>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-xs text-[#6B6459]">
                                @if (! empty($data['page_name']))
                                    <div><span class="font-medium text-[#1E1E1E]">Page:</span> {{ $data['page_name'] }}</div>
                                @endif
                                @if (! empty($data['city']))
                                    <div><span class="font-medium text-[#1E1E1E]">City:</span> {{ $data['city'] }}</div>
                                @endif
                                @if (! empty($data['note']))
                                    <div class="sm:col-span-2"><span class="font-medium text-[#1E1E1E]">Note:</span> {{ $data['note'] }}</div>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2 border-t border-[#F4EFE4] pt-3" @click.stop>
                                <button type="button"
                                    wire:click.stop="approveApplication({{ $item->id }})"
                                    wire:confirm="Approve and activate this reseller account?"
                                    wire:loading.attr="disabled"
                                    class="flex-1 sm:flex-none inline-flex items-center justify-center rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                                    Approve
                                </button>
                                @if ($appWa !== '')
                                    <a href="https://wa.me/{{ $appWa }}" target="_blank" rel="noopener noreferrer"
                                        class="flex-1 sm:flex-none inline-flex items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-100">
                                        WhatsApp
                                    </a>
                                @endif
                                <button type="button"
                                    wire:click.stop="rejectApplication({{ $item->id }})"
                                    wire:confirm="Dismiss this reseller application?"
                                    class="inline-flex items-center justify-center rounded-lg border border-[#E7DFCF] px-3 py-2 text-xs font-medium text-[#6B6459] hover:border-rose-300 hover:text-rose-700">
                                    Reject
                                </button>
                                <button type="button"
                                    wire:click.stop="deleteApplication({{ $item->id }})"
                                    wire:confirm="Permanently delete this reseller application?"
                                    title="Delete application"
                                    aria-label="Delete application"
                                    class="inline-flex items-center justify-center rounded-lg border border-rose-200 bg-rose-50 p-2 text-rose-600 hover:bg-rose-100 hover:text-rose-700">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        @else
            {{-- TAB 2 & 3: ACTIVE / SUSPENDED RESELLERS --}}
            <div>
                <input type="search" wire:model.live.debounce.300ms="search"
                    placeholder="Search by name, phone, or email..."
                    class="w-full rounded-xl border border-[#E0D6C2] bg-white px-3.5 py-2.5 text-sm focus:border-[#C9A227] focus:outline-none">
            </div>

            @if ($resellers->isEmpty())
                <div class="rounded-2xl border border-dashed border-[#D8CDB6] bg-white p-10 text-center text-xs text-[#8C8474]">
                    No {{ $tab }} resellers found.
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach ($resellers as $reseller)
                        <div class="w-full rounded-2xl border border-[#EFE7D6] bg-white p-4 hover:border-[#C9A227] hover:shadow-sm transition space-y-3">
                            <a href="{{ route('admin.users.resellers.show', ['reseller' => $reseller->id, 'tab' => $tab]) }}"
                                wire:navigate
                                class="block text-left space-y-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-sm text-[#1E1E1E] truncate">{{ $reseller->name }}</div>
                                        <div class="text-xs text-[#6B6459] mt-0.5">{{ $reseller->phone ?: $reseller->email }}</div>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <div class="text-xs font-bold text-[#7A6114]">৳ {{ number_format($walletBalances[$reseller->id] ?? 0, 0) }}</div>
                                        <div class="text-[10px] text-[#8C8474]">Wallet</div>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between border-t border-[#F4EFE4] pt-2.5 text-[11px] text-[#6B6459]">
                                    <span>Active orders: <strong class="text-[#1E1E1E]">{{ $reseller->active_orders_count }}</strong></span>
                                    <span>Total: <strong class="text-[#1E1E1E]">{{ $reseller->total_orders_count }}</strong></span>
                                    <span class="font-semibold text-[#C9A227]">Details &rarr;</span>
                                </div>
                            </a>
                            @if ($tab === 'active' && ! empty($reseller->phone))
                                <div class="border-t border-[#F4EFE4] pt-2.5">
                                    <button type="button"
                                        wire:click="sendLoginCredentials({{ $reseller->id }})"
                                        wire:confirm="Generate a new temporary password and send login credentials to {{ $reseller->name }} on WhatsApp?"
                                        wire:loading.attr="disabled"
                                        class="w-full inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-100">
                                        Send Login on WhatsApp
                                    </button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        @endif
    @endif
</div>
