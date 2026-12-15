<div>
    <a href="{{ route('admin.materials') }}" wire:navigate class="text-sm text-[#C9A227] hover:underline">&larr; Materials</a>
    <h1 class="mt-2 mb-6 font-serif text-3xl font-semibold">{{ $material?->name ?? 'Create Material' }}</h1>

    @if ($message)
        <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ $message }}</div>
    @endif
    @if ($error)
        <div class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $error }}</div>
    @endif

    <form wire:submit="save" class="max-w-2xl space-y-4 rounded-xl border border-[#EFE7D6] bg-white p-6">
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="mb-1 block text-sm font-medium">Name</label>
                <input type="text" wire:model="name" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">SKU</label>
                <input type="text" wire:model="sku" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                @error('sku') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Unit</label>
                <input type="text" wire:model="unit" placeholder="pcs, m, kg…" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                @error('unit') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Unit cost (৳)</label>
                <input type="number" min="0" step="0.01" wire:model="unit_cost" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                @error('unit_cost') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Stock quantity</label>
                <input type="number" min="0" step="0.001" wire:model="stock_quantity" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                @error('stock_quantity') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <label class="mb-1 block text-sm font-medium">Notes</label>
                <textarea wire:model="notes" rows="2" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm"></textarea>
            </div>
            <div class="sm:col-span-2 space-y-3 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/50 p-3.5 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <label class="block text-sm font-semibold text-[#1E1E1E]">Material Q&amp;A (Inbox Knowledge)</label>
                        <p class="text-xs text-[#8C8474]">Overrides Category Q&amp;A for products using this material.</p>
                    </div>
                    <button type="button"
                        wire:click="$toggle('showManageQuestions')"
                        class="rounded-lg border border-[#E0D6C2] bg-white px-2.5 py-1 text-xs font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227]">
                        {{ $showManageQuestions ? 'Done managing' : 'Manage questions' }}
                    </button>
                </div>

                @if ($showManageQuestions)
                    <div class="space-y-2.5 rounded-lg border border-[#E7DFCF] bg-white p-3">
                        <p class="text-xs font-semibold text-[#1E1E1E]">Shared Question List (all categories &amp; materials)</p>
                        <div class="flex gap-2">
                            <input type="text"
                                wire:model="newQuestionText"
                                wire:keydown.enter.prevent="addMasterQuestion"
                                placeholder="Add a new question…"
                                class="min-w-0 flex-1 rounded-lg border border-[#E0D6C2] px-3 py-1.5 text-xs focus:border-[#C9A227] focus:outline-none">
                            <button type="button"
                                wire:click="addMasterQuestion"
                                class="shrink-0 rounded-lg bg-[#C9A227] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#b8931f]">
                                + Add
                            </button>
                        </div>
                        <div class="divide-y divide-[#F4EFE4] text-xs">
                            @foreach ($masterQuestions as $mq)
                                <div class="flex items-center justify-between gap-2 py-1.5" wire:key="mat-master-q-{{ $mq['id'] }}">
                                    <span class="text-[#1E1E1E]">{{ $mq['question'] }}</span>
                                    <button type="button"
                                        wire:click="deleteMasterQuestion('{{ $mq['id'] }}')"
                                        wire:confirm="Delete this question from the shared list?"
                                        class="shrink-0 text-rose-600 hover:underline">
                                        Delete
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="space-y-2">
                    <select wire:model.live="selectedQuestionId"
                        class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none">
                        <option value="">Select a question…</option>
                        @foreach ($masterQuestions as $mq)
                            <option value="{{ $mq['id'] }}">
                                {{ $mq['question'] }}{{ isset($qaAnswers[$mq['id']]) ? ' ✓' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <textarea wire:model="answerInput" rows="2"
                        placeholder="Write this material's answer for the selected question…"
                        class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none"></textarea>
                    <button type="button"
                        wire:click="saveQaAnswer"
                        @disabled($selectedQuestionId === '')
                        class="rounded-lg bg-[#1E1E1E] px-4 py-1.5 text-xs font-semibold text-white hover:bg-black disabled:opacity-40">
                        Save answer
                    </button>
                </div>

                @if ($qaAnswers !== [])
                    @php
                        $questionLabels = collect($masterQuestions)->pluck('question', 'id')->all();
                    @endphp
                    <div class="space-y-2 border-t border-[#E7DFCF] pt-3">
                        @foreach ($qaAnswers as $qid => $ans)
                            <div class="rounded-lg border border-[#E7DFCF] bg-white p-2.5 text-xs" wire:key="mat-qa-{{ $qid }}">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="font-semibold text-[#1E1E1E]">{{ $questionLabels[$qid] ?? $qid }}</p>
                                    <div class="flex shrink-0 items-center gap-2">
                                        <button type="button" wire:click="editQaAnswer('{{ $qid }}')" class="text-[#C9A227] hover:underline">Edit</button>
                                        <button type="button" wire:click="removeQaAnswer('{{ $qid }}')" class="text-rose-600 hover:underline">Remove</button>
                                    </div>
                                </div>
                                <p class="mt-1 whitespace-pre-line text-[#6B6459]">{{ $ans }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 pt-2">
            <button type="submit" class="rounded-full bg-[#C9A227] px-8 py-2.5 text-sm font-semibold text-white hover:bg-[#b8931f]">
                {{ $material ? 'Save Material' : 'Create Material' }}
            </button>
            @if ($material && $canDelete)
                <button type="button" wire:click="delete" wire:confirm="Delete this material?"
                    class="rounded-full border border-rose-300 px-6 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">
                    Delete
                </button>
            @elseif ($material)
                <p class="text-xs text-[#8C8474]">Delete is disabled while products use this material.</p>
            @endif
        </div>
    </form>

    @if ($material)
        <div class="mt-6 max-w-2xl space-y-4 rounded-xl border border-[#EFE7D6] bg-white p-6">
            <h2 class="font-serif text-xl font-semibold">Receive stock (purchase)</h2>
            <p class="text-sm text-[#8C8474]">Adds to inventory and updates moving-average unit cost. Do not also book this as an Expense.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium">Quantity received</label>
                    <input type="number" min="0.001" step="0.001" wire:model="receive_quantity" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                    @error('receive_quantity') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Total paid (৳)</label>
                    <input type="number" min="0" step="0.01" wire:model="receive_total_cost" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                    @error('receive_total_cost') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>
            <button type="button" wire:click="receiveStock"
                class="rounded-full border border-[#C9A227] px-6 py-2 text-sm font-semibold text-[#C9A227] hover:bg-[#FAF6EF]">
                Receive stock
            </button>
        </div>
    @endif
</div>
