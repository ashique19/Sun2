<div wire:key="admin-orders-{{ $segment }}-{{ $listRevision }}" @class(['pb-28 sm:pb-20' => ! $readOnly && $selectedCount > 0])>
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <h1 class="font-serif text-3xl font-semibold">{{ $segmentLabel }} Orders</h1>
        <div class="flex flex-wrap items-center gap-2">
            @if ($liveCourierRefresh && $courierApiAvailable && ! $readOnly)
                <button type="button"
                    wire:click="clearCourierLiveStatuses"
                    @disabled($courierLivePending)
                    class="rounded-lg border border-[#E0D6C2] bg-white px-4 py-2 text-sm font-medium text-[#6B6459] hover:bg-[#FAF6EF] disabled:opacity-60">
                    {{ $courierLivePending ? 'Refreshing…' : 'Refresh tracking' }}
                </button>
            @endif
            @unless ($readOnly)
                <a href="{{ route('admin.orders.create') }}"
                    class="rounded-lg bg-[#C9A227] px-4 py-2 text-sm font-medium text-white hover:bg-[#b89220] transition">
                    Create order
                </a>
            @endunless
            @if ($segment === 'dispatched')
                <button type="button"
                    wire:click="toggleDispatchBreakdown"
                    title="Dispatch date & category breakdown"
                    aria-label="Dispatch breakdown"
                    aria-expanded="{{ $showDispatchBreakdown ? 'true' : 'false' }}"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg border transition {{ $showDispatchBreakdown ? 'border-[#C9A227] bg-[#C9A227] text-white' : 'border-[#E0D6C2] bg-white text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227]' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4" aria-hidden="true">
                        <path d="M3 3v18h18" />
                        <path d="M7 16v-4" />
                        <path d="M12 16V8" />
                        <path d="M17 16v-7" />
                    </svg>
                </button>
            @endif
        </div>
    </div>

    @if ($segment === 'dispatched' && $showDispatchBreakdown && $dispatchBreakdown !== null)
        <div class="mb-6 rounded-2xl border border-[#E7DFCF] bg-white overflow-hidden" wire:key="dispatched-breakdown-panel">
            <div class="flex items-center justify-between gap-3 border-b border-[#E7DFCF] bg-[#FAF6EF] px-4 py-2.5">
                <div>
                    <h2 class="text-sm font-semibold text-[#1E1E1E]">Dispatch Date &amp; Category Breakdown</h2>
                    <p class="text-[11px] text-[#8C8474]">Tap a date or category to filter orders below.</p>
                </div>
                <div class="flex items-center gap-2">
                    @if ($dispatchDateFilter !== '' || $dispatchCategoryFilter !== '')
                        <button type="button"
                            wire:click="clearDispatchBreakdownFilter"
                            class="rounded-full border border-[#C9A227] bg-white px-2.5 py-0.5 text-[11px] font-medium text-[#7A6114] hover:bg-[#FAF6EF]">
                            Clear filter
                        </button>
                    @endif
                    <button type="button"
                        wire:click="toggleDispatchBreakdown"
                        class="rounded-md px-2 py-1 text-sm leading-none text-[#8C8474] hover:text-[#1E1E1E]"
                        aria-label="Close breakdown">
                        &times;
                    </button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs sm:text-sm">
                    <thead class="border-b border-[#E7DFCF] bg-[#FAF6EF]/60 text-[11px] uppercase tracking-wide text-[#8C8474]">
                        <tr>
                            <th class="px-2 py-2 text-left font-medium">Dispatch Date</th>
                            <th class="px-2 py-2 text-right font-medium">O.Q.</th>
                            <th class="px-2 py-2 text-right font-medium">O.V.</th>
                        </tr>
                    </thead>
                    @forelse ($dispatchBreakdown['days'] as $day)
                        @php
                            $canExpand = $day['categories'] !== [];
                            $isDayActive = $dispatchDateFilter === $day['date'] && $dispatchCategoryFilter === '';
                        @endphp
                        <tbody x-data="{ open: {{ $dispatchDateFilter === $day['date'] ? 'true' : 'false' }} }"
                            class="divide-y divide-[#E7DFCF] border-b border-[#E7DFCF] last:border-b-0"
                            wire:key="dispatch-day-group-{{ $day['date'] }}">
                            <tr class="{{ $isDayActive ? 'bg-amber-50/80' : 'hover:bg-[#FAF6EF]/50' }}">
                                <td class="px-2 py-2 font-medium tabular-nums">
                                    <div class="flex items-center gap-1.5">
                                        @if ($canExpand)
                                            <button type="button"
                                                @click="open = ! open"
                                                :aria-expanded="open"
                                                aria-label="Show category breakdown for {{ $day['label'] }}"
                                                class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded border border-[#E0D6C2] bg-white text-[11px] font-bold leading-none text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227]">
                                                <span x-show="! open">+</span>
                                                <span x-show="open" x-cloak>&minus;</span>
                                            </button>
                                        @else
                                            <span class="inline-flex h-5 w-5 shrink-0" aria-hidden="true"></span>
                                        @endif
                                        <button type="button"
                                            wire:click="filterByDispatchBreakdown('{{ $day['date'] }}')"
                                            class="text-left underline decoration-[#E0D6C2] underline-offset-2 hover:text-[#C9A227] {{ $isDayActive ? 'text-[#7A6114] font-semibold' : '' }}">
                                            {{ $day['label'] }}
                                        </button>
                                    </div>
                                </td>
                                <td class="px-2 py-2 text-right tabular-nums">{{ number_format($day['order_qty']) }}</td>
                                <td class="px-2 py-2 text-right tabular-nums">{{ number_format($day['order_value'], 0) }}</td>
                            </tr>
                            @foreach ($day['categories'] as $categoryRow)
                                @php
                                    $catFilterValue = $categoryRow['category_id'] !== null ? (string) $categoryRow['category_id'] : 'none';
                                    $isCatActive = $dispatchDateFilter === $day['date'] && $dispatchCategoryFilter === $catFilterValue;
                                @endphp
                                <tr x-show="open"
                                    x-cloak
                                    class="{{ $isCatActive ? 'bg-amber-50 text-[#7A6114] font-medium' : 'bg-[#FAF6EF]/40 text-[#6B6459] hover:bg-[#FAF6EF]' }}"
                                    wire:key="dispatch-day-cat-{{ $day['date'] }}-{{ $catFilterValue }}">
                                    <td class="px-2 py-1.5 pl-8">
                                        <button type="button"
                                            wire:click="filterByDispatchBreakdown('{{ $day['date'] }}', '{{ $catFilterValue }}')"
                                            class="block max-w-full truncate text-left text-[11px] sm:text-xs underline decoration-[#E0D6C2] underline-offset-2 hover:text-[#C9A227]"
                                            title="{{ $categoryRow['name'] }}">
                                            {{ $categoryRow['name'] }}
                                        </button>
                                    </td>
                                    <td class="px-2 py-1.5 text-right tabular-nums text-[11px] sm:text-xs">{{ number_format($categoryRow['order_qty']) }}</td>
                                    <td class="px-2 py-1.5 text-right tabular-nums text-[11px] sm:text-xs">{{ number_format($categoryRow['order_value'], 0) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    @empty
                        <tbody>
                            <tr>
                                <td colspan="3" class="px-3 py-6 text-center text-[#8C8474]">No dispatched orders found.</td>
                            </tr>
                        </tbody>
                    @endforelse
                    @if ($dispatchBreakdown['days'] !== [])
                        <tfoot class="border-t border-[#E7DFCF] bg-[#FAF6EF] font-semibold">
                            <tr>
                                <td class="px-2 py-2">Total</td>
                                <td class="px-2 py-2 text-right tabular-nums">{{ number_format($dispatchBreakdown['totals']['order_qty']) }}</td>
                                <td class="px-2 py-2 text-right tabular-nums">{{ number_format($dispatchBreakdown['totals']['order_value'], 0) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @endif

    @unless ($readOnly)
        @php
            $primaryKeys = ['new', 'draft-ai', 'dispatched'];
            $primarySegments = array_intersect_key($segments, array_flip($primaryKeys));
            $secondarySegments = array_diff_key($segments, array_flip($primaryKeys));
            $filtersActive = ($search ?? '') !== '' || $dateFrom !== '' || $dateTo !== '';
            $expandByDefault = ! in_array($segment, $primaryKeys, true) || $filtersActive;
        @endphp
        <div x-data="{ showFilters: {{ $expandByDefault ? 'true' : 'false' }} }" class="mb-6">
            <div class="flex flex-wrap items-center gap-2">
                @foreach ($primarySegments as $segmentKey => $segmentName)
                    <button type="button"
                        wire:key="segment-tab-{{ $segmentKey }}"
                        wire:click="switchSegment('{{ $segmentKey }}')"
                        wire:loading.attr="disabled"
                        class="rounded-full px-4 py-1.5 text-sm border transition disabled:opacity-60 {{ $segment === $segmentKey ? 'border-[#C9A227] bg-[#C9A227] text-white font-medium' : 'border-[#E0D6C2] bg-white text-[#6B6459] hover:bg-[#FAF6EF]' }}">
                        {{ $segmentName }}
                    </button>
                @endforeach

                <button type="button"
                    x-on:click="showFilters = ! showFilters"
                    :class="showFilters ? 'border-[#C9A227] bg-[#C9A227] text-white' : 'border-[#E0D6C2] bg-white text-[#6B6459] hover:bg-[#FAF6EF]'"
                    :aria-expanded="showFilters.toString()"
                    aria-label="Toggle more tabs and search"
                    title="More tabs & search"
                    class="inline-flex items-center gap-1 rounded-full border px-3 py-1.5 text-sm transition">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 0 1-.659 1.591l-5.432 5.432a2.25 2.25 0 0 0-.659 1.591v2.927a2.25 2.25 0 0 1-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 0 0-.659-1.591L3.659 7.409A2.25 2.25 0 0 1 3 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0 1 12 3Z" />
                    </svg>
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5 transition-transform" :class="showFilters ? 'rotate-180' : ''">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>
            </div>

            <div x-show="showFilters" x-cloak class="mt-3 flex flex-wrap gap-2">
                @foreach ($secondarySegments as $segmentKey => $segmentName)
                    <button type="button"
                        wire:key="segment-tab-{{ $segmentKey }}"
                        wire:click="switchSegment('{{ $segmentKey }}')"
                        wire:loading.attr="disabled"
                        class="rounded-full px-4 py-1.5 text-sm border transition disabled:opacity-60 {{ $segment === $segmentKey ? 'border-[#C9A227] bg-[#C9A227] text-white font-medium' : 'border-[#E0D6C2] bg-white text-[#6B6459] hover:bg-[#FAF6EF]' }}">
                        {{ $segmentName }}
                    </button>
                @endforeach
            </div>

            <div x-show="showFilters" x-cloak class="mt-4 rounded-xl border border-[#EFE7D6] bg-white p-4 space-y-3">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search order #, name, phone…"
                    class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-[#6B6459]">
                            {{ $segment === 'dispatched' ? 'Dispatch from' : 'Order from' }}
                        </label>
                        <input type="date" wire:model.live="dateFrom"
                            class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-[#6B6459]">
                            {{ $segment === 'dispatched' ? 'Dispatch to' : 'Order to' }}
                        </label>
                        <input type="date" wire:model.live="dateTo"
                            class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                    </div>
                    @if ($dateFrom !== '' || $dateTo !== '')
                        <button type="button" wire:click="clearDateRange"
                            class="col-span-2 rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm font-medium text-[#6B6459] hover:bg-[#FAF6EF] sm:col-span-1">
                            Clear dates
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endunless

    @if ($readOnly)
        <div class="space-y-3" wire:loading.class="opacity-60" wire:target="switchSegment,search,dateFrom,dateTo,clearDateRange,nextPage,previousPage,gotoPage" wire:key="moderator-orders-{{ $segment }}-{{ $listRevision }}">
            @php($lastGroupKey = null)
            @forelse ($orders as $order)
                @php($adminNote = filled($order->admin_note) ? \Illuminate\Support\Str::of($order->admin_note)->replace(['<br />', '<br/>', '<br>'], "\n")->stripTags()->trim() : null)
                @php($courierNote = filled($order->courier_note) ? \Illuminate\Support\Str::of($order->courier_note)->replace(['<br />', '<br/>', '<br>'], "\n")->stripTags()->trim() : null)
                @php($customerNote = filled($order->customer_note) ? \Illuminate\Support\Str::of($order->customer_note)->replace(['<br />', '<br/>', '<br>'], "\n")->stripTags()->trim() : null)
                @php($groupDate = $order->placed_at)
                @php($groupKey = $groupDate?->timezone('Asia/Dhaka')->toDateString() ?? '_none')
                @if ($groupKey !== $lastGroupKey)
                    <x-admin.order-date-heading
                        :date="$groupDate"
                        kind="order"
                        :count="$dateGroupCounts[$groupKey] ?? null"
                    />
                    @php($lastGroupKey = $groupKey)
                @endif
                <article wire:key="order-card-{{ $order->id }}" class="rounded-xl border border-[#EFE7D6] bg-white p-4">
                    <div class="flex flex-col gap-4 sm:flex-row sm:flex-wrap sm:items-start sm:justify-between">
                        <div class="min-w-0 sm:flex-1">
                            <div class="font-medium text-[#1E1E1E]">{{ $order->name }}</div>
                            <div class="text-sm text-[#8C8474]">{{ $order->phone }}</div>
                            @if ($customerRisk = $customerRiskByOrderId[$order->id] ?? null)
                                <span data-customer-risk="{{ $customerRisk['level'] }}" @class([
                                    'mt-1 inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold',
                                    'bg-rose-100 text-rose-800' => $customerRisk['level'] === 'high_risk',
                                    'bg-amber-100 text-amber-800' => $customerRisk['level'] === 'caution',
                                    'bg-emerald-100 text-emerald-800' => $customerRisk['level'] === 'repeat',
                                ])>{{ $customerRisk['label'] }}</span>
                            @endif
                            <x-admin.order-placed-by :order="$order" class="mt-0.5" />
                            @php($areaCity = collect([$order->area, $order->city])->filter()->implode(', '))
                            @if ($areaCity !== '' || filled($order->address))
                                <div x-data="{ open: false }" class="mt-1">
                                    <button type="button"
                                        @click="open = ! open"
                                        class="text-left text-sm leading-relaxed text-[#6B6459] hover:text-[#C9A227]">
                                        {{ $areaCity !== '' ? $areaCity : 'Show address' }}
                                    </button>
                                    @if (filled($order->address))
                                        <p x-show="open" x-cloak class="mt-1 text-sm leading-relaxed text-[#1E1E1E] break-words">{{ $order->address }}</p>
                                    @endif
                                </div>
                            @endif
                            @if ($order->is_replacement)
                                <span title="Exchange order"
                                    class="mt-1 inline-flex items-center rounded border border-sky-200 bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-sky-700">
                                    Exc
                                </span>
                            @endif
                            <x-admin.order-exchange-links :order="$order" />
                        </div>
                        <div class="grid w-full grid-cols-2 gap-3 sm:w-auto sm:min-w-[14rem] sm:flex-1 sm:grid-cols-2 md:grid-cols-3">
                            @forelse ($order->items as $item)
                                <x-order-product-thumb
                                    :item="$item"
                                    size="md"
                                    show-quantity
                                />
                            @empty
                                <span class="col-span-full text-sm text-[#8C8474]">—</span>
                            @endforelse
                        </div>
                        <x-admin.order-list-economics :order="$order" class="sm:min-w-[5.5rem]" />
                    </div>
                    @if ($adminNote || $courierNote || $customerNote)
                        <div class="mt-3 space-y-2 border-t border-[#EFE7D6] pt-3">
                            @if ($adminNote)
                                <div class="rounded-lg border-2 border-rose-500 bg-rose-50 px-3 py-2.5">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-rose-700">Admin</p>
                                    <p class="mt-1 text-sm font-medium leading-relaxed text-rose-800 whitespace-pre-line break-words">{{ $adminNote }}</p>
                                </div>
                            @endif
                            @if ($customerNote)
                                <div class="rounded-lg border border-[#E7DFCF] bg-white px-3 py-2.5">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Customer note</p>
                                    <p class="mt-1 text-sm leading-relaxed text-[#1E1E1E] whitespace-pre-line break-words">{{ $customerNote }}</p>
                                </div>
                            @endif
                            @if ($courierNote)
                                <div class="rounded-lg border border-[#E7DFCF] bg-[#FAF6EF]/60 px-3 py-2.5">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Courier</p>
                                    <p class="mt-1 text-sm leading-relaxed text-[#1E1E1E] whitespace-pre-line break-words">{{ $courierNote }}</p>
                                </div>
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <div class="rounded-xl border border-[#EFE7D6] bg-white px-4 py-8 text-center text-[#8C8474]">No orders found.</div>
            @endforelse

            @if ($orders->hasPages())
                <div class="rounded-xl border border-[#EFE7D6] bg-white px-4 py-3">{{ $orders->links() }}</div>
            @endif
        </div>
    @else
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <label class="inline-flex items-center gap-2 text-sm text-[#6B6459] cursor-pointer" title="Select all on this page">
                <input type="checkbox"
                    wire:key="select-all-{{ $isPageFullySelected ? 'on' : 'off' }}"
                    wire:click.prevent="togglePageSelection"
                    @checked($isPageFullySelected)
                    @disabled($orders->isEmpty())
                    class="rounded border-[#C9A227] text-[#C9A227] focus:ring-[#C9A227] disabled:opacity-40">
                <span>Select page</span>
            </label>
        </div>

        <div class="space-y-3" wire:loading.class="opacity-60" wire:target="switchSegment,search,dateFrom,dateTo,clearDateRange,nextPage,previousPage,gotoPage" wire:key="staff-orders-{{ $segment }}-{{ $listRevision }}"
            @if ($liveCourierRefresh && $courierApiAvailable && ! $readOnly)
                data-admin-courier-live-root
                data-admin-courier-live-url="{{ route('admin.orders.live-courier-status') }}"
                data-admin-courier-live-pending-ids='@json($courierLivePendingIds)'
            @endif
        >
            @php($lastGroupKey = null)
            @php($groupByDate = in_array($segment, ['new', 'dispatched'], true))
            @forelse ($orders as $order)
                @php($isSelected = in_array($order->id, $selectedIds, true))
                @php($adminNote = filled($order->admin_note) ? \Illuminate\Support\Str::of($order->admin_note)->replace(['<br />', '<br/>', '<br>'], "\n")->stripTags()->trim() : null)
                @php($courierNote = filled($order->courier_note) ? \Illuminate\Support\Str::of($order->courier_note)->replace(['<br />', '<br/>', '<br>'], "\n")->stripTags()->trim() : null)
                @php($customerNote = filled($order->customer_note) ? \Illuminate\Support\Str::of($order->customer_note)->replace(['<br />', '<br/>', '<br>'], "\n")->stripTags()->trim() : null)
                @php($areaCity = collect([$order->area, $order->city])->filter()->implode(', '))
                @if ($groupByDate)
                    @php($groupDate = $segment === 'dispatched' ? $order->dispatch_date : $order->placed_at)
                    @php($groupKey = $groupDate?->timezone('Asia/Dhaka')->toDateString() ?? '_none')
                    @if ($groupKey !== $lastGroupKey)
                        <x-admin.order-date-heading
                            :date="$groupDate"
                            :kind="$segment === 'dispatched' ? 'dispatch' : 'order'"
                            :count="$dateGroupCounts[$groupKey] ?? null"
                        />
                        @php($lastGroupKey = $groupKey)
                    @endif
                @endif
                <article wire:key="order-card-{{ $order->id }}"
                    @class([
                        'rounded-xl border bg-white p-4',
                        'border-[#C9A227] bg-[#FAF6EF]/50' => $isSelected,
                        'border-[#EFE7D6]' => ! $isSelected,
                    ])>
                    <div class="flex items-start gap-3">
                        <input type="checkbox"
                            wire:key="order-select-{{ $order->id }}-{{ $isSelected ? 'on' : 'off' }}"
                            wire:click.prevent="toggleOrder({{ $order->id }})"
                            @checked($isSelected)
                            class="mt-1 rounded border-[#C9A227] text-[#C9A227] focus:ring-[#C9A227]">

                        <div class="min-w-0 flex-1 space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <a href="{{ route('admin.orders.show', $order) }}" wire:navigate class="font-medium text-[#C9A227] hover:underline">
                                            #{{ $order->order_number }}
                                        </a>
                                        @if ($order->is_replacement)
                                            <span title="Exchange order"
                                                class="inline-flex items-center rounded border border-sky-200 bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-sky-700">
                                                Exc
                                            </span>
                                        @endif
                                        <x-admin.order-exchange-links :order="$order" />
                                        <span @class([
                                            'rounded-full px-2 py-0.5 text-[11px] capitalize',
                                            'bg-amber-50 text-amber-800 border border-amber-200' => $order->status === 'draft',
                                            'bg-[#FAF6EF] text-[#6B6459]' => $order->status !== 'draft',
                                        ])>{{ $order->status === 'draft' ? 'Draft by AI' : $order->status }}</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-[#8C8474]">{{ $order->placed_at?->format('d M Y') }}</p>
                                    <x-admin.order-placed-by :order="$order" class="mt-0.5" />
                                    @if (! $showCourierTracking && ($steadfastUrl = $order->steadfastConsignmentUrl()))
                                        <p class="mt-0.5 text-xs">
                                            <a href="{{ $steadfastUrl }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="font-medium text-[#C9A227] hover:underline"
                                                title="Open Steadfast consignment">
                                                {{ $order->courier?->name ?? 'Steadfast' }} ↗
                                            </a>
                                            @if ($order->courier_tracker)
                                                <span class="text-[#8C8474]">· {{ $order->courier_tracker }}</span>
                                            @endif
                                        </p>
                                    @endif
                                </div>
                                <x-admin.order-list-economics :order="$order" :show-due="true" />
                            </div>

                            <div class="min-w-0">
                                @if ($order->user_id)
                                    <a href="{{ route('admin.customers.show', $order->user_id) }}" wire:navigate
                                        class="font-medium text-[#C9A227] hover:underline">
                                        {{ $order->name }}
                                    </a>
                                @else
                                    <div class="font-medium text-[#1E1E1E]">{{ $order->name }}</div>
                                @endif
                                <div class="mt-0.5 cursor-pointer"
                                    role="button"
                                    tabindex="0"
                                    title="Click to copy phone"
                                    data-phone="{{ $order->phone }}"
                                    onclick="window.sunCopyText(this.dataset.phone, this.querySelector('[data-copy-feedback]'))"
                                    onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); this.click(); }">
                                    <div class="flex flex-wrap items-center gap-1.5 text-sm text-[#8C8474]">
                                        <span>{{ $order->phone }}</span>
                                        <span data-copy-feedback class="hidden text-[10px] font-semibold uppercase text-emerald-600">Copied</span>
                                        @if ($customerRisk = $customerRiskByOrderId[$order->id] ?? null)
                                            <span data-customer-risk="{{ $customerRisk['level'] }}" @class([
                                                'inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold',
                                                'bg-rose-100 text-rose-800' => $customerRisk['level'] === 'high_risk',
                                                'bg-amber-100 text-amber-800' => $customerRisk['level'] === 'caution',
                                                'bg-emerald-100 text-emerald-800' => $customerRisk['level'] === 'repeat',
                                            ])>{{ $customerRisk['label'] }}</span>
                                        @endif
                                    </div>
                                </div>
                                @if ($areaCity !== '' || filled($order->address))
                                    <div x-data="{ open: false }" class="mt-0.5">
                                        <button type="button"
                                            @click="open = ! open"
                                            class="text-left text-xs leading-snug text-[#8C8474] hover:text-[#C9A227]">
                                            {{ $areaCity !== '' ? $areaCity : 'Show address' }}
                                        </button>
                                        @if (filled($order->address))
                                            <p x-show="open" x-cloak class="mt-1 text-xs leading-snug text-[#6B6459] break-words">{{ $order->address }}</p>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            <div>
                                @if ($order->items->isEmpty())
                                    <span class="text-sm text-[#8C8474]">—</span>
                                @else
                                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                                        @foreach ($order->items as $item)
                                            <x-order-product-thumb
                                                :item="$item"
                                                size="md"
                                                show-quantity
                                                :show-return="$segment === 'return-pending'"
                                            />
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            @if ($adminNote || $courierNote || $customerNote)
                                <div class="space-y-2 border-t border-[#EFE7D6] pt-3">
                                    @if ($adminNote)
                                        <div class="rounded-lg border-2 border-rose-500 bg-rose-50 px-3 py-2.5">
                                            <p class="text-[11px] font-semibold uppercase tracking-wide text-rose-700">Admin</p>
                                            <p class="mt-1 text-sm font-medium leading-relaxed text-rose-800 whitespace-pre-line break-words">{{ $adminNote }}</p>
                                        </div>
                                    @endif
                                    @if ($customerNote)
                                        <div class="rounded-lg border border-[#E7DFCF] bg-white px-3 py-2.5">
                                            <div class="flex items-start justify-between gap-2">
                                                <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Customer note</p>
                                                <button type="button"
                                                    wire:click="clearCustomerNote({{ $order->id }})"
                                                    wire:confirm="Clear customer note on order #{{ $order->order_number }}?"
                                                    class="shrink-0 text-[11px] font-semibold text-[#8C8474] hover:text-rose-700">
                                                    Clear
                                                </button>
                                            </div>
                                            <p class="mt-1 text-sm leading-relaxed text-[#1E1E1E] whitespace-pre-line break-words">{{ $customerNote }}</p>
                                        </div>
                                    @endif
                                    @if ($courierNote)
                                        <div class="rounded-lg border border-[#E7DFCF] bg-[#FAF6EF]/60 px-3 py-2.5">
                                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Courier</p>
                                            <p class="mt-1 text-sm leading-relaxed text-[#1E1E1E] whitespace-pre-line break-words">{{ $courierNote }}</p>
                                        </div>
                                    @endif
                                </div>
                            @endif

                            @if ($segment === 'draft-ai')
                                <x-admin.open-new-order-offer
                                    :orders="$openNewByOrderId[$order->id] ?? []"
                                    :source-id="$order->id"
                                    class="border-t border-amber-200"
                                />
                            @endif

                            <div class="flex flex-wrap items-center gap-1.5 overflow-visible border-t border-[#EFE7D6] pt-3" data-order-actions>
                                @if ($segment === 'draft-ai')
                                    <button type="button"
                                        wire:click="confirmDraft({{ $order->id }})"
                                        wire:confirm="Confirm AI draft #{{ $order->order_number }} and move to New?"
                                        wire:loading.attr="disabled"
                                        wire:target="confirmDraft({{ $order->id }})"
                                        class="inline-flex h-8 items-center justify-center rounded-lg border border-emerald-200 bg-white px-2.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-60">
                                        Confirm → New
                                    </button>
                                    @if ($order->channel_conversation_id)
                                        <button type="button"
                                            wire:click="openConversation({{ $order->id }})"
                                            class="inline-flex h-8 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white px-2.5 text-xs font-semibold text-[#6B6459] hover:bg-[#FAF6EF]">
                                            Conversation
                                        </button>
                                    @endif
                                    <a href="{{ route('admin.orders.edit', $order) }}"
                                        class="inline-flex h-8 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white px-2.5 text-xs font-semibold text-[#6B6459] hover:bg-[#FAF6EF]">
                                        Edit
                                    </a>
                                    <button type="button"
                                        wire:click="deleteOrder({{ $order->id }})"
                                        wire:confirm="Discard AI draft #{{ $order->order_number }}?"
                                        title="Discard draft"
                                        class="inline-flex h-8 items-center justify-center rounded-lg border border-rose-200 bg-white px-2.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                        Discard
                                    </button>
                                @else
                                @if ($segment === 'new')
                                    <button type="button"
                                        wire:click="quickDispatch({{ $order->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="quickDispatch({{ $order->id }})"
                                        title="Dispatch via default courier"
                                        class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white px-2.5 text-xs font-semibold text-[#1E1E1E] hover:border-[#C9A227] hover:text-[#C9A227] disabled:opacity-60">
                                        <span wire:loading.remove wire:target="quickDispatch({{ $order->id }})">Dispatch</span>
                                        <span wire:loading wire:target="quickDispatch({{ $order->id }})">…</span>
                                    </button>
                                @endif
                                @if ($segment === 'dispatched')
                                    <div class="flex flex-wrap items-center gap-1.5" data-order-status-actions>
                                        <button type="button"
                                            wire:click="markDelivered({{ $order->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="markDelivered({{ $order->id }})"
                                            class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-emerald-200 bg-white px-2.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-60">
                                            Delivered
                                        </button>
                                        <button type="button"
                                            wire:click="openPartialReturn({{ $order->id }})"
                                            class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white px-2.5 text-xs font-semibold text-[#6B6459] hover:bg-[#FAF6EF]">
                                            Partial
                                        </button>
                                        <button type="button"
                                            wire:click="cancelAndReturn({{ $order->id }})"
                                            wire:confirm="Cancel &amp; return order #{{ $order->order_number }} with no delivery charge?"
                                            class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-rose-200 bg-white px-2.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                            Cancel/Return
                                        </button>
                                    </div>
                                @endif
                                @if ($segment === 'delivered' && ! $order->has_return)
                                    <button type="button"
                                        wire:click="toggleHasReturn({{ $order->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="toggleHasReturn({{ $order->id }})"
                                        title="Flag returned units (moves to Return Pending)"
                                        class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white px-2.5 text-xs font-semibold text-[#6B6459] hover:bg-[#FAF6EF] disabled:opacity-60">
                                        H/R
                                    </button>
                                @endif
                                @if ($segment === 'return-pending')
                                    @php($hasPendingReturn = (bool) $order->has_return)
                                    @php($hasReceivedReturn = $order->items->contains(fn ($item) => (bool) $item->return_received))
                                    <div class="flex flex-wrap items-center gap-1.5" data-order-status-actions>
                                        <button type="button"
                                            wire:click="markReturnReceived({{ $order->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="markReturnReceived({{ $order->id }})"
                                            @disabled(! $hasPendingReturn)
                                            class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-emerald-200 bg-white px-2.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-40">
                                            Received
                                        </button>
                                        <button type="button"
                                            wire:click="undoReturnReceived({{ $order->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="undoReturnReceived({{ $order->id }})"
                                            @disabled(! $hasReceivedReturn)
                                            class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-amber-200 bg-white px-2.5 text-xs font-semibold text-amber-700 hover:bg-amber-50 disabled:opacity-40">
                                            Undo
                                        </button>
                                        <button type="button"
                                            wire:click="toggleHasReturn({{ $order->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="toggleHasReturn({{ $order->id }})"
                                            @class([
                                                'inline-flex h-8 shrink-0 items-center justify-center rounded-lg border px-2.5 text-xs font-semibold disabled:opacity-60',
                                                'border-[#C9A227] bg-[#C9A227] text-white' => $order->has_return,
                                                'border-[#E0D6C2] bg-white text-[#6B6459] hover:bg-[#FAF6EF]' => ! $order->has_return,
                                            ])>
                                            H/R
                                        </button>
                                    </div>
                                @endif
                                <div class="flex shrink-0 flex-nowrap items-center gap-1.5" data-order-icon-actions>
                                    <x-admin.order-print-menu :order="$order" compact />
                                    <a href="{{ route('admin.orders.create', ['repeat' => $order->id]) }}"
                                        title="Repeat order"
                                        aria-label="Repeat order"
                                        data-order-action="repeat"
                                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[#E0D6C2] bg-white text-[#6B6459] hover:bg-[#FAF6EF]">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                                            <path fill="currentColor" d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z"/>
                                        </svg>
                                    </a>
                                    <button type="button"
                                        wire:click="deleteOrder({{ $order->id }})"
                                        wire:confirm="Delete order #{{ $order->order_number }} and restore product stock?"
                                        title="Delete order"
                                        aria-label="Delete order"
                                        data-order-action="delete"
                                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-rose-200 bg-white text-rose-700 hover:bg-rose-50">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                        </svg>
                                    </button>
                                </div>
                                @endif
                            </div>

                            @php($orderShowsTracking = $showCourierTracking || ($segment === 'all' && $order->hasCourierTracking()))
                            @if ($orderShowsTracking)
                                <x-admin.order-courier-tracking
                                    wire:key="order-tracking-{{ $order->id }}"
                                    :order="$order"
                                    :events="$trackingByOrder[$order->id]['events'] ?? []"
                                    :courier-status="$trackingByOrder[$order->id]['status'] ?? null"
                                    :pending="$trackingByOrder[$order->id]['pending'] ?? false"
                                />
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="rounded-xl border border-[#EFE7D6] bg-white px-4 py-8 text-center text-[#8C8474]">No orders found.</div>
            @endforelse

            @if ($orders->hasPages())
                <div class="rounded-xl border border-[#EFE7D6] bg-white px-4 py-3">{{ $orders->links() }}</div>
            @endif
        </div>
    @endif

    @teleport('body')
        <div wire:key="admin-orders-overlays">
            @unless ($readOnly)
            <div wire:key="admin-order-selection-bar"
                @class([
                    'admin-order-selection-bar fixed bottom-0 left-0 right-0 z-50',
                    'hidden' => $selectedCount === 0,
                ])
                role="status"
                aria-live="polite">
                <div class="mx-auto flex max-w-[1600px] flex-col gap-2 px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-6">
                    <div class="flex items-center justify-between gap-3 sm:justify-start sm:gap-4">
                        <button type="button" wire:click="clearSelection"
                            class="admin-order-selection-bar__clear shrink-0 text-xs transition">
                            Clear
                        </button>
                        <p class="min-w-0 text-right text-sm font-medium tabular-nums tracking-wide sm:text-left">
                            <span class="whitespace-nowrap">{{ number_format($selectedCount) }} selected</span>
                            <span class="text-white/50"> · </span>
                            <span class="whitespace-nowrap">&#2547; {{ number_format($selectedTotal, 0) }} Tk</span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($segment === 'new')
                            <button type="button" wire:click="openSendTo"
                                class="rounded-full bg-[#C9A227] px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-[#b8931f]">
                                Send to
                            </button>
                            <button type="button" wire:click="openDispatch"
                                class="rounded-full border border-white/40 bg-white/10 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20">
                                Dispatch
                            </button>
                        @endif
                        @if ($segment === 'draft-ai')
                            <button type="button"
                                wire:click="discardSelectedDrafts"
                                wire:confirm="Discard {{ $selectedCount }} selected AI draft order(s)?"
                                wire:loading.attr="disabled"
                                wire:target="discardSelectedDrafts"
                                class="rounded-full bg-rose-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-60">
                                Discard
                            </button>
                        @endif
                        @if ($segment === 'dispatched')
                            <button type="button" wire:click="openSendTo"
                                class="rounded-full bg-[#C9A227] px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-[#b8931f]">
                                Send to
                            </button>
                            <button type="button"
                                wire:click="markSelectedDelivered"
                                wire:confirm="Mark {{ $selectedCount }} selected order(s) as delivered?"
                                class="rounded-full bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
                                Delivered
                            </button>
                        @endif
                        <button type="button"
                            wire:click="listSelectedProducts"
                            wire:loading.attr="disabled"
                            wire:target="listSelectedProducts"
                            class="rounded-full border border-white/40 bg-white/10 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20 disabled:opacity-60">
                            List products
                        </button>
                        <button type="button"
                            wire:click="printSelected"
                            wire:loading.attr="disabled"
                            wire:target="printSelected"
                            class="rounded-full border border-white/40 bg-white/10 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-white/20 disabled:opacity-60">
                            Print
                        </button>
                    </div>
                </div>
            </div>

            <div>
                @if ($showSendToModal)
                    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" wire:click.self="closeSendModals">
                        <div class="w-full max-w-md rounded-xl border border-[#EFE7D6] bg-white p-6 shadow-xl space-y-4" wire:click.stop>
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h2 class="font-semibold text-lg">Send to courier</h2>
                                    <p class="text-xs text-[#8C8474] mt-1">
                                        @if ($segment === 'dispatched')
                                            Re-send {{ number_format($selectedCount) }} selected order(s) to the courier API.
                                            Tracking codes are replaced; status stays dispatched.
                                        @else
                                            Send {{ number_format($selectedCount) }} selected order(s) to the courier API.
                                            Status stays unchanged until you mark them dispatched.
                                        @endif
                                    </p>
                                </div>
                                <button type="button" wire:click="closeSendModals" class="text-sm text-[#8C8474] hover:text-[#1E1E1E]">Close</button>
                            </div>

                            @if ($apiCouriers->isEmpty())
                                <p class="text-sm text-rose-600">No courier APIs are configured. Add credentials in <code class="text-xs">.env</code>.</p>
                            @else
                                <div>
                                    <label class="block text-sm font-medium mb-1">Courier</label>
                                    <select wire:model="sendToCourierSlug"
                                        class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                                        @foreach ($apiCouriers as $apiCourier)
                                            <option value="{{ $apiCourier->slug }}">{{ $apiCourier->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('sendToCourierSlug') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                                </div>

                                <div class="flex flex-wrap gap-3 pt-1">
                                    <button type="button" wire:click="startBulkSend"
                                        class="rounded-full bg-[#C9A227] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#b8931f]">
                                        Start sending
                                    </button>
                                    <button type="button" wire:click="closeSendModals"
                                        class="rounded-full border border-[#E0D6C2] px-6 py-2.5 text-sm font-medium text-[#6B6459] hover:bg-[#FAF6EF]">
                                        Cancel
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            <div>
                @if ($showDispatchModal)
                    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" wire:click.self="closeSendModals">
                        <div class="w-full max-w-md rounded-xl border border-[#EFE7D6] bg-white p-6 shadow-xl space-y-4" wire:click.stop>
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h2 class="font-semibold text-lg">Dispatch orders</h2>
                                    <p class="text-xs text-[#8C8474] mt-1">
                                        Mark {{ number_format($selectedCount) }} selected order(s) as dispatched and update courier book balance.
                                    </p>
                                </div>
                                <button type="button" wire:click="closeSendModals" class="text-sm text-[#8C8474] hover:text-[#1E1E1E]">Close</button>
                            </div>

                            @if ($dispatchCouriers->isEmpty())
                                <p class="text-sm text-rose-600">No active couriers found. Add a courier first.</p>
                            @else
                                <div>
                                    <label class="block text-sm font-medium mb-1">Courier</label>
                                    <select wire:model="dispatchCourierId"
                                        class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                                        @foreach ($dispatchCouriers as $courier)
                                            <option value="{{ $courier->id }}">{{ $courier->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('dispatchCourierId') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                                </div>

                                <div class="flex flex-wrap gap-3 pt-1">
                                    <button type="button" wire:click="submitBulkDispatch"
                                        class="rounded-full bg-[#1E1E1E] px-6 py-2.5 text-sm font-semibold text-white hover:bg-black">
                                        Mark dispatched
                                    </button>
                                    <button type="button" wire:click="closeSendModals"
                                        class="rounded-full border border-[#E0D6C2] px-6 py-2.5 text-sm font-medium text-[#6B6459] hover:bg-[#FAF6EF]">
                                        Cancel
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            <div>
                @if ($showPartialModal)
                    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" wire:click.self="closePartialModal">
                        <div class="w-full max-w-lg rounded-xl border border-[#EFE7D6] bg-white p-6 shadow-xl space-y-4 max-h-[85vh] overflow-y-auto" wire:click.stop>
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h2 class="font-semibold text-lg">
                                        {{ $partialMode === 'delivered' ? 'Flag return (H/R)' : 'Partial return' }}
                                    </h2>
                                    <p class="text-xs text-[#8C8474] mt-1">Order #{{ $partialOrderNumber }}</p>
                                </div>
                                <button type="button" wire:click="closePartialModal" class="text-sm text-[#8C8474] hover:text-[#1E1E1E]">Close</button>
                            </div>

                            <div class="space-y-3">
                                @forelse ($partialItems as $item)
                                    <div wire:key="partial-item-{{ $item['id'] }}" class="flex items-center gap-3 rounded-lg border border-[#EFE7D6] px-3 py-2">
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
                                @error('partialCollectedTk') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                                <p class="mt-1 text-xs text-[#8C8474]">
                                    Amount the courier rider collected from the customer (gross).
                                    Recorded as-is — courier charge is not subtracted here.
                                    Returned item value is written off the bill so due does not linger.
                                </p>
                                <p class="mt-1 text-xs text-[#8C8474]">
                                    Expected COD &#2547;{{ number_format((float) $partialExpectedCod, 0) }}
                                    · Courier charge &#2547;{{ number_format((float) $partialCourierCharge, 0) }}
                                    (fee applies later in receivable = collected − courier charge − COD %)
                                </p>
                                <p class="mt-1 text-xs text-[#8C8474]">
                                    All products returned → Cancelled. Some kept → Delivered. Both set has_return.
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
            </div>

            <div>
                @if ($showBulkSendProgress)
                    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" @if (! $bulkSending) wire:click.self="closeSendModals" @endif>
                        <div class="w-full max-w-lg rounded-xl border border-[#EFE7D6] bg-white p-6 shadow-xl space-y-4 max-h-[85vh] flex flex-col" wire:click.stop>
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h2 class="font-semibold text-lg">Sending to {{ strtoupper($sendToCourierSlug) }}</h2>
                                    <p class="text-xs text-[#8C8474] mt-1">
                                        @if ($bulkSending)
                                            Sending selected orders to the courier API…
                                        @else
                                            Finished.
                                        @endif
                                    </p>
                                </div>
                                @unless ($bulkSending)
                                    <button type="button" wire:click="closeSendModals" class="text-sm text-[#8C8474] hover:text-[#1E1E1E]">Close</button>
                                @endunless
                            </div>

                            <ul class="space-y-2 overflow-y-auto flex-1 pr-1">
                                @foreach ($bulkSendRows as $row)
                                    <li wire:key="bulk-send-{{ $row['order_id'] }}"
                                        class="rounded-lg border border-[#EFE7D6] px-3 py-2 text-sm">
                                        <div class="flex items-start justify-between gap-3">
                                            <div>
                                                <p class="font-medium">#{{ $row['order_number'] }} · {{ $row['customer'] }}</p>
                                                @if ($row['message'])
                                                    <p class="text-xs mt-0.5 {{ $row['status'] === 'failed' ? 'text-rose-600' : 'text-[#6B6459]' }}">
                                                        {{ $row['message'] }}
                                                    </p>
                                                @endif
                                            </div>
                                            <span @class([
                                                'shrink-0 text-xs font-semibold uppercase tracking-wide',
                                                'text-[#8C8474]' => $row['status'] === 'pending',
                                                'text-amber-700' => $row['status'] === 'sending',
                                                'text-emerald-700' => $row['status'] === 'success',
                                                'text-rose-600' => $row['status'] === 'failed',
                                            ])>
                                                @switch($row['status'])
                                                    @case('pending') Waiting @break
                                                    @case('sending') Sending @break
                                                    @case('success') Success @break
                                                    @case('failed') Failed @break
                                                    @default {{ $row['status'] }}
                                                @endswitch
                                            </span>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>

                            @unless ($bulkSending)
                                <button type="button" wire:click="closeSendModals"
                                    class="rounded-full bg-[#1E1E1E] px-6 py-2.5 text-sm font-semibold text-white hover:bg-black self-start">
                                    Done
                                </button>
                            @endunless
                        </div>
                    </div>
                @endif
            </div>
            @endunless
        </div>
    @endteleport

    @if ($showConversationModal)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 sm:items-center"
            wire:click.self="closeConversation"
            role="dialog"
            aria-modal="true"
            aria-label="Channel conversation">
            <div class="flex max-h-[85vh] w-full max-w-lg flex-col overflow-hidden rounded-xl border border-[#EFE7D6] bg-white shadow-xl">
                <div class="flex items-start justify-between gap-3 border-b border-[#EFE7D6] px-4 py-3">
                    <div>
                        <h2 class="font-semibold text-[#1E1E1E]">{{ $conversationTitle }}</h2>
                        <p class="text-xs text-[#8C8474]">
                            @if ($conversationWithinWindow)
                                Within 24h reply window
                            @else
                                Outside 24h window — customer must message first
                            @endif
                        </p>
                    </div>
                    <button type="button" wire:click="closeConversation" class="text-sm text-[#8C8474] hover:text-[#1E1E1E]">Close</button>
                </div>
                <div class="flex-1 space-y-3 overflow-y-auto px-4 py-4">
                    @forelse ($conversationMessages as $message)
                        <div @class([
                            'max-w-[90%] rounded-lg px-3 py-2 text-sm',
                            'ml-auto bg-[#C9A227]/15 text-[#1E1E1E]' => $message['direction'] === 'outbound',
                            'mr-auto bg-[#FAF6EF] text-[#1E1E1E]' => $message['direction'] !== 'outbound',
                        ])>
                            @if (filled($message['body']))
                                <p class="whitespace-pre-wrap break-words">{{ $message['body'] }}</p>
                            @endif
                            @if (filled($message['media_url']))
                                <a href="{{ $message['media_url'] }}" target="_blank" rel="noopener" class="mt-1 inline-block text-xs text-[#C9A227] hover:underline">View attachment</a>
                            @endif
                            @if (filled($message['sent_at']))
                                <p class="mt-1 text-[10px] text-[#8C8474]">{{ $message['sent_at'] }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-[#8C8474]">No messages stored for this conversation.</p>
                    @endforelse
                </div>
                <div class="border-t border-[#EFE7D6] px-4 py-3">
                    @if ($conversationError)
                        <p class="mb-2 text-xs text-rose-600">{{ $conversationError }}</p>
                    @endif
                    <div class="flex gap-2">
                        <input type="text" wire:model="replyText" placeholder="Reply…"
                            class="min-w-0 flex-1 rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
                            wire:keydown.enter.prevent="sendConversationReply">
                        <button type="button"
                            wire:click="sendConversationReply"
                            wire:loading.attr="disabled"
                            class="rounded-lg bg-[#C9A227] px-3 py-2 text-sm font-semibold text-white hover:bg-[#b89220] disabled:opacity-60">
                            Send
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
