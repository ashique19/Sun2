<div>
    <a href="{{ route('admin.categories') }}" wire:navigate class="text-sm text-[#C9A227] hover:underline">&larr; Categories</a>
    <h1 class="font-serif text-3xl font-semibold mt-2 mb-6">{{ $category?->name ?? 'Create Category' }}</h1>

    @if ($message)
        <div class="rounded-lg bg-emerald-50 text-emerald-700 text-sm px-4 py-3 mb-4">{{ $message }}</div>
    @endif
    @if ($error)
        <div class="rounded-lg bg-rose-50 text-rose-700 text-sm px-4 py-3 mb-4">{{ $error }}</div>
    @endif

    <form wire:submit="save" class="rounded-xl border border-[#EFE7D6] bg-white p-6 space-y-4 max-w-2xl">
        <div class="grid sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium mb-1">Name</label>
                <input type="text" wire:model.live="name" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                @error('name') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Slug</label>
                <input type="text" wire:model="slug" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
                @error('slug') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Display order</label>
                <input type="number" wire:model="display_order" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium mb-1">Headline</label>
                <input type="text" wire:model="headline" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium mb-1">Summary</label>
                <textarea wire:model="summary" rows="2" class="w-full rounded-lg border border-[#E0D6C2] px-4 py-2 text-sm"></textarea>
            </div>
            <div class="sm:col-span-2 space-y-3 rounded-xl border border-[#EFE7D6] bg-[#FAF6EF]/50 p-3.5 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <label class="block text-sm font-semibold text-[#1E1E1E]">Category Q&amp;A (Inbox Knowledge)</label>
                        <p class="text-xs text-[#8C8474]">Pick a question and write this category's answer. Shown as 1-tap replies in Admin Inbox.</p>
                    </div>
                    <button type="button"
                        wire:click="$toggle('showManageQuestions')"
                        class="rounded-lg border border-[#E0D6C2] bg-white px-2.5 py-1 text-xs font-medium text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227]">
                        {{ $showManageQuestions ? 'Done managing' : 'Manage questions' }}
                    </button>
                </div>

                @if ($showManageQuestions)
                    <div class="space-y-2.5 rounded-lg border border-[#E7DFCF] bg-white p-3">
                        <p class="text-xs font-semibold text-[#1E1E1E]">Shared Question List (all categories)</p>
                        <div class="flex gap-2">
                            <input type="text"
                                wire:model="newQuestionText"
                                wire:keydown.enter.prevent="addMasterQuestion"
                                placeholder="Add a new question (e.g. কানের দুল সহ নাকি?)"
                                class="min-w-0 flex-1 rounded-lg border border-[#E0D6C2] px-3 py-1.5 text-xs focus:border-[#C9A227] focus:outline-none">
                            <button type="button"
                                wire:click="addMasterQuestion"
                                class="shrink-0 rounded-lg bg-[#C9A227] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#b8931f]">
                                + Add
                            </button>
                        </div>
                        <div class="divide-y divide-[#F4EFE4] text-xs">
                            @foreach ($masterQuestions as $mq)
                                <div class="flex items-center justify-between gap-2 py-1.5" wire:key="master-q-{{ $mq['id'] }}">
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
                        placeholder="Write this category's answer for the selected question…"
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
                            <div class="rounded-lg border border-[#E7DFCF] bg-white p-2.5 text-xs" wire:key="cat-qa-{{ $qid }}">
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

            <div class="sm:col-span-2 space-y-3">
                <label class="block text-sm font-medium">Thumbnail</label>
                <p class="text-xs text-[#8C8474]">Uploaded images are resized to {{ \App\Services\Admin\CategoryImageService::MAX_EDGE }}px on the longest side.</p>
                @if ($thumbPreviewUrl)
                    <div class="flex items-start gap-4">
                        <img src="{{ $thumbPreviewUrl }}" alt="Category thumbnail"
                            class="h-28 w-28 rounded-lg object-cover border border-[#E7DFCF] bg-[#FAF6EF]">
                        <button type="button" wire:click="clearThumbnail"
                            class="text-xs text-rose-600 hover:underline mt-1">Remove image</button>
                    </div>
                @elseif ($thumbUpload)
                    <p class="text-xs text-[#6B6459]">Image selected. Save the category to store it.</p>
                @endif
                <input type="file" wire:model.live="thumbUpload" accept="image/jpeg,image/png,image/webp,image/gif"
                    class="block w-full text-sm text-[#6B6459] file:mr-3 file:rounded-lg file:border-0 file:bg-[#FAF6EF] file:px-3 file:py-2 file:text-sm file:font-medium file:text-[#1E1E1E] hover:file:bg-[#F1EADB]">
                <div wire:loading wire:target="thumbUpload" class="text-xs text-[#8C8474]">Uploading…</div>
                @error('thumbUpload') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="is_active" class="rounded border-[#E0D6C2] text-[#C9A227]">
                Active on storefront
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="is_homepage" class="rounded border-[#E0D6C2] text-[#C9A227]">
                Show on homepage
            </label>
        </div>

        <div class="flex flex-wrap items-center gap-3 pt-2">
            <button type="submit" wire:loading.attr="disabled" wire:target="thumbUpload,save"
                class="rounded-full bg-[#C9A227] px-8 py-2.5 text-sm font-semibold text-white hover:bg-[#b8931f] disabled:opacity-60">
                {{ $category ? 'Save Category' : 'Create Category' }}
            </button>

            @if ($category && $canDelete)
                <button type="button"
                    wire:click="delete"
                    wire:confirm="Delete this category? This cannot be undone."
                    class="rounded-full border border-rose-300 px-6 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">
                    Delete
                </button>
            @elseif ($category)
                <p class="text-xs text-[#8C8474]">Delete is disabled while this category has products.</p>
            @endif
        </div>
    </form>
</div>
