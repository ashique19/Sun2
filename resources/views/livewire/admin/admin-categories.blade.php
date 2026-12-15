<div>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <h1 class="font-serif text-3xl font-semibold">Categories</h1>
        <a href="{{ route('admin.categories.create') }}" wire:navigate
            class="rounded-full bg-[#C9A227] px-5 py-2 text-sm font-semibold text-white hover:bg-[#b8931f]">
            Create Category
        </a>
    </div>

    @if ($error)
        <div class="rounded-lg bg-rose-50 text-rose-700 text-sm px-4 py-3 mb-4">{{ $error }}</div>
    @endif

    {{-- Mobile-first cards --}}
    <div class="space-y-3 md:hidden">
        @forelse ($categories as $category)
            <div class="rounded-xl border border-[#EFE7D6] bg-white p-3.5 space-y-2.5" wire:key="category-card-{{ $category->id }}">
                <div class="flex items-center gap-3">
                    @if ($thumb = \App\Support\StorefrontAssets::url($category->thumb_image))
                        <img src="{{ $thumb }}" alt="" class="h-12 w-12 shrink-0 rounded-lg object-cover border border-[#E7DFCF] bg-[#FAF6EF]">
                    @else
                        <div class="h-12 w-12 shrink-0 rounded-lg border border-[#E7DFCF] bg-[#FAF6EF]"></div>
                    @endif
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <a href="{{ route('admin.categories.edit', $category) }}" wire:navigate
                                class="block truncate font-semibold text-sm text-[#1E1E1E] hover:text-[#C9A227]">
                                {{ $category->name }}
                            </a>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-medium {{ $category->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-[#FAF6EF] text-[#8C8474]' }}">
                                {{ $category->is_active ? 'Active' : 'Hidden' }}
                            </span>
                        </div>
                        <p class="truncate text-xs text-[#8C8474]">{{ $category->slug }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#F4EFE4] pt-2.5 text-xs text-[#6B6459]">
                    <div class="flex items-center gap-3 tabular-nums">
                        <span>Products: <strong class="text-[#1E1E1E]">{{ $category->products_count }}</strong></span>
                        <span>Order: <strong class="text-[#1E1E1E]">{{ $category->display_order }}</strong></span>
                    </div>
                    <div class="flex items-center gap-3 font-medium">
                        <a href="{{ route('admin.categories.edit', $category) }}" wire:navigate
                            class="text-[#C9A227] hover:underline">Edit</a>
                        @if ($category->products_count === 0)
                            <button type="button"
                                wire:click="delete({{ $category->id }})"
                                wire:confirm="Delete “{{ $category->name }}”? This cannot be undone."
                                class="text-rose-600 hover:underline">Delete</button>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-[#EFE7D6] bg-white px-4 py-8 text-center text-sm text-[#8C8474]">
                No categories yet.
            </div>
        @endforelse
    </div>

    {{-- Desktop table --}}
    <div class="hidden overflow-x-auto rounded-xl border border-[#EFE7D6] bg-white md:block">
        <table class="w-full text-sm">
            <thead class="bg-[#FAF6EF] text-left text-[#6B6459]">
                <tr>
                    <th class="px-4 py-3 font-medium w-16"></th>
                    <th class="px-4 py-3 font-medium">Name</th>
                    <th class="px-4 py-3 font-medium">Slug</th>
                    <th class="px-4 py-3 font-medium">Products</th>
                    <th class="px-4 py-3 font-medium">Order</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 font-medium"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E7DFCF]">
                @forelse ($categories as $category)
                    <tr class="hover:bg-[#FAF6EF]/60" wire:key="category-{{ $category->id }}">
                        <td class="px-4 py-3">
                            @if ($thumb = \App\Support\StorefrontAssets::url($category->thumb_image))
                                <img src="{{ $thumb }}" alt="" class="h-10 w-10 rounded object-cover border border-[#E7DFCF] bg-[#FAF6EF]">
                            @else
                                <div class="h-10 w-10 rounded border border-[#E7DFCF] bg-[#FAF6EF]"></div>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-medium">
                            <a href="{{ route('admin.categories.edit', $category) }}" wire:navigate
                                class="hover:text-[#C9A227] hover:underline">{{ $category->name }}</a>
                        </td>
                        <td class="px-4 py-3 text-[#8C8474]">{{ $category->slug }}</td>
                        <td class="px-4 py-3">{{ $category->products_count }}</td>
                        <td class="px-4 py-3">{{ $category->display_order }}</td>
                        <td class="px-4 py-3">
                            @if ($category->is_active)
                                <span class="text-emerald-700">Active</span>
                            @else
                                <span class="text-[#8C8474]">Hidden</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right space-x-3 whitespace-nowrap">
                            <a href="{{ route('admin.categories.edit', $category) }}" wire:navigate
                                class="text-[#C9A227] hover:underline">Edit</a>
                            @if ($category->products_count === 0)
                                <button type="button"
                                    wire:click="delete({{ $category->id }})"
                                    wire:confirm="Delete “{{ $category->name }}”? This cannot be undone."
                                    class="text-rose-600 hover:underline">Delete</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-[#8C8474]">No categories yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
