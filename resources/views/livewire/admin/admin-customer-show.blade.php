<div>
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div class="min-w-0">
            <a href="{{ route('admin.users.customers') }}" wire:navigate class="text-sm text-[#C9A227] hover:underline">&larr; Customers</a>
            <h1 class="font-serif text-2xl sm:text-3xl font-semibold mt-1 sm:mt-2">{{ $displayName }}</h1>
            <p class="text-sm text-[#8C8474] mt-1">Customer profile</p>
        </div>
        <div class="flex items-center gap-1.5 overflow-x-auto sm:gap-2">
            <button type="button"
                wire:click="resetToRandomPin"
                wire:confirm="Reset password for {{ $displayName }} to a random 6-digit number?"
                title="Reset password"
                class="shrink-0 whitespace-nowrap rounded-lg border border-[#E0D6C2] bg-white px-2 py-1.5 text-[11px] font-medium text-[#6B6459] hover:bg-[#FAF6EF] sm:px-4 sm:py-2 sm:text-sm">
                <span class="sm:hidden">Reset PW</span>
                <span class="hidden sm:inline">Reset password</span>
            </button>
            <a href="{{ route('admin.users.edit', $customer) }}" wire:navigate
                title="Edit user"
                class="shrink-0 whitespace-nowrap rounded-lg border border-[#E0D6C2] bg-white px-2 py-1.5 text-[11px] font-medium text-[#6B6459] hover:bg-[#FAF6EF] sm:px-4 sm:py-2 sm:text-sm">
                <span class="sm:hidden">Edit</span>
                <span class="hidden sm:inline">Edit user</span>
            </a>
            <a href="{{ route('admin.orders.create', ['customer' => $customer->id]) }}" wire:navigate
                title="Create order"
                class="shrink-0 whitespace-nowrap rounded-lg bg-[#C9A227] px-2 py-1.5 text-[11px] font-medium text-white hover:bg-[#b89220] sm:px-4 sm:py-2 sm:text-sm">
                <span class="sm:hidden">+ Order</span>
                <span class="hidden sm:inline">Create order</span>
            </a>
            @if ($customer->hasRole('reseller'))
                <a href="{{ route('admin.users.resellers.show', ['reseller' => $customer->id, 'tab' => 'active']) }}" wire:navigate
                    class="shrink-0 whitespace-nowrap rounded-lg border border-emerald-200 bg-emerald-50 px-2 py-1.5 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100 sm:px-4 sm:py-2 sm:text-sm">
                    Reseller &rarr;
                </a>
            @else
                <button type="button"
                    wire:click="grantReseller"
                    wire:confirm="Grant Reseller access to {{ $displayName }}?"
                    title="Grant Reseller"
                    class="shrink-0 whitespace-nowrap rounded-lg border border-emerald-200 bg-emerald-50 px-2 py-1.5 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100 sm:px-4 sm:py-2 sm:text-sm">
                    <span class="sm:hidden">+ Reseller</span>
                    <span class="hidden sm:inline">Grant Reseller</span>
                </button>
            @endif
        </div>
    </div>

    @if ($message)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            <span>{{ $message }}</span>
            @if ($resetPasswordWhatsappUrl)
                <a href="{{ $resetPasswordWhatsappUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex shrink-0 items-center rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
                    Send on WhatsApp
                </a>
            @endif
        </div>
    @endif
    @if ($error)
        <div class="rounded-lg bg-rose-50 text-rose-700 text-sm px-4 py-3 mb-4">{{ $error }}</div>
    @endif

    <div x-data="{ activeTab: 'overview' }">
        <div class="mb-4 grid grid-cols-2 gap-1.5 rounded-xl border border-[#EFE7D6] bg-white p-1">
            <button type="button"
                @click="activeTab = 'overview'"
                :class="activeTab === 'overview' ? 'bg-[#C9A227] text-white shadow-sm' : 'text-[#6B6459] hover:bg-[#FAF6EF]'"
                class="rounded-lg px-3 py-2 text-xs font-semibold transition sm:text-sm">
                Overview
            </button>
            <button type="button"
                @click="activeTab = 'history'"
                :class="activeTab === 'history' ? 'bg-[#C9A227] text-white shadow-sm' : 'text-[#6B6459] hover:bg-[#FAF6EF]'"
                class="rounded-lg px-3 py-2 text-xs font-semibold transition sm:text-sm">
                O.History
                @php $ordersTotal = method_exists($orders, 'total') ? $orders->total() : $orders->count(); @endphp
                @if ($ordersTotal > 0)
                    <span class="ml-0.5 opacity-80">({{ $ordersTotal }})</span>
                @endif
            </button>
        </div>

        <div x-show="activeTab === 'overview'" class="rounded-xl border border-[#EFE7D6] bg-white p-4 sm:p-6 mb-6">
            <h2 class="font-semibold mb-4">Details</h2>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div>
                    <dt class="text-[#8C8474]">Name</dt>
                    <dd class="mt-0.5 font-medium text-[#1E1E1E]">{{ $displayName !== '' ? $displayName : '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[#8C8474]">Phone</dt>
                    <dd class="mt-0.5 font-medium tabular-nums text-[#1E1E1E]">{{ $displayPhone !== '' ? $displayPhone : '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[#8C8474]">Area</dt>
                    <dd class="mt-0.5 font-medium text-[#1E1E1E]">{{ $displayArea !== '' ? $displayArea : '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[#8C8474]">City</dt>
                    <dd class="mt-0.5 font-medium text-[#1E1E1E]">{{ $displayCity !== '' ? $displayCity : '—' }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-[#8C8474]">Address</dt>
                    <dd class="mt-0.5 font-medium text-[#1E1E1E] break-words whitespace-pre-line">{{ $displayAddress !== '' ? $displayAddress : '—' }}</dd>
                </div>
            </dl>
        </div>

        <div x-show="activeTab === 'history'" x-cloak class="space-y-3">
            @forelse ($orders as $order)
                <article wire:key="customer-order-{{ $order->id }}" class="rounded-xl border border-[#EFE7D6] bg-white p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('admin.orders.show', $order) }}" wire:navigate class="font-medium text-[#C9A227] hover:underline">
                                    #{{ $order->order_number }}
                                </a>
                                <span class="rounded-full bg-[#FAF6EF] px-2 py-0.5 text-[11px] capitalize text-[#6B6459]">{{ $order->status }}</span>
                            </div>
                            <p class="mt-0.5 text-xs text-[#8C8474]">
                                {{ $order->placed_at?->copy()->timezone('Asia/Dhaka')->format('d M Y') }}
                                @if ($order->courier?->name)
                                    · {{ $order->courier->name }}
                                @endif
                            </p>
                            @php $areaCity = collect([$order->area, $order->city])->filter()->implode(', '); @endphp
                            @if ($areaCity !== '')
                                <p class="mt-1 text-xs text-[#8C8474]">{{ $areaCity }}</p>
                            @endif
                        </div>
                        <p class="shrink-0 text-sm font-semibold tabular-nums">&#2547; {{ number_format($order->total, 0) }}</p>
                    </div>

                    @if ($order->items->isNotEmpty())
                        <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                            @foreach ($order->items as $item)
                                <x-order-product-thumb
                                    :item="$item"
                                    size="md"
                                    show-quantity
                                />
                            @endforeach
                        </div>
                    @endif
                </article>
            @empty
                <div class="rounded-xl border border-[#EFE7D6] bg-white px-4 py-8 text-center text-[#8C8474]">
                    No previous orders for this customer.
                </div>
            @endforelse

            @if ($orders->hasPages())
                <div class="rounded-xl border border-[#EFE7D6] bg-white px-4 py-3">{{ $orders->links() }}</div>
            @endif
        </div>
    </div>

    @teleport('body')
        <div wire:key="customer-reset-password-modal-host">
            @if ($resetPasswordModalOpen)
                <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-4"
                    wire:click.self="closeResetPasswordModal"
                    wire:key="customer-reset-password-modal"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Reset password">
                    <div class="w-full max-w-md overflow-hidden rounded-xl bg-white shadow-xl" wire:click.stop>
                        <div class="flex items-center justify-between gap-3 border-b border-[#EFE7D6] px-4 py-3">
                            <div>
                                <h2 class="font-semibold text-lg">Reset password</h2>
                                <p class="mt-0.5 text-xs text-[#8C8474]">Set a new password for {{ $displayName }}.</p>
                            </div>
                            <button type="button" wire:click="closeResetPasswordModal"
                                class="shrink-0 rounded-full border border-[#E0D6C2] px-3 py-1.5 text-sm font-medium text-[#1E1E1E] hover:bg-[#FAF6EF]">
                                Close
                            </button>
                        </div>
                        <form wire:submit="resetPassword" class="space-y-4 px-4 py-4">
                            <div>
                                <label class="block text-sm font-medium mb-1">New password</label>
                                <input type="password" wire:model="password" autocomplete="new-password"
                                    class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                                @error('password') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium mb-1">Confirm password</label>
                                <input type="password" wire:model="password_confirmation" autocomplete="new-password"
                                    class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                            </div>
                            <div class="flex justify-end gap-2 pt-1">
                                <button type="button" wire:click="closeResetPasswordModal"
                                    class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm text-[#6B6459] hover:bg-[#FAF6EF]">
                                    Cancel
                                </button>
                                <button type="submit"
                                    class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f]">
                                    Save password
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    @endteleport
</div>
