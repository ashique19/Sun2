<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="font-serif text-2xl font-semibold text-[#1E1E1E] sm:text-3xl">Product Tags</h1>
            <p class="text-xs text-[#8C8474]">Organize Color, Size, Material &amp; Feature tags with layered Inbox Q&amp;A.</p>
        </div>
        <div class="flex items-center gap-2">
            <button
                type="button"
                wire:click="$toggle('showGroupManager')"
                class="rounded-full border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs font-semibold text-[#6B6459] hover:border-[#C9A227] hover:text-[#1E1E1E]"
            >
                Groups
            </button>
            <button
                type="button"
                wire:click="startCreateTag"
                class="rounded-full bg-[#1E1E1E] px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-[#333]"
            >
                + New Tag
            </button>
        </div>
    </div>

    @if ($statusMessage)
        <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800">{{ $statusMessage }}</p>
    @endif

    {{-- Group Manager --}}
    @if ($showGroupManager)
        <div class="space-y-3 rounded-2xl border border-[#EFE7D6] bg-white p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-[#8C8474]">Manage Tag Groups</p>
            <form wire:submit="addGroup" class="flex gap-2">
                <input
                    type="text"
                    wire:model="newGroupLabel"
                    placeholder="New group name (e.g. Occasion, Stone)..."
                    class="min-w-0 flex-1 rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm text-[#1E1E1E] focus:border-[#C9A227] focus:outline-none"
                />
                <button type="submit" class="rounded-xl bg-[#C9A227] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#b59020]">
                    Add
                </button>
            </form>
            <div class="divide-y divide-[#F4EFE6]">
                @foreach ($groups as $gKey => $gLabel)
                    <div class="flex items-center justify-between gap-2 py-2">
                        @if ($editingGroupKey === $gKey)
                            <form wire:submit="saveRenameGroup" class="flex flex-1 items-center gap-2">
                                <input
                                    type="text"
                                    wire:model="editingGroupLabel"
                                    class="min-w-0 flex-1 rounded-lg border border-[#C9A227] px-2.5 py-1 text-sm"
                                />
                                <button type="submit" class="rounded-lg bg-[#1E1E1E] px-2.5 py-1 text-xs font-semibold text-white">Save</button>
                                <button type="button" wire:click="$set('editingGroupKey', null)" class="text-xs text-[#8C8474]">Cancel</button>
                            </form>
                        @else
                            <span class="text-sm font-medium text-[#1E1E1E]">{{ $gLabel }} <span class="text-[11px] text-[#8C8474]">({{ $gKey }})</span></span>
                            <div class="flex items-center gap-2">
                                <button type="button" wire:click="startRenameGroup('{{ $gKey }}')" class="text-xs font-medium text-[#C9A227] hover:underline">Rename</button>
                                @if (count($groups) > 1)
                                    <button type="button" wire:click="removeGroup('{{ $gKey }}')" wire:confirm="Remove group {{ $gLabel }}?" class="text-xs font-medium text-rose-600 hover:underline">Remove</button>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Group Tabs --}}
    <div class="flex gap-1.5 overflow-x-auto pb-1">
        @foreach ($groups as $gKey => $gLabel)
            <button
                type="button"
                wire:click="selectGroup('{{ $gKey }}')"
                class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold transition {{ $activeGroup === $gKey ? 'bg-[#1E1E1E] text-white' : 'border border-[#E0D6C2] bg-white text-[#6B6459] hover:border-[#C9A227]' }}"
            >
                {{ $gLabel }}
            </button>
        @endforeach
    </div>

    {{-- Create / Edit Tag Form --}}
    @if ($showTagForm)
        <form wire:submit="saveTag" class="space-y-4 rounded-2xl border border-[#C9A227]/40 bg-white p-4">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-semibold text-[#1E1E1E]">{{ $editingTagId ? 'Edit Tag' : 'Create Tag' }}</h2>
                <button type="button" wire:click="cancelTagForm" class="text-xs text-[#8C8474] hover:text-[#1E1E1E]">Cancel</button>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Tag Name</label>
                    <input
                        type="text"
                        wire:model="tagName"
                        placeholder="e.g. অক্সি, Golden, 2.6, Adjustable"
                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm text-[#1E1E1E] focus:border-[#C9A227] focus:outline-none"
                    />
                    @error('tagName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">Group</label>
                    <select wire:model="tagGroup" class="w-full rounded-xl border border-[#E0D6C2] bg-white px-3 py-2 text-sm text-[#1E1E1E] focus:border-[#C9A227] focus:outline-none">
                        @foreach ($groups as $gKey => $gLabel)
                            <option value="{{ $gKey }}">{{ $gLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <label class="inline-flex items-center gap-2 text-xs font-medium text-[#1E1E1E]">
                <input type="checkbox" wire:model="tagActive" class="rounded border-[#E0D6C2] text-[#C9A227] focus:ring-[#C9A227]" />
                Active
            </label>

            {{-- Tag Default Q&A --}}
            <div class="space-y-2 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/50 p-3">
                <p class="text-xs font-semibold text-[#1E1E1E]">Tag Default Inbox Q&amp;A (overrides Category default)</p>
                <select wire:model.live="selectedQuestionId" class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs text-[#1E1E1E]">
                    @foreach ($questions as $q)
                        <option value="{{ $q['id'] }}">
                            {{ $q['question'] }} {{ !empty($qaAnswers[$q['id']]) ? '✓' : '' }}
                        </option>
                    @endforeach
                </select>
                <textarea
                    wire:model="qaAnswers.{{ $selectedQuestionId }}"
                    rows="2"
                    placeholder="Write default Bangla reply for this tag..."
                    class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm text-[#1E1E1E] focus:border-[#C9A227] focus:outline-none"
                ></textarea>
            </div>

            {{-- Category + Tag Override Q&A --}}
            <div class="space-y-2 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/50 p-3">
                <p class="text-xs font-semibold text-[#1E1E1E]">Category + Tag Override (overrides Tag default for a specific Category)</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <select wire:model.live="overrideCategoryId" class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs text-[#1E1E1E]">
                        <option value="">Select category to override...</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}">
                                {{ $cat->name }} {{ !empty($categoryOverrides[$cat->id]) ? '✓' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @if ($overrideCategoryId !== '')
                        <select wire:model.live="overrideQuestionId" class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs text-[#1E1E1E]">
                            @foreach ($questions as $q)
                                <option value="{{ $q['id'] }}">
                                    {{ $q['question'] }} {{ !empty($categoryOverrides[(int) $overrideCategoryId][$q['id']]) ? '✓' : '' }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </div>
                @if ($overrideCategoryId !== '')
                    <textarea
                        wire:model="categoryOverrides.{{ (int) $overrideCategoryId }}.{{ $overrideQuestionId }}"
                        rows="2"
                        placeholder="Category + Tag specific reply..."
                        class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm text-[#1E1E1E] focus:border-[#C9A227] focus:outline-none"
                    ></textarea>
                @endif
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" wire:click="cancelTagForm" class="rounded-full border border-[#E0D6C2] px-4 py-1.5 text-xs font-semibold text-[#6B6459]">Cancel</button>
                <button type="submit" class="rounded-full bg-[#1E1E1E] px-4 py-1.5 text-xs font-semibold text-white hover:bg-[#333]">Save Tag</button>
            </div>
        </form>
    @endif

    {{-- Tags List (Mobile-First Cards) --}}
    <div class="space-y-2">
        @forelse ($tags as $tag)
            @php
                $qaCount = count(\App\Support\CategoryKnowledgeQuestions::parseAnswers($tag->ai_reply_notes));
            @endphp
            <div class="flex items-center justify-between gap-3 rounded-2xl border border-[#EFE7D6] bg-white px-4 py-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-sm font-semibold text-[#1E1E1E]">{{ $tag->name }}</span>
                        @if (! $tag->is_active)
                            <span class="rounded-full bg-neutral-100 px-2 py-0.5 text-[10px] font-semibold text-neutral-500">Inactive</span>
                        @endif
                    </div>
                    <p class="mt-0.5 text-[11px] text-[#8C8474]">
                        {{ $tag->products_count }} products
                        · {{ $qaCount }} Q&amp;A
                        @if ($tag->category_replies_count > 0)
                            · {{ $tag->category_replies_count }} cat override(s)
                        @endif
                    </p>
                </div>
                <div class="flex shrink-0 items-center gap-1.5">
                    <button
                        type="button"
                        wire:click="startEditTag({{ $tag->id }})"
                        class="rounded-lg border border-[#E0D6C2] px-2.5 py-1 text-xs font-semibold text-[#1E1E1E] hover:border-[#C9A227]"
                    >
                        Edit
                    </button>
                    <button
                        type="button"
                        wire:click="deleteTag({{ $tag->id }})"
                        wire:confirm="Delete tag {{ $tag->name }}?"
                        class="rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50"
                    >
                        Delete
                    </button>
                </div>
            </div>
        @empty
            <div class="rounded-2xl border border-dashed border-[#E0D6C2] bg-white p-6 text-center text-xs text-[#8C8474]">
                No tags in <strong>{{ $groups[$activeGroup] ?? $activeGroup }}</strong> yet. Tap <strong>+ New Tag</strong> to add one.
            </div>
        @endforelse
    </div>
</div>
