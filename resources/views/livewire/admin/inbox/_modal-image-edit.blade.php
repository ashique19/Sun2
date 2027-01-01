    @php
        $composerEditImage = $composerImageEditIndex !== null
            ? ($replyImages[$composerImageEditIndex] ?? null)
            : null;
        $composerEditUrl = $composerEditImage ? $this->composerImagePreviewUrl($composerEditImage) : null;
        $imageEditMode = ($imageEditMessage && $imageEditMessage->isImageAttachment())
            ? 'send'
            : ($composerEditUrl ? 'composer' : null);
        $imageEditSrc = $imageEditMode === 'send'
            ? route('admin.inbox.media', $imageEditMessage)
            : $composerEditUrl;
        $closeImageEditAction = $imageEditMode === 'composer' ? 'closeComposerImageEdit' : 'closeImageEdit';
        $imageEditKey = $imageEditMode === 'send'
            ? 'send-'.$imageEditMessage->id
            : 'composer-'.$composerImageEditIndex.'-'.(
                is_object($composerEditImage) && method_exists($composerEditImage, 'getFilename')
                    ? $composerEditImage->getFilename()
                    : 'file'
            );
    @endphp
    @if ($imageEditSrc)
        <div x-data="{ open: true }" wire:key="image-edit-teleport-{{ $imageEditKey }}">
            @teleport('body')
                <div
                    x-show="open"
                    data-inbox-image-edit-modal
                    data-inbox-image-edit-mode="{{ $imageEditMode }}"
                    wire:key="image-edit-modal-{{ $imageEditKey }}"
                    @click.self="open = false"
                    @keydown.escape.window="if (open) { open = false; $wire.{{ $closeImageEditAction }}(); }"
                    wire:click.self="{{ $closeImageEditAction }}"
                    class="fixed inset-0 flex items-end justify-center overflow-y-auto overscroll-contain bg-black/50 p-0 sm:items-center sm:p-4"
                    style="z-index: 100000;"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="inbox-image-edit-title"
                >
                    <div
                        class="relative flex w-full max-w-3xl flex-col overflow-hidden rounded-t-2xl border border-[#E7DFCF] bg-white shadow-2xl sm:rounded-2xl"
                        style="max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); max-height: calc(100svh - 1rem); min-height: 0;"
                        @click.stop
                        wire:ignore.self
                        x-data="inboxImageEdit(@js($imageEditSrc), @js($this->getId()), @js($imageEditMode))"
                    >
                        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#E7DFCF] px-4 py-3">
                            <div class="min-w-0">
                                <h3 id="inbox-image-edit-title" class="text-base font-semibold text-[#1E1E1E]">
                                    {{ $imageEditMode === 'composer' ? 'Edit photo' : 'Edit & send image' }}
                                </h3>
                                <p class="mt-0.5 text-xs text-[#8C8474]">
                                    {{ $imageEditMode === 'composer'
                                        ? 'Crop, rotate, or add text, then save. Send from the composer when you are ready.'
                                        : 'Crop, add text, then send back to the customer.' }}
                                </p>
                            </div>
                            <button type="button" @click="open = false" wire:click="{{ $closeImageEditAction }}" class="text-2xl leading-none text-[#8C8474] hover:text-[#1E1E1E]" aria-label="Close">&times;</button>
                        </div>

                        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-4" style="-webkit-overflow-scrolling: touch;">
                            <div
                                data-inbox-cropper-stage
                                class="relative overflow-hidden rounded-lg bg-black/5 p-2"
                                style="height: min(42vh, 22rem); max-height: min(42vh, 22rem); touch-action: none; overscroll-behavior: none;"
                            >
                                <img
                                    x-ref="editImage"
                                    src="{{ $imageEditSrc }}"
                                    alt="{{ $imageEditMode === 'composer' ? 'Photo to send' : 'Customer image' }}"
                                    class="block max-w-full"
                                    draggable="false"
                                >
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button type="button" @click="rotate(-90)" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">Rotate left</button>
                                <button type="button" @click="rotate(90)" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">Rotate right</button>
                                <button type="button" @click="resetCrop()" class="rounded-full border border-[#E0D6C2] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#6B6459]">Reset crop</button>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Text on image</label>
                                    <input type="text"
                                        x-model="overlayText"
                                        maxlength="80"
                                        placeholder="e.g. Available · Tk 2500"
                                        class="w-full rounded-xl border border-[#E0D6C2] px-3 py-2 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]">
                                </div>
                                <div>
                                    <div class="mb-1 flex items-center justify-between gap-2">
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Text size</label>
                                        <span class="text-[11px] font-semibold tabular-nums text-[#6B6459]" x-text="`${overlayTextSize}px`">48px</span>
                                    </div>
                                    <input type="range" min="24" max="240" step="2" x-model.number="overlayTextSize" class="w-full">
                                </div>
                            </div>

                            <div class="flex gap-1.5" role="group" aria-label="Text position">
                                @foreach ([
                                    'top-left' => 'Top left',
                                    'top-right' => 'Top right',
                                    'bottom-left' => 'Bottom left',
                                    'bottom-right' => 'Bottom right',
                                    'center' => 'Center',
                                ] as $value => $label)
                                    <button type="button"
                                        @click="overlayTextPosition = '{{ $value }}'"
                                        title="{{ $label }}"
                                        aria-label="{{ $label }}"
                                        :aria-pressed="overlayTextPosition === '{{ $value }}' ? 'true' : 'false'"
                                        :class="overlayTextPosition === '{{ $value }}'
                                            ? 'border-[#1E1E1E] bg-[#1E1E1E] text-white'
                                            : 'border-[#E0D6C2] bg-white text-[#1E1E1E] hover:bg-[#FAF6EF]'"
                                        class="inline-flex h-9 flex-1 items-center justify-center rounded-lg border transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                            <rect x="2.5" y="2.5" width="15" height="15" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5" opacity="0.45"/>
                                            @switch($value)
                                                @case('top-left')
                                                    <rect x="4" y="4" width="5.5" height="4" rx="0.75"/>
                                                    @break
                                                @case('top-right')
                                                    <rect x="10.5" y="4" width="5.5" height="4" rx="0.75"/>
                                                    @break
                                                @case('bottom-left')
                                                    <rect x="4" y="12" width="5.5" height="4" rx="0.75"/>
                                                    @break
                                                @case('bottom-right')
                                                    <rect x="10.5" y="12" width="5.5" height="4" rx="0.75"/>
                                                    @break
                                                @default
                                                    <rect x="6.5" y="7.5" width="7" height="5" rx="0.75"/>
                                            @endswitch
                                        </svg>
                                        <span class="sr-only">{{ $label }}</span>
                                    </button>
                                @endforeach
                            </div>

                            <div x-show="previewUrl" x-cloak class="rounded-xl border border-[#E7DFCF] bg-[#FAF6EF] p-2">
                                <p class="mb-1 text-[11px] font-semibold uppercase tracking-wide text-[#8C8474]">Preview</p>
                                <img :src="previewUrl" alt="Edited preview" class="mx-auto max-h-40 rounded-lg object-contain">
                            </div>

                            <p x-show="error" x-text="error" class="text-xs text-rose-600" x-cloak></p>
                        </div>

                        <div class="flex shrink-0 items-center justify-end gap-2 border-t border-[#E7DFCF] px-4 py-3">
                            <button type="button" @click="open = false" wire:click="{{ $closeImageEditAction }}" class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm font-semibold text-[#6B6459]">Cancel</button>
                            <button type="button"
                                @click="sendEdited()"
                                :disabled="busy"
                                class="rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b89220] disabled:opacity-60">
                                @if ($imageEditMode === 'composer')
                                    <span x-show="!busy">Save</span>
                                    <span x-show="busy" x-cloak>Saving…</span>
                                @else
                                    <span x-show="!busy">Send to customer</span>
                                    <span x-show="busy" x-cloak>Sending…</span>
                                @endif
                            </button>
                        </div>
                    </div>
                </div>
            @endteleport
        </div>
    @endif
