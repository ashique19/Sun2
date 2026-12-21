@php
    $promptMap = $prompts->mapWithKeys(fn ($p): array => [
        (int) $p->id => (string) $p->prompt,
    ])->all();
@endphp

<div x-data="{
    selectedIds: [],
    promptMap: @js($promptMap),
    draggingIndex: null,
    isSelected(id) {
        return this.selectedIds.includes(Number(id));
    },
    toggle(id) {
        const n = Number(id);
        if (this.selectedIds.includes(n)) {
            this.selectedIds = this.selectedIds.filter((i) => i !== n);
        } else {
            this.selectedIds = [...this.selectedIds, n];
        }
    },
    moveUp(idx) {
        if (idx <= 0) return;
        const copy = [...this.selectedIds];
        [copy[idx - 1], copy[idx]] = [copy[idx], copy[idx - 1]];
        this.selectedIds = copy;
    },
    moveDown(idx) {
        if (idx >= this.selectedIds.length - 1) return;
        const copy = [...this.selectedIds];
        [copy[idx + 1], copy[idx]] = [copy[idx], copy[idx + 1]];
        this.selectedIds = copy;
    },
    onDragStart(idx) {
        this.draggingIndex = idx;
    },
    onDrop(targetIdx) {
        if (this.draggingIndex === null || this.draggingIndex === targetIdx) {
            this.draggingIndex = null;
            return;
        }
        const copy = [...this.selectedIds];
        const [moved] = copy.splice(this.draggingIndex, 1);
        copy.splice(targetIdx, 0, moved);
        this.selectedIds = copy;
        this.draggingIndex = null;
    },
    clearSelection() {
        this.selectedIds = [];
    }
}">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('admin.ai-prompts') }}" wire:navigate class="text-sm text-[#C9A227] hover:underline">&larr; AI Prompt Groups</a>
            <h1 class="mt-1 font-serif text-2xl sm:text-3xl font-semibold">Recent AI Prompts</h1>
            <p class="mt-1 text-xs sm:text-sm text-[#8C8474]">
                Select prompts below, drag or reorder steps, and save them as a reusable Prompt Group for Generate with AI.
            </p>
        </div>
        <a href="{{ route('admin.ai-prompts') }}" wire:navigate
            class="rounded-full border border-[#C9A227] px-4 py-1.5 sm:px-5 sm:py-2 text-xs sm:text-sm font-semibold text-[#C9A227] hover:bg-[#FAF6EF]">
            Prompt Groups
        </a>
    </div>

    @if ($message)
        <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ $message }}</div>
    @endif

    {{-- Selected Sequence Builder (drag-and-drop + up/down reorder + Create Group) --}}
    <div x-show="selectedIds.length > 0" x-cloak
        class="mb-5 rounded-xl border border-[#C9A227]/60 bg-[#FAF6EF]/70 p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold text-[#1E1E1E]">
                    New Prompt Group (<span x-text="selectedIds.length"></span> steps)
                </h2>
                <p class="text-xs text-[#8C8474]">Drag rows (or use ↑ ↓) to set the exact step order.</p>
            </div>
            <button type="button" @click="clearSelection()"
                class="text-xs font-medium text-[#6B6459] hover:text-rose-600">
                Clear selection
            </button>
        </div>

        <ol class="space-y-2">
            <template x-for="(id, idx) in selectedIds" :key="'seq-' + id">
                <li draggable="true"
                    @dragstart="onDragStart(idx)"
                    @dragover.prevent
                    @drop.prevent="onDrop(idx)"
                    @dragend="draggingIndex = null"
                    :class="draggingIndex === idx ? 'opacity-50 border-[#C9A227]' : 'border-[#EFE7D6]'"
                    class="flex items-start gap-2.5 rounded-lg border bg-white p-2.5 cursor-move transition">
                    <span class="mt-0.5 shrink-0 select-none text-xs font-semibold text-[#8C8474]" title="Drag to reorder">
                        ⋮⋮ <span class="tabular-nums" x-text="idx + 1"></span>.
                    </span>
                    <p class="min-w-0 flex-1 text-xs sm:text-sm text-[#1E1E1E]" x-text="promptMap[id] || ''"></p>
                    <div class="flex shrink-0 items-center gap-1">
                        <button type="button" @click="moveUp(idx)" :disabled="idx === 0"
                            class="rounded border border-[#E0D6C2] px-1.5 py-0.5 text-xs text-[#6B6459] hover:bg-[#FAF6EF] disabled:opacity-30"
                            aria-label="Move up">↑</button>
                        <button type="button" @click="moveDown(idx)" :disabled="idx === selectedIds.length - 1"
                            class="rounded border border-[#E0D6C2] px-1.5 py-0.5 text-xs text-[#6B6459] hover:bg-[#FAF6EF] disabled:opacity-30"
                            aria-label="Move down">↓</button>
                        <button type="button" @click="toggle(id)"
                            class="rounded border border-rose-200 px-1.5 py-0.5 text-xs text-rose-600 hover:bg-rose-50"
                            aria-label="Remove from group">✕</button>
                    </div>
                </li>
            </template>
        </ol>

        <div class="grid gap-3 sm:grid-cols-2 pt-1">
            <div>
                <label for="recent-group-name" class="mb-1 block text-xs font-medium text-[#6B6459]">Group name</label>
                <input id="recent-group-name"
                    type="text"
                    wire:model="groupName"
                    placeholder="e.g. Jewelry Studio Polish"
                    class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm">
                @error('groupName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="recent-group-desc" class="mb-1 block text-xs font-medium text-[#6B6459]">Description (optional)</label>
                <input id="recent-group-desc"
                    type="text"
                    wire:model="groupDescription"
                    placeholder="Optional note for staff"
                    class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm">
                @error('groupDescription') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex justify-end">
            <button type="button"
                @click="$wire.createGroupFromOrderedPrompts(selectedIds)"
                wire:loading.attr="disabled"
                wire:target="createGroupFromOrderedPrompts"
                class="rounded-full bg-[#C9A227] px-5 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                <span wire:loading.remove wire:target="createGroupFromOrderedPrompts">Create Prompt Group</span>
                <span wire:loading wire:target="createGroupFromOrderedPrompts">Creating…</span>
            </button>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-[#EFE7D6] bg-white">
        <table class="w-full text-sm">
            <thead class="bg-[#FAF6EF] text-left text-[#6B6459]">
                <tr>
                    <th class="w-10 px-3 py-3 text-center font-medium"></th>
                    <th class="px-3 py-3 font-medium">Prompt</th>
                    <th class="hidden sm:table-cell px-4 py-3 font-medium">Uses</th>
                    <th class="hidden md:table-cell px-4 py-3 font-medium">Last used</th>
                    <th class="px-3 py-3 font-medium"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E7DFCF]">
                @forelse ($prompts as $prompt)
                    <tr
                        :class="isSelected({{ $prompt->id }}) ? 'bg-[#FAF6EF]/80' : 'hover:bg-[#FAF6EF]/50'"
                        wire:key="recent-prompt-{{ $prompt->id }}">
                        <td class="px-3 py-3 text-center align-top">
                            <input type="checkbox"
                                @change="toggle({{ $prompt->id }})"
                                :checked="isSelected({{ $prompt->id }})"
                                aria-label="Select prompt"
                                class="mt-0.5 h-4 w-4 rounded border-[#D8CEBC] text-[#C9A227] focus:ring-[#C9A227]">
                        </td>
                        <td class="px-3 py-3 text-[#1E1E1E] cursor-pointer" @click="toggle({{ $prompt->id }})">
                            <p class="text-xs sm:text-sm">{{ $prompt->prompt }}</p>
                            <p class="mt-1 text-[11px] text-[#8C8474] sm:hidden">
                                {{ $prompt->use_count }} uses · {{ $prompt->last_used_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '—' }}
                            </p>
                        </td>
                        <td class="hidden sm:table-cell px-4 py-3 tabular-nums text-[#8C8474]">{{ $prompt->use_count }}</td>
                        <td class="hidden md:table-cell px-4 py-3 whitespace-nowrap text-[#8C8474]">
                            {{ $prompt->last_used_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '—' }}
                        </td>
                        <td class="px-3 py-3 text-right align-top">
                            <button type="button"
                                wire:click="delete({{ $prompt->id }})"
                                wire:confirm="Remove this recent prompt?"
                                class="text-xs text-rose-600 hover:underline">Delete</button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-[#8C8474]">No recent prompts yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
