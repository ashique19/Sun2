<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-[#1E1E1E]">AI Design Studio</h1>
            <p class="mt-0.5 text-xs text-[#6B6459]">
                Pick materials from your inventory (no photos required) to generate craftable jewellery designs, artisan steps &amp; cost estimates.
            </p>
        </div>
        <a href="{{ route('admin.materials') }}" wire:navigate
            class="inline-flex items-center gap-1.5 rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs font-medium text-[#1E1E1E] hover:border-[#8F7218] hover:text-[#7A6114]">
            Manage Materials
        </a>
    </div>

    <div class="grid gap-5 lg:grid-cols-12">
        {{-- Left: Builder Controls --}}
        <div class="space-y-4 lg:col-span-5">
            <div class="rounded-xl border border-[#E7DFCF] bg-white p-4 space-y-4">
                {{-- Jewellery Type --}}
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wider text-[#6B6459]">1. Jewellery Type</label>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($jewelleryTypes as $type)
                            <button type="button" wire:click="$set('jewelleryType', '{{ $type }}')"
                                class="rounded-full border px-3 py-1 text-xs transition {{ $jewelleryType === $type ? 'border-[#8F7218] bg-[#8F7218] text-white' : 'border-[#E0D6C2] bg-white text-[#5C564C] hover:border-[#8F7218]' }}">
                                {{ $type }}
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Style --}}
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wider text-[#6B6459]">2. Style / Vibe</label>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($styles as $st)
                            <button type="button" wire:click="$set('style', '{{ $st }}')"
                                class="rounded-full border px-3 py-1 text-xs transition {{ $style === $st ? 'border-[#8F7218] bg-[#8F7218] text-white' : 'border-[#E0D6C2] bg-white text-[#5C564C] hover:border-[#8F7218]' }}">
                                {{ $st }}
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Inventory Materials --}}
                <div>
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-semibold uppercase tracking-wider text-[#6B6459]">
                            3. Select Materials ({{ count($selectedMaterialIds) }})
                        </label>
                        @if (count($selectedMaterialIds) > 0 || $extraMaterials !== '' || $referencePhoto)
                            <button type="button" wire:click="clearSelection" class="text-[11px] text-[#7A6114] hover:underline">
                                Clear
                            </button>
                        @endif
                    </div>

                    @if ($selectedMaterials->isNotEmpty())
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($selectedMaterials as $sel)
                                <button type="button" wire:click="toggleMaterial({{ $sel->id }})"
                                    class="inline-flex items-center gap-1 rounded-full bg-[#FAF6EF] border border-[#8F7218]/40 px-2.5 py-0.5 text-[11px] font-medium text-[#7A6114]">
                                    <span>{{ $sel->name }}</span>
                                    <span>&times;</span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <input type="text" wire:model.live.debounce.250ms="materialSearch" placeholder="Search materials..."
                        class="mt-2 w-full rounded-lg border border-[#E0D6C2] bg-[#FAF6EF]/50 px-3 py-1.5 text-xs text-[#1E1E1E] focus:border-[#8F7218] focus:bg-white focus:outline-none">

                    <div class="mt-2 max-h-48 overflow-y-auto rounded-lg border border-[#ECE4D4] divide-y divide-[#ECE4D4]">
                        @forelse ($materials as $mat)
                            @php $isPicked = in_array($mat->id, $selectedMaterialIds, true); @endphp
                            <button type="button" wire:click="toggleMaterial({{ $mat->id }})"
                                class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition {{ $isPicked ? 'bg-[#FAF6EF] font-medium text-[#7A6114]' : 'bg-white text-[#1E1E1E] hover:bg-[#FAF6EF]/50' }}">
                                <span class="truncate">{{ $mat->name }}</span>
                                <span class="shrink-0 text-[11px] text-[#6B6459]">৳{{ number_format((float) $mat->unit_cost, 0) }}/{{ $mat->unit ?: 'pc' }}</span>
                            </button>
                        @empty
                            <p class="p-3 text-center text-xs text-[#6B6459]">No materials found.</p>
                        @endforelse
                    </div>
                </div>

                {{-- Extra Materials Text --}}
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wider text-[#6B6459]">4. Extra Materials / Notes (Optional)</label>
                    <textarea wire:model="extraMaterials" rows="2"
                        placeholder="e.g. 6mm white pearls, red silk tassel, antique brass peacock charm..."
                        class="mt-1.5 w-full rounded-lg border border-[#E0D6C2] bg-[#FAF6EF]/50 px-3 py-2 text-xs text-[#1E1E1E] focus:border-[#8F7218] focus:bg-white focus:outline-none"></textarea>
                </div>

                {{-- Optional 1 Group Photo --}}
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wider text-[#6B6459]">5. Group Photo of Materials (Optional)</label>
                    <p class="mt-0.5 text-[11px] text-[#6B6459]">Snap 1 quick photo of charms/beads on a table if you want Gemini to see them.</p>
                    <input type="file" wire:model="referencePhoto" accept="image/*"
                        class="mt-1.5 block w-full text-xs text-[#5C564C] file:mr-2 file:rounded-lg file:border file:border-[#E0D6C2] file:bg-[#FAF6EF] file:px-3 file:py-1 file:text-xs file:font-medium file:text-[#7A6114]">
                </div>

                @if ($errorMessage)
                    <p class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">{{ $errorMessage }}</p>
                @endif

                <button type="button" wire:click="generateDesign" wire:loading.attr="disabled" wire:target="generateDesign,referencePhoto"
                    class="w-full rounded-lg bg-[#8F7218] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#7A6114] disabled:opacity-50">
                    <span wire:loading.remove wire:target="generateDesign">Generate Design Concept</span>
                    <span wire:loading wire:target="generateDesign">Designing with Gemini… (15–30s)</span>
                </button>
            </div>
        </div>

        {{-- Right: Generated Result --}}
        <div class="lg:col-span-7">
            @if ($result)
                <div class="rounded-xl border border-[#E7DFCF] bg-white p-4 sm:p-5 space-y-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-base font-semibold text-[#1E1E1E]">{{ $result['title'] }}</h2>
                            <p class="mt-0.5 text-xs text-[#6B6459]">{{ $result['jewellery_type'] }} · {{ $result['style'] }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            @if ($savedProductUrl)
                                <a href="{{ $savedProductUrl }}" wire:navigate
                                    class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-800">
                                    Open Draft Product &rarr;
                                </a>
                            @else
                                <button type="button" wire:click="saveAsDraftProduct" wire:loading.attr="disabled"
                                    class="rounded-lg border border-[#8F7218] bg-[#FAF6EF] px-3 py-1.5 text-xs font-medium text-[#7A6114] hover:bg-[#8F7218] hover:text-white">
                                    Save as Draft Product
                                </button>
                            @endif
                        </div>
                    </div>

                    @if (! empty($result['image_url']))
                        <div class="overflow-hidden rounded-xl border border-[#ECE4D4] bg-[#FAF6EF]">
                            <img src="{{ $result['image_url'] }}" alt="{{ $result['title'] }}" class="mx-auto max-h-96 w-full object-contain">
                        </div>
                    @endif

                    @if (! empty($result['concept_summary']))
                        <p class="text-xs leading-relaxed text-[#3A352E]">{{ $result['concept_summary'] }}</p>
                    @endif

                    {{-- Bill of Materials + Cost --}}
                    <div>
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-[#6B6459]">Bill of Materials</h3>
                            <span class="rounded-full bg-[#FAF6EF] px-2.5 py-0.5 text-xs font-semibold text-[#7A6114]">
                                Est. Material Cost: ৳{{ number_format((float) ($result['estimated_cost'] ?? 0), 2) }}
                            </span>
                        </div>
                        <div class="mt-2 divide-y divide-[#ECE4D4] rounded-lg border border-[#ECE4D4] text-xs">
                            @foreach ($result['bom'] ?? [] as $row)
                                <div class="flex items-center justify-between gap-2 px-3 py-2">
                                    <div class="min-w-0">
                                        <p class="font-medium text-[#1E1E1E]">{{ $row['material_name'] }}</p>
                                        @if (! empty($row['note']))
                                            <p class="text-[11px] text-[#6B6459]">{{ $row['note'] }}</p>
                                        @endif
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <p class="font-medium text-[#1E1E1E]">{{ $row['quantity'] }} {{ $row['unit'] }}</p>
                                        @if (($row['line_cost'] ?? 0) > 0)
                                            <p class="text-[11px] text-[#6B6459]">৳{{ number_format((float) $row['line_cost'], 2) }}</p>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Artisan Assembly Steps --}}
                    @if (! empty($result['assembly_steps']))
                        <div>
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-[#6B6459]">Artisan Assembly Steps</h3>
                            <ol class="mt-2 list-decimal space-y-1.5 pl-4 text-xs text-[#3A352E]">
                                @foreach ($result['assembly_steps'] as $step)
                                    <li>{{ $step }}</li>
                                @endforeach
                            </ol>
                        </div>
                    @endif
                </div>
            @else
                <div class="flex h-full min-h-80 flex-col items-center justify-center rounded-xl border border-dashed border-[#DFD5C2] bg-white/60 p-8 text-center">
                    <p class="text-sm font-medium text-[#1E1E1E]">Ready to design your next piece</p>
                    <p class="mt-1 max-w-sm text-xs text-[#6B6459]">
                        Pick 2–5 materials on the left (or type them in), choose a jewellery type &amp; style, and click <strong>Generate Design Concept</strong>.
                    </p>
                </div>
            @endif
        </div>
    </div>
</div>
