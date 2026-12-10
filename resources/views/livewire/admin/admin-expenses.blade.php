@php
    $currentMonthLabel = \Carbon\Carbon::create($year, $month, 1)->format('F Y');
    $deltaPct = $prevMonthTotal > 0 ? round((($monthTotal - $prevMonthTotal) / $prevMonthTotal) * 100, 1) : null;
    $hasExpenseFormErrors = $errors->hasAny(['title', 'amount', 'spent_on', 'category', 'kind', 'notes']);
    $hasReminderFormErrors = $errors->hasAny(['reminderTitle', 'reminderDueDay', 'reminderPromptType', 'reminderCategory', 'reminderDefaultAmount', 'reminderNotes', 'reminderIsActive']);
@endphp

<div
    x-data="{
        activeTab: @js($editingReminderId || $hasReminderFormErrors ? 'reminders' : 'expenses'),
        showAddExpense: @js($editingExpenseId || $hasExpenseFormErrors),
    }"
    x-on:expense-edit-started.window="
        activeTab = 'expenses';
        showAddExpense = true;
        $nextTick(() => {
            const form = document.getElementById('expense-form');
            form?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            form?.querySelector('[data-expense-title]')?.focus();
        });
    "
    x-on:expense-reminder-edit-started.window="
        activeTab = 'reminders';
        $nextTick(() => {
            const form = document.getElementById('expense-reminder-form');
            form?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            form?.querySelector('[data-reminder-title]')?.focus();
        });
    "
>
    {{-- Header + Month Stepper --}}
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#1E1E1E]">Expenses</h1>
            <p class="mt-0.5 text-xs sm:text-sm text-[#8C8474]">
                Indirect business costs (salary, rent, ads…). Feeds Analytics → Indirect.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex items-center overflow-hidden rounded-full border border-[#E0D6C2] bg-white shadow-2xs">
                <button type="button" wire:click="previousMonth"
                    class="px-3 py-1.5 text-sm font-semibold text-[#6B6459] hover:bg-[#FAF6EF] hover:text-[#1E1E1E]"
                    aria-label="Previous month">&lsaquo;</button>
                <select wire:model.live="month" aria-label="Month"
                    class="border-x border-[#EFE7D6] bg-white px-2 py-1.5 text-xs sm:text-sm font-medium text-[#1E1E1E] focus:outline-none">
                    @for ($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}">{{ \Carbon\Carbon::create(null, $m, 1)->format('M') }}</option>
                    @endfor
                </select>
                <select wire:model.live="year" aria-label="Year"
                    class="border-r border-[#EFE7D6] bg-white px-2 py-1.5 text-xs sm:text-sm font-medium text-[#1E1E1E] tabular-nums focus:outline-none">
                    @for ($y = now('Asia/Dhaka')->year; $y >= now('Asia/Dhaka')->year - 5; $y--)
                        <option value="{{ $y }}">{{ $y }}</option>
                    @endfor
                </select>
                <button type="button" wire:click="nextMonth"
                    class="px-3 py-1.5 text-sm font-semibold text-[#6B6459] hover:bg-[#FAF6EF] hover:text-[#1E1E1E]"
                    aria-label="Next month">&rsaquo;</button>
            </div>

            <button type="button"
                @click="activeTab = 'expenses'; showAddExpense = !showAddExpense"
                class="rounded-full bg-[#C9A227] px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-[#b8931f]">
                <span x-text="showAddExpense ? 'Close form' : '+ Add expense'">+ Add expense</span>
            </button>
        </div>
    </div>

    @if ($message)
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-medium text-emerald-800">{{ $message }}</div>
    @endif

    {{-- KPI Summary Strip --}}
    <div class="mb-5 grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-medium text-[#8C8474]">{{ $currentMonthLabel }} Total</span>
                @if ($deltaPct !== null)
                    <span @class([
                        'rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums',
                        'bg-rose-50 text-rose-700' => $deltaPct > 0,
                        'bg-emerald-50 text-emerald-700' => $deltaPct <= 0,
                    ])>
                        {{ $deltaPct > 0 ? '+' : '' }}{{ $deltaPct }}% vs prev
                    </span>
                @endif
            </div>
            <div class="mt-1.5 text-2xl font-bold tabular-nums text-[#1E1E1E]">&#2547; {{ number_format($monthTotal, 0) }}</div>
            <p class="mt-1 text-xs text-[#8C8474]">
                {{ $monthCount }} {{ $monthCount === 1 ? 'entry' : 'entries' }}
                @if ($prevMonthTotal > 0)
                    · Prev month: &#2547; {{ number_format($prevMonthTotal, 0) }}
                @endif
            </p>
        </div>

        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-medium text-[#8C8474]">Recurring vs One-time</span>
                <button type="button" wire:click="duplicateLastMonthRecurring"
                    class="text-[11px] font-semibold text-[#C9A227] hover:underline">
                    Copy last month’s recurring
                </button>
            </div>
            <div class="mt-2 space-y-1.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-[#6B6459]">Recurring</span>
                    <span class="font-semibold tabular-nums text-[#1E1E1E]">&#2547; {{ number_format($recurringTotal, 0) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-[#6B6459]">One-time</span>
                    <span class="font-semibold tabular-nums text-[#1E1E1E]">&#2547; {{ number_format($oneTimeTotal, 0) }}</span>
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4">
            <span class="text-xs font-medium text-[#8C8474]">Top Categories</span>
            @if ($categoryBreakdown === [])
                <p class="mt-2 text-xs text-[#8C8474]">No expenses recorded yet.</p>
            @else
                <div class="mt-2 space-y-1.5">
                    @foreach (array_slice($categoryBreakdown, 0, 3) as $catRow)
                        <button type="button"
                            wire:click="$set('filterCategory', '{{ $filterCategory === $catRow['key'] ? '' : $catRow['key'] }}')"
                            class="block w-full text-left group">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="font-medium text-[#1E1E1E] group-hover:text-[#C9A227]">{{ $catRow['label'] }}</span>
                                <span class="tabular-nums text-[#6B6459]">&#2547; {{ number_format($catRow['amount'], 0) }} ({{ $catRow['pct'] }}%)</span>
                            </div>
                            <div class="mt-0.5 h-1.5 w-full overflow-hidden rounded-full bg-[#F5EFE2]">
                                <div class="h-full rounded-full bg-[#C9A227]" style="width: {{ min(100, max(4, $catRow['pct'])) }}%"></div>
                            </div>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Section Tabs --}}
    <div class="mb-4 flex items-center gap-2 border-b border-[#EFE7D6]">
        <button type="button"
            @click="activeTab = 'expenses'"
            :class="activeTab === 'expenses' ? 'border-[#C9A227] text-[#1E1E1E] font-semibold' : 'border-transparent text-[#8C8474] hover:text-[#1E1E1E]'"
            class="-mb-px border-b-2 px-3 py-2 text-sm transition">
            Expenses <span class="ml-1 rounded-full bg-[#FAF6EF] px-2 py-0.5 text-xs tabular-nums text-[#6B6459]">{{ $monthCount }}</span>
        </button>
        <button type="button"
            @click="activeTab = 'reminders'"
            :class="activeTab === 'reminders' ? 'border-[#C9A227] text-[#1E1E1E] font-semibold' : 'border-transparent text-[#8C8474] hover:text-[#1E1E1E]'"
            class="-mb-px border-b-2 px-3 py-2 text-sm transition">
            Monthly reminders <span class="ml-1 rounded-full bg-[#FAF6EF] px-2 py-0.5 text-xs tabular-nums text-[#6B6459]">{{ $reminders->count() }}</span>
        </button>
    </div>

    {{-- EXPENSES TAB --}}
    <div x-show="activeTab === 'expenses'">
        {{-- Collapsible Add / Edit Expense Form --}}
        <div id="expense-form" x-show="showAddExpense" x-cloak class="mb-5 rounded-xl border border-[#C9A227]/40 bg-white p-4 sm:p-5 shadow-xs">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold {{ $editingExpenseId ? 'text-[#C9A227]' : 'text-[#1E1E1E]' }}">
                    {{ $editingExpenseId ? 'Edit expense' : 'Add expense' }}
                </h2>
                <button type="button" @click="showAddExpense = false" wire:click="cancelExpenseEdit" class="text-xs text-[#8C8474] hover:text-[#1E1E1E]">Close</button>
            </div>
            <form wire:submit="save" wire:key="expense-form-{{ $editingExpenseId ?? 'new' }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div class="sm:col-span-2 lg:col-span-1">
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Title</label>
                    <input type="text" wire:model="title" data-expense-title placeholder="e.g. Office rent"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                    @error('title') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Amount (&#2547;)</label>
                    <input type="number" min="0.01" step="0.01" wire:model="amount"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm tabular-nums focus:border-[#C9A227] focus:outline-none">
                    @error('amount') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Date</label>
                    <input type="date" wire:model="spent_on"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                    @error('spent_on') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Category</label>
                    <select wire:model="category" class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                        @foreach ($categories as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Kind</label>
                    <select wire:model="kind" class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                        <option value="one_time">One-time</option>
                        <option value="recurring">Recurring</option>
                    </select>
                    @error('kind') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Notes (optional)</label>
                    <input type="text" wire:model="notes" placeholder="Optional"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                    @error('notes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-3">
                    <button type="submit"
                        class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f]">
                        {{ $editingExpenseId ? 'Update expense' : 'Save expense' }}
                    </button>
                    @if ($editingExpenseId)
                        <button type="button" wire:click="cancelExpenseEdit" @click="showAddExpense = false"
                            class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm font-medium text-[#6B6459] hover:bg-[#FAF6EF]">
                            Cancel
                        </button>
                    @endif
                </div>
            </form>
        </div>

        {{-- Category Filter Pills --}}
        <div class="mb-3 flex items-center gap-1.5 overflow-x-auto pb-1">
            <button type="button" wire:click="$set('filterCategory', '')"
                @class([
                    'shrink-0 rounded-full px-3 py-1 text-xs font-medium transition',
                    'bg-[#1E1E1E] text-white' => $filterCategory === '',
                    'border border-[#E0D6C2] bg-white text-[#6B6459] hover:bg-[#FAF6EF]' => $filterCategory !== '',
                ])>
                All
            </button>
            @foreach ($categories as $value => $label)
                <button type="button" wire:click="$set('filterCategory', '{{ $value }}')"
                    @class([
                        'shrink-0 rounded-full px-3 py-1 text-xs font-medium transition',
                        'bg-[#C9A227] text-white' => $filterCategory === $value,
                        'border border-[#E0D6C2] bg-white text-[#6B6459] hover:bg-[#FAF6EF]' => $filterCategory !== $value,
                    ])>
                    {{ $label }}
                </button>
            @endforeach
        </div>

        {{-- Mobile Expense Cards --}}
        <div class="space-y-2.5 sm:hidden">
            @forelse ($expenses as $expense)
                <div wire:key="expense-card-{{ $expense->id }}" class="rounded-xl border border-[#EFE7D6] bg-white p-3.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-medium text-sm text-[#1E1E1E]">{{ $expense->title }}</div>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] text-[#8C8474]">
                                <span>{{ $expense->spent_on->format('d M') }}</span>
                                <span class="rounded-full bg-[#FAF6EF] px-2 py-0.5 text-[#6B6459]">{{ $categories[$expense->category] ?? ucfirst($expense->category) }}</span>
                                <span class="rounded-full bg-[#FAF6EF] px-2 py-0.5 text-[#6B6459]">{{ $expense->kind === 'recurring' ? 'Recurring' : 'One-time' }}</span>
                            </div>
                            @if ($expense->notes)
                                <p class="mt-1 text-xs text-[#8C8474]">{{ $expense->notes }}</p>
                            @endif
                        </div>
                        <div class="shrink-0 text-right">
                            <div class="text-sm font-bold tabular-nums text-[#1E1E1E]">&#2547; {{ number_format((float) $expense->amount, 0) }}</div>
                            <div class="mt-1.5 inline-flex items-center gap-1">
                                <button type="button"
                                    wire:click="editExpense({{ $expense->id }})"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E7DFCF] text-[#6B6459] hover:border-[#C9A227] hover:bg-[#FAF6EF] hover:text-[#C9A227]"
                                    title="Edit expense"
                                    aria-label="Edit {{ $expense->title }}">
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path d="M2.695 14.763l-1.262 3.154a.5.5 0 00.65.65l3.155-1.262a4 4 0 001.343-.885L17.5 5.5a2.121 2.121 0 00-3-3L3.58 13.42a4 4 0 00-.885 1.343z" />
                                    </svg>
                                </button>
                                <button type="button"
                                    wire:click="delete({{ $expense->id }})"
                                    wire:confirm="Delete expense “{{ $expense->title }}”?"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50"
                                    title="Delete expense"
                                    aria-label="Delete {{ $expense->title }}">
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 006 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 10.23 1.482l.149-.022.841 10.518A2.75 2.75 0 007.596 19h4.807a2.75 2.75 0 002.742-2.53l.841-10.52.149.023a.75.75 0 00.23-1.482A41.03 41.03 0 0014 4.193V3.75A2.75 2.75 0 0011.25 1h-2.5zM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4zM8.58 7.72a.75.75 0 00-1.5.06l.3 7.5a.75.75 0 101.5-.06l-.3-7.5zm4.34.06a.75.75 0 10-1.5-.06l-.3 7.5a.75.75 0 101.5.06l.3-7.5z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="rounded-xl border border-[#EFE7D6] bg-white p-8 text-center text-sm text-[#8C8474]">
                    No expenses for {{ $currentMonthLabel }}.
                </div>
            @endforelse
        </div>

        {{-- Desktop Expense Table --}}
        <div class="hidden sm:block overflow-hidden rounded-xl border border-[#EFE7D6] bg-white">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-[#FAF6EF] text-left text-xs text-[#6B6459]">
                        <tr>
                            <th class="px-4 py-3 font-medium">Date</th>
                            <th class="px-4 py-3 font-medium">Title</th>
                            <th class="px-4 py-3 font-medium">Category</th>
                            <th class="px-4 py-3 font-medium">Kind</th>
                            <th class="px-4 py-3 font-medium text-right">Amount</th>
                            <th class="px-4 py-3 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0EBE0]">
                        @forelse ($expenses as $expense)
                            <tr wire:key="expense-row-{{ $expense->id }}" class="hover:bg-[#FAF6EF]/50">
                                <td class="px-4 py-3 whitespace-nowrap text-[#6B6459] tabular-nums">{{ $expense->spent_on->format('d M Y') }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[#1E1E1E]">{{ $expense->title }}</div>
                                    @if ($expense->notes)
                                        <div class="text-xs text-[#8C8474]">{{ $expense->notes }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-[#FAF6EF] px-2.5 py-0.5 text-xs text-[#6B6459]">{{ $categories[$expense->category] ?? ucfirst($expense->category) }}</span>
                                </td>
                                <td class="px-4 py-3 text-xs text-[#6B6459]">
                                    {{ $expense->kind === 'recurring' ? 'Recurring' : 'One-time' }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums text-[#1E1E1E]">
                                    &#2547; {{ number_format((float) $expense->amount, 0) }}
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <button type="button"
                                            wire:click="editExpense({{ $expense->id }})"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E7DFCF] text-[#6B6459] hover:border-[#C9A227] hover:bg-[#FAF6EF] hover:text-[#C9A227]"
                                            title="Edit expense"
                                            aria-label="Edit {{ $expense->title }}">
                                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path d="M2.695 14.763l-1.262 3.154a.5.5 0 00.65.65l3.155-1.262a4 4 0 001.343-.885L17.5 5.5a2.121 2.121 0 00-3-3L3.58 13.42a4 4 0 00-.885 1.343z" />
                                            </svg>
                                        </button>
                                        <button type="button"
                                            wire:click="delete({{ $expense->id }})"
                                            wire:confirm="Delete expense “{{ $expense->title }}”?"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50"
                                            title="Delete expense"
                                            aria-label="Delete {{ $expense->title }}">
                                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 006 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 10.23 1.482l.149-.022.841 10.518A2.75 2.75 0 007.596 19h4.807a2.75 2.75 0 002.742-2.53l.841-10.52.149.023a.75.75 0 00.23-1.482A41.03 41.03 0 0014 4.193V3.75A2.75 2.75 0 0011.25 1h-2.5zM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4zM8.58 7.72a.75.75 0 00-1.5.06l.3 7.5a.75.75 0 101.5-.06l-.3-7.5zm4.34.06a.75.75 0 10-1.5-.06l-.3 7.5a.75.75 0 101.5.06l.3-7.5z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-[#8C8474]">No expenses for {{ $currentMonthLabel }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($expenses->hasPages())
            <div class="mt-4">{{ $expenses->links() }}</div>
        @endif
    </div>

    {{-- MONTHLY REMINDERS TAB --}}
    <div x-show="activeTab === 'reminders'" x-cloak>
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6">
            <div class="mb-4">
                <h2 class="text-sm font-semibold text-[#1E1E1E]">Monthly reminders</h2>
                <p class="mt-1 text-xs text-[#8C8474]">
                    Due days are editable. The dashboard asks from 2 days before the due day through 2 days after, until you record, check, or skip.
                </p>
            </div>

            <div class="mb-5 overflow-x-auto">
                <table class="w-full min-w-[34rem] text-sm">
                    <thead class="text-left text-xs text-[#8C8474]">
                        <tr class="border-b border-[#EFE7D6]">
                            <th class="py-2 pr-3 font-medium">Title</th>
                            <th class="py-2 pr-3 font-medium">Due day</th>
                            <th class="py-2 pr-3 font-medium">Type</th>
                            <th class="py-2 pr-3 font-medium">Category</th>
                            <th class="py-2 pr-3 font-medium text-right">Default ৳</th>
                            <th class="py-2 font-medium text-right"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0EBE0]">
                        @forelse ($reminders as $reminder)
                            <tr wire:key="reminder-row-{{ $reminder->id }}" @class(['opacity-50' => ! $reminder->is_active])>
                                <td class="py-2.5 pr-3">
                                    <div class="font-medium text-[#1E1E1E]">{{ $reminder->title }}</div>
                                    @if ($reminder->notes)
                                        <div class="text-xs text-[#8C8474]">{{ $reminder->notes }}</div>
                                    @endif
                                </td>
                                <td class="py-2.5 pr-3 tabular-nums">{{ $reminder->due_day }}</td>
                                <td class="py-2.5 pr-3">{{ $reminder->promptTypeLabel() }}</td>
                                <td class="py-2.5 pr-3">{{ $reminder->categoryLabel() }}</td>
                                <td class="py-2.5 pr-3 text-right tabular-nums">
                                    {{ $reminder->default_amount !== null ? '৳ '.number_format((float) $reminder->default_amount, 0) : '—' }}
                                </td>
                                <td class="sticky right-0 bg-white py-2.5 pl-3 text-right whitespace-nowrap shadow-[-8px_0_8px_-8px_rgba(0,0,0,0.12)]">
                                    <button type="button"
                                        wire:click.prevent="editReminder({{ $reminder->id }})"
                                        class="inline-flex min-h-9 items-center rounded-full px-2.5 text-xs font-semibold text-[#C9A227] hover:bg-[#FAF6EF]">
                                        Edit
                                    </button>
                                    <button type="button"
                                        wire:click.prevent="deleteReminder({{ $reminder->id }})"
                                        wire:confirm="Delete reminder “{{ $reminder->title }}”?"
                                        class="inline-flex min-h-9 items-center rounded-full px-2.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-6 text-center text-[#8C8474]">No reminders yet. Add one below.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <form id="expense-reminder-form" wire:submit="saveReminder"
                wire:key="expense-reminder-form-{{ $editingReminderId ?? 'new' }}"
                @class([
                    'grid gap-3 sm:grid-cols-2 lg:grid-cols-3 border-t border-[#EFE7D6] pt-4',
                    'rounded-xl bg-[#FAF6EF] p-3 sm:p-4' => $editingReminderId,
                ])>
                <div class="sm:col-span-2 lg:col-span-3">
                    <h3 class="text-xs font-semibold uppercase tracking-wide {{ $editingReminderId ? 'text-[#C9A227]' : 'text-[#8C8474]' }}">
                        {{ $editingReminderId ? 'Edit reminder' : 'Add reminder' }}
                    </h3>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Title</label>
                    <input type="text" wire:model="reminderTitle" data-reminder-title placeholder="e.g. Salary"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                    @error('reminderTitle') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Due day of month</label>
                    <input type="number" min="1" max="28" wire:model="reminderDueDay"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm tabular-nums focus:border-[#C9A227] focus:outline-none">
                    @error('reminderDueDay') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Prompt</label>
                    <select wire:model="reminderPromptType" class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                        @foreach ($promptTypes as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reminderPromptType') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Category</label>
                    <select wire:model="reminderCategory" class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                        @foreach ($categories as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reminderCategory') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Default amount (optional)</label>
                    <input type="number" min="0.01" step="0.01" wire:model="reminderDefaultAmount"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm tabular-nums focus:border-[#C9A227] focus:outline-none">
                    @error('reminderDefaultAmount') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Notes (optional)</label>
                    <input type="text" wire:model="reminderNotes" placeholder="e.g. Pay by next working day"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                    @error('reminderNotes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-3">
                    <label class="inline-flex items-center gap-2 text-sm text-[#6B6459]">
                        <input type="checkbox" wire:model="reminderIsActive" class="rounded border-[#E0D6C2] text-[#C9A227] focus:ring-[#C9A227]">
                        Active on dashboard
                    </label>
                </div>
                <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-3">
                    <button type="submit"
                        class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f]">
                        {{ $editingReminderId ? 'Update reminder' : 'Add reminder' }}
                    </button>
                    @if ($editingReminderId)
                        <button type="button" wire:click="cancelReminderEdit"
                            class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm font-medium text-[#6B6459] hover:bg-[#FAF6EF]">
                            Cancel
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
