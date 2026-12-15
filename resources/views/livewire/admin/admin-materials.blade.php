<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-serif text-3xl font-semibold">Materials</h1>
            <p class="mt-1 text-sm text-[#8C8474]">Inventory inputs for product cost. Purchases update stock — not Expenses.</p>
        </div>
        <a href="{{ route('admin.materials.create') }}" wire:navigate
            class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f]">
            Create Material
        </a>
    </div>

    @if ($error)
        <div class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $error }}</div>
    @endif

    {{-- Mobile-first cards --}}
    <div class="space-y-3 md:hidden">
        @forelse ($materials as $material)
            <div class="rounded-xl border border-[#EFE7D6] bg-white p-4 space-y-2.5" wire:key="material-card-{{ $material->id }}">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <a href="{{ route('admin.materials.edit', $material) }}" wire:navigate
                            class="block font-semibold text-sm text-[#1E1E1E] hover:text-[#C9A227]">
                            {{ $material->name }}
                        </a>
                        @if ($material->sku)
                            <p class="text-xs text-[#8C8474]">SKU: {{ $material->sku }}</p>
                        @endif
                    </div>
                    <div class="shrink-0 text-right tabular-nums">
                        <div class="text-sm font-bold text-[#1E1E1E]">৳{{ number_format((float) $material->unit_cost, 2) }}</div>
                        <div class="text-[11px] text-[#8C8474]">per {{ $material->unit }}</div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#F4EFE4] pt-2.5 text-xs text-[#6B6459]">
                    <div class="flex items-center gap-3 tabular-nums">
                        <span>Stock: <strong class="text-[#1E1E1E]">{{ rtrim(rtrim(number_format((float) $material->stock_quantity, 3, '.', ''), '0'), '.') }}</strong></span>
                        <span>Products: <strong class="text-[#1E1E1E]">{{ $material->products_count }}</strong></span>
                    </div>
                    <div class="flex items-center gap-3 font-medium">
                        <a href="{{ route('admin.materials.edit', $material) }}" wire:navigate
                            class="text-[#C9A227] hover:underline">Edit</a>
                        @if ($material->products_count === 0)
                            <button type="button"
                                wire:click="delete({{ $material->id }})"
                                wire:confirm="Delete “{{ $material->name }}”? This cannot be undone."
                                class="text-rose-600 hover:underline">Delete</button>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-[#EFE7D6] bg-white px-4 py-8 text-center text-sm text-[#8C8474]">
                No materials yet.
            </div>
        @endforelse
    </div>

    {{-- Desktop table --}}
    <div class="hidden overflow-x-auto rounded-xl border border-[#EFE7D6] bg-white md:block">
        <table class="w-full text-sm">
            <thead class="bg-[#FAF6EF] text-left text-[#6B6459]">
                <tr>
                    <th class="px-4 py-3 font-medium">Name</th>
                    <th class="px-4 py-3 font-medium">SKU</th>
                    <th class="px-4 py-3 font-medium">Unit</th>
                    <th class="px-4 py-3 font-medium">Unit cost</th>
                    <th class="px-4 py-3 font-medium">Stock</th>
                    <th class="px-4 py-3 font-medium">Products</th>
                    <th class="px-4 py-3 font-medium"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E7DFCF]">
                @forelse ($materials as $material)
                    <tr class="hover:bg-[#FAF6EF]/60" wire:key="material-{{ $material->id }}">
                        <td class="px-4 py-3 font-medium">{{ $material->name }}</td>
                        <td class="px-4 py-3 text-[#8C8474]">{{ $material->sku ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $material->unit }}</td>
                        <td class="px-4 py-3 tabular-nums">৳{{ number_format((float) $material->unit_cost, 2) }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ rtrim(rtrim(number_format((float) $material->stock_quantity, 3, '.', ''), '0'), '.') }}</td>
                        <td class="px-4 py-3">{{ $material->products_count }}</td>
                        <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                            <a href="{{ route('admin.materials.edit', $material) }}" wire:navigate
                                class="text-[#C9A227] hover:underline">Edit</a>
                            @if ($material->products_count === 0)
                                <button type="button"
                                    wire:click="delete({{ $material->id }})"
                                    wire:confirm="Delete “{{ $material->name }}”? This cannot be undone."
                                    class="text-rose-600 hover:underline">Delete</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-[#8C8474]">No materials yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
