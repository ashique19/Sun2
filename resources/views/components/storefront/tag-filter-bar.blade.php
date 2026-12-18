@props([
    'tagGroups' => [],
    'availableTagsByGroup' => collect(),
    'selectedTags' => [],
])

@if ($availableTagsByGroup->isNotEmpty())
    <div class="mb-5 space-y-2 rounded-xl border border-[#EFE7D6] bg-white/80 p-3" data-storefront-tag-filters>
        @foreach ($tagGroups as $gKey => $gLabel)
            @php
                $groupTags = $availableTagsByGroup->get($gKey, collect());
            @endphp
            @if ($groupTags->isNotEmpty())
                <div class="flex items-center gap-2 overflow-x-auto pb-0.5">
                    <span class="shrink-0 text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">{{ $gLabel }}:</span>
                    <div class="flex items-center gap-1.5">
                        @foreach ($groupTags as $tag)
                            @php
                                $active = in_array($tag->slug, $selectedTags, true);
                            @endphp
                            <button
                                type="button"
                                wire:click="toggleTag('{{ $tag->slug }}')"
                                class="shrink-0 rounded-full border px-2.5 py-1 text-xs font-medium transition {{ $active ? 'border-[#C9A227] bg-[#C9A227] text-white' : 'border-[#E0D6C2] bg-white text-[#5C564C] hover:border-[#C9A227] hover:text-[#1E1E1E]' }}"
                            >
                                {{ $tag->name }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach
    </div>
@endif
