@props([
    'tagGroups' => [],
    'availableTagsByGroup' => collect(),
    'selectedTags' => [],
])

@if ($availableTagsByGroup->isNotEmpty())
    @php
        $allAvailableTags = $availableTagsByGroup->flatten(1)->keyBy('slug');
        $activeCount = count($selectedTags);
    @endphp
    <div class="mb-5" x-data="{ open: false }" data-storefront-tag-filters>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                @click="open = ! open"
                :aria-expanded="open.toString()"
                class="inline-flex items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-medium transition {{ $activeCount > 0 ? 'border-[#C9A227] bg-[#FAF6EF] text-[#7A6114]' : 'border-[#E0D6C2] bg-white text-[#5C564C] hover:border-[#C9A227] hover:text-[#1E1E1E]' }}">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
                    <path d="M10 3.75a2 2 0 1 0-4 0 2 2 0 0 0 4 0ZM17.25 4.5a.75.75 0 0 0 0-1.5h-5.5a.75.75 0 0 0 0 1.5h5.5ZM5 3.75a.75.75 0 0 1-.75.75h-1.5a.75.75 0 0 1 0-1.5h1.5a.75.75 0 0 1 .75.75ZM4.25 17a.75.75 0 0 0 0-1.5h-1.5a.75.75 0 0 0 0 1.5h1.5ZM17.25 17a.75.75 0 0 0 0-1.5h-5.5a.75.75 0 0 0 0 1.5h5.5ZM9 10a.75.75 0 0 1-.75.75h-5.5a.75.75 0 0 1 0-1.5h5.5A.75.75 0 0 1 9 10ZM17.25 10.75a.75.75 0 0 0 0-1.5h-1.5a.75.75 0 0 0 0 1.5h1.5ZM14 10a2 2 0 1 0-4 0 2 2 0 0 0 4 0ZM10 16.25a2 2 0 1 0-4 0 2 2 0 0 0 4 0Z" />
                </svg>
                <span>Filter</span>
                @if ($activeCount > 0)
                    <span class="rounded-full bg-[#C9A227] px-1.5 py-0.2 text-[10px] font-semibold text-white tabular-nums">{{ $activeCount }}</span>
                @endif
            </button>

            @foreach ($selectedTags as $slug)
                @php
                    $activeTag = $allAvailableTags->get($slug);
                @endphp
                @if ($activeTag)
                    <button type="button"
                        wire:click="toggleTag('{{ $activeTag->slug }}')"
                        class="inline-flex items-center gap-1 rounded-full bg-[#C9A227] px-2.5 py-1 text-xs font-medium text-white hover:bg-[#b8931f]">
                        <span>{{ $activeTag->name }}</span>
                        <span aria-hidden="true" class="text-white/80">×</span>
                    </button>
                @endif
            @endforeach
        </div>

        <div x-show="open" x-cloak x-transition.opacity.duration.150ms
            class="mt-2.5 space-y-3 rounded-xl border border-[#EFE7D6] bg-white p-3.5 shadow-xs">
            @foreach ($tagGroups as $gKey => $gLabel)
                @php
                    $groupTags = $availableTagsByGroup->get($gKey, collect());
                @endphp
                @if ($groupTags->isNotEmpty())
                    <div>
                        <p class="mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-[#8C8474]">{{ $gLabel }}</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($groupTags as $tag)
                                @php
                                    $active = in_array($tag->slug, $selectedTags, true);
                                @endphp
                                <button
                                    type="button"
                                    wire:click="toggleTag('{{ $tag->slug }}')"
                                    class="rounded-full border px-2.5 py-1 text-xs font-medium transition {{ $active ? 'border-[#C9A227] bg-[#C9A227] text-white' : 'border-[#E0D6C2] bg-[#FAF6EF]/50 text-[#5C564C] hover:border-[#C9A227] hover:text-[#1E1E1E]' }}"
                                >
                                    {{ $tag->name }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
@endif
