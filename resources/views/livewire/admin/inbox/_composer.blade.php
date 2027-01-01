                <div
                    data-inbox-composer
                    class="shrink-0 border-t border-[#E7DFCF] bg-white px-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-2.5 xl:px-4 xl:py-3">
                    @if ($error)
                        <p class="mb-2 text-xs text-rose-600">{{ $error }}</p>
                    @endif

                    @if ($replyToMessage)
                        <div class="mb-2 flex items-start justify-between gap-3 rounded-2xl border border-[#E7DFCF] bg-[#FAF6EF] px-3 py-2">
                            <a href="#inbox-msg-{{ $replyToMessage->id }}"
                                class="flex min-w-0 flex-1 items-center gap-2 text-left no-underline"
                                data-inbox-quote-target="{{ $replyToMessage->id }}">
                                @if ($replyToMessage->isImageAttachment())
                                    <img src="{{ $replyToMessage->staffMediaUrl() }}" alt="" class="h-10 w-10 shrink-0 rounded-lg object-cover" loading="lazy">
                                @elseif ($replyToMessage->isVideoAttachment())
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-[#1E1E1E] text-white" aria-hidden="true">▶</span>
                                @elseif ($replyToMessage->isAudioAttachment())
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-[#E7DFCF] text-[#1E1E1E]" aria-hidden="true">♪</span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block text-[11px] font-semibold text-[#6B6459]">Replying to</span>
                                    <span class="inbox-msg-body block truncate text-xs text-[#1E1E1E]">{{ $replyToMessage->previewText(120) }}</span>
                                </span>
                            </a>
                            <button type="button" wire:click="clearReplyTo" class="shrink-0 text-xs text-[#8C8474] hover:text-[#1E1E1E]">
                                Cancel
                            </button>
                        </div>
                    @endif

                    @if ($replyImages !== [])
                        <div class="mb-2 rounded-2xl border border-[#E7DFCF] bg-[#FAF6EF] px-3 py-2">
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <p class="text-[11px] font-semibold text-[#6B6459]">Tap a photo to edit before sending</p>
                                <button type="button" wire:click="clearReplyImages" class="text-xs text-[#8C8474] hover:text-[#1E1E1E]">
                                    Clear
                                </button>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @foreach ($replyImages as $index => $image)
                                    @php
                                        $composerPreviewUrl = $this->composerImagePreviewUrl($image);
                                        $composerImageEditable = $this->isEditableComposerImage($image);
                                    @endphp
                                    <div class="relative" wire:key="reply-image-{{ $index }}-{{ method_exists($image, 'getFilename') ? $image->getFilename() : $index }}">
                                        @if ($composerImageEditable)
                                            <button type="button"
                                                wire:click="openComposerImageEdit({{ $index }})"
                                                title="Edit photo"
                                                aria-label="Edit photo"
                                                class="group relative block overflow-hidden rounded-xl">
                                                @if ($composerPreviewUrl)
                                                    <img src="{{ $composerPreviewUrl }}" alt="" class="h-20 w-20 object-cover">
                                                @else
                                                    <span class="flex h-20 w-20 items-center justify-center bg-[#E7DFCF] text-[10px] font-semibold text-[#6B6459]">Photo</span>
                                                @endif
                                                <span class="absolute inset-x-0 bottom-0 flex items-center justify-center gap-1 bg-black/50 py-0.5 text-[10px] font-semibold text-white">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3" aria-hidden="true">
                                                        <path d="M2.695 14.763l-1.262 3.154a.5.5 0 00.65.65l3.155-1.262a4 4 0 001.343-.885L17.5 5.5a2.121 2.121 0 00-3-3L3.58 13.42a4 4 0 00-.885 1.343z"/>
                                                    </svg>
                                                    Edit
                                                </span>
                                            </button>
                                        @elseif ($composerPreviewUrl)
                                            <img src="{{ $composerPreviewUrl }}" alt="" class="h-20 w-20 rounded-xl object-cover">
                                        @endif
                                        <button type="button"
                                            wire:click="removeReplyImage({{ $index }})"
                                            class="absolute -right-1.5 -top-1.5 inline-flex h-5 w-5 items-center justify-center rounded-full bg-[#1E1E1E] text-[10px] font-bold text-white hover:bg-rose-600"
                                            title="Remove image"
                                            aria-label="Remove image">
                                            ×
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    @error('replyImages')
                        <p class="mb-2 text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                    @error('replyImages.*')
                        <p class="mb-2 text-xs text-rose-600">{{ $message }}</p>
                    @enderror

                    @if ($bulkPricedImageTargets !== [])
                        <div class="mb-2 flex items-center gap-1.5 overflow-x-auto pb-0.5">
                            <button type="button"
                                data-inbox-priced-image-send-all
                                data-inbox-priced-image-targets='@json($bulkPricedImageTargets)'
                                wire:click="sendUnrepliedPricedImages"
                                wire:loading.attr="disabled"
                                wire:target="sendUnrepliedPricedImages"
                                class="shrink-0 rounded-full border border-[#C9A227] bg-[#C9A227] px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-[#b8911f] disabled:opacity-60"
                                title="Send priced images for every unreplied photo matching above 84%">
                                <span data-inbox-priced-image-send-all-label>Send priced images</span>
                                <span class="tabular-nums">({{ count($bulkPricedImageTargets) }})</span>
                            </button>
                        </div>
                    @endif

                    <div class="flex min-w-0 max-w-full items-center gap-1.5 max-xl:gap-2 xl:gap-2">
                        <label
                            class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full border border-[#E0D6C2] bg-[#FAF6EF] text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227] xl:h-11 xl:w-11"
                            title="Attach images"
                            x-data="{
                                busy: false,
                                async resizeFile(file) {
                                    if (!file || file.type === 'image/gif' || file.size <= 350 * 1024) {
                                        return file;
                                    }
                                    try {
                                        const url = URL.createObjectURL(file);
                                        const img = await new Promise((resolve, reject) => {
                                            const el = new Image();
                                            el.onload = () => resolve(el);
                                            el.onerror = reject;
                                            el.src = url;
                                        });
                                        URL.revokeObjectURL(url);
                                        const maxDim = 1600;
                                        let w = img.naturalWidth || img.width;
                                        let h = img.naturalHeight || img.height;
                                        if (w > maxDim || h > maxDim) {
                                            if (w >= h) {
                                                h = Math.round((h * maxDim) / w);
                                                w = maxDim;
                                            } else {
                                                w = Math.round((w * maxDim) / h);
                                                h = maxDim;
                                            }
                                        }
                                        const canvas = document.createElement('canvas');
                                        canvas.width = w;
                                        canvas.height = h;
                                        const ctx = canvas.getContext('2d');
                                        ctx.fillStyle = '#FFFFFF';
                                        ctx.fillRect(0, 0, w, h);
                                        ctx.drawImage(img, 0, 0, w, h);
                                        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.84));
                                        if (!blob || blob.size >= file.size) {
                                            return file;
                                        }
                                        const baseName = (file.name || 'image').replace(/\.[^.]+$/, '');
                                        return new File([blob], baseName + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                                    } catch (e) {
                                        return file;
                                    }
                                },
                                async handleFiles(event) {
                                    const files = Array.from(event.target.files || []);
                                    event.target.value = '';
                                    if (!files.length) return;
                                    this.busy = true;
                                    try {
                                        const resized = [];
                                        for (const f of files) {
                                            resized.push(await this.resizeFile(f));
                                        }
                                        $wire.uploadMultiple(
                                            'replyImages',
                                            resized,
                                            () => { this.busy = false; },
                                            () => { this.busy = false; $wire.reportReplyImageUploadError(); }
                                        );
                                    } catch (e) {
                                        this.busy = false;
                                        $wire.reportReplyImageUploadError();
                                    }
                                }
                            }"
                            :class="busy ? 'opacity-50 pointer-events-none' : ''"
                        >
                            <input type="file" class="hidden" accept="image/jpeg,image/png,image/webp,image/gif" multiple @change="handleFiles($event)">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                                <path fill-rule="evenodd" d="M1 5.25A2.25 2.25 0 0 1 3.25 3h13.5A2.25 2.25 0 0 1 19 5.25v9.5A2.25 2.25 0 0 1 16.75 17H3.25A2.25 2.25 0 0 1 1 14.75v-9.5Zm4.78 1.47a.75.75 0 0 0-1.06 1.06l2.5 2.5a.75.75 0 0 0 1.06 0l1.72-1.72 3.22 3.22a.75.75 0 1 0 1.06-1.06l-3.75-3.75a.75.75 0 0 0-1.06 0L7.28 8.72 5.78 7.22Z" clip-rule="evenodd" />
                            </svg>
                        </label>
                        <button type="button"
                            wire:click="openComposerProductPicker"
                            @click="window.__inboxPickerClosed = false"
                            title="Send product (images, link, price)"
                            aria-label="Send product"
                            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-[#E0D6C2] bg-[#FAF6EF] text-sm font-bold text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227] xl:h-11 xl:w-11">
                            +P
                        </button>
                        @if (! empty($categoryReplyNotes))
                            <div
                                data-inbox-category-notes
                                x-data="{ open: false }"
                                @click.outside="open = false"
                                @keydown.escape.window="open = false"
                                class="relative shrink-0"
                            >
                                <button type="button"
                                    @click="open = ! open"
                                    :aria-expanded="open ? 'true' : 'false'"
                                    title="Category quick notes"
                                    aria-label="Category quick notes"
                                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-[#E0D6C2] bg-[#FAF6EF] text-[#6B6459] transition hover:border-[#C9A227] hover:text-[#C9A227] xl:h-11 xl:w-11"
                                    :class="open ? 'border-[#C9A227] bg-white text-[#C9A227]' : ''">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M4.5 2A2.5 2.5 0 0 0 2 4.5v3.879a2.5 2.5 0 0 0 .732 1.767l7.5 7.5a2.5 2.5 0 0 0 3.536 0l3.878-3.878a2.5 2.5 0 0 0 0-3.536l-7.5-7.5A2.5 2.5 0 0 0 8.38 2H4.5ZM5 6a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                                <div
                                    x-show="open"
                                    x-cloak
                                    x-transition.opacity.duration.120ms
                                    class="absolute bottom-full -left-24 z-30 mb-2 max-h-64 w-72 max-w-[calc(100vw-2rem)] overflow-y-auto rounded-2xl border border-[#E0D6C2] bg-white p-2 shadow-xl sm:left-0"
                                >
                                    @foreach ($categoryReplyNotes as $group)
                                        <div class="mb-1.5 last:mb-0">
                                            <div class="px-2 py-1 text-[10px] font-semibold uppercase tracking-wide text-[#8C8474]">
                                                {{ $group['category'] }}
                                            </div>
                                            <div class="space-y-1">
                                                @foreach ($group['bullets'] as $bullet)
                                                    <button type="button"
                                                        @click="$wire.set('replyText', ($wire.replyText ? $wire.replyText + '\n' : '') + @js($bullet)); open = false"
                                                        class="block w-full rounded-xl px-2.5 py-2 text-left text-xs leading-snug text-[#1E1E1E] transition hover:bg-[#FAF6EF]">
                                                        {{ $bullet }}
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        <div class="min-w-0 flex-1 self-center">
                            @if ($selectedConversation && ! $selectedConversation->isWithinMessagingWindow())
                                <button type="button"
                                    wire:click="sendDeliveryFailedNotification"
                                    wire:loading.attr="disabled"
                                    wire:target="sendDeliveryFailedNotification"
                                    class="mb-1.5 block text-left text-xs font-semibold text-[#C9A227] underline underline-offset-2 hover:text-[#a8841b] disabled:opacity-60">
                                    <span wire:loading.remove wire:target="sendDeliveryFailedNotification">Send delivery failed notification</span>
                                    <span wire:loading wire:target="sendDeliveryFailedNotification">Sending delivery failed notification…</span>
                                </button>
                            @endif
                            <div wire:loading wire:target="replyImages" class="mb-1 text-[11px] text-[#8C8474]">Uploading images…</div>
                            @php
                                $replyRows = max(1, min(8, substr_count((string) $replyText, "\n") + 1));
                                $queuedForThread = $this->queuedOutboundForOpenThread();
                                $failedBgForThread = $this->backgroundFailedSendsForOpenThread();
                            @endphp
                            @if ($failedBgForThread !== [])
                                <div class="mb-1.5 space-y-1">
                                    @foreach ($failedBgForThread as $failedItem)
                                        <div wire:key="failed-bg-outbound-{{ $failedItem['id'] }}"
                                            class="flex items-center justify-between gap-2 rounded-xl border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-[11px] text-rose-900">
                                            <div class="min-w-0">
                                                <p class="truncate"><span class="font-semibold">Failed:</span> {{ $failedItem['text'] }}</p>
                                                <p class="truncate text-[10px] text-rose-700">{{ $failedItem['error'] }}</p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-2">
                                                <button type="button"
                                                    wire:click="retryBackgroundFailedSend('{{ $failedItem['id'] }}')"
                                                    class="font-semibold text-rose-800 underline">
                                                    Retry
                                                </button>
                                                <button type="button"
                                                    wire:click="dismissBackgroundFailedSend('{{ $failedItem['id'] }}')"
                                                    class="font-semibold text-rose-600 hover:underline">
                                                    Remove
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            @if ($queuedForThread !== [])
                                <div class="mb-1.5 space-y-1">
                                    @foreach ($queuedForThread as $queuedItem)
                                        <div wire:key="queued-outbound-{{ $queuedItem['id'] }}"
                                            class="flex items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50/80 px-2.5 py-1 text-[11px] text-amber-900">
                                            <span class="min-w-0 truncate">
                                                <span class="font-semibold">Queued:</span> {{ $queuedItem['text'] }}
                                            </span>
                                            <button type="button"
                                                wire:click="removeQueuedOutbound('{{ $queuedItem['id'] }}')"
                                                class="shrink-0 font-semibold text-amber-800 hover:underline">
                                                Remove
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            <div class="relative min-w-0">
                            <textarea
                                data-inbox-reply-text
                                wire:key="inbox-reply-text"
                                wire:model="replyText"
                                rows="{{ $replyRows }}"
                                placeholder="{{ $replyToMessage ? 'Write a reply…' : 'Message…' }}"
                                class="block w-full min-w-0 min-h-10 resize-none rounded-2xl border border-[#E0D6C2] bg-[#FAF6EF] py-2 pl-4 pr-12 text-sm leading-5 focus:border-[#C9A227] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#C9A227] xl:min-h-11 xl:py-2.5 xl:pr-4"
                                wire:keydown.enter.exact.prevent="sendReply({{ $selectedConversation->id }})"
                                x-on:keydown.enter.exact="window.__inboxClearComposer?.()"
                                title="Enter to send · Shift+Enter for a new line"
                            ></textarea>
                            <button type="button"
                                wire:click="sendReply({{ $selectedConversation->id }})"
                                wire:loading.attr="disabled"
                                wire:target="sendReply"
                                x-on:pointerdown.prevent
                                x-on:click="window.__inboxClearComposer?.()"
                                data-inbox-keep-composer-focus
                                class="absolute right-1.5 top-1/2 inline-flex h-8 w-8 shrink-0 -translate-y-1/2 items-center justify-center rounded-full bg-[#C9A227] text-white hover:bg-[#b89220] disabled:opacity-60 xl:hidden"
                                aria-label="Send">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                    <path d="M3.105 2.288a.75.75 0 0 0-.826.95l1.414 4.926A1.5 1.5 0 0 0 5.135 9.25h6.115a.75.75 0 0 1 0 1.5H5.135a1.5 1.5 0 0 0-1.442 1.086l-1.414 4.926a.75.75 0 0 0 .826.95 28.897 28.897 0 0 0 15.293-7.154.75.75 0 0 0 0-1.115A28.897 28.897 0 0 0 3.105 2.288Z" />
                                </svg>
                            </button>
                            </div>
                        </div>
                        <button type="button"
                            wire:click="sendReply({{ $selectedConversation->id }})"
                            wire:loading.attr="disabled"
                            wire:target="sendReply"
                            x-on:pointerdown.prevent
                            x-on:click="window.__inboxClearComposer?.()"
                            data-inbox-keep-composer-focus
                            class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#C9A227] text-white hover:bg-[#b89220] disabled:opacity-60 xl:inline-flex"
                            aria-label="Send">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                                <path d="M3.105 2.288a.75.75 0 0 0-.826.95l1.414 4.926A1.5 1.5 0 0 0 5.135 9.25h6.115a.75.75 0 0 1 0 1.5H5.135a1.5 1.5 0 0 0-1.442 1.086l-1.414 4.926a.75.75 0 0 0 .826.95 28.897 28.897 0 0 0 15.293-7.154.75.75 0 0 0 0-1.115A28.897 28.897 0 0 0 3.105 2.288Z" />
                            </svg>
                        </button>
                    </div>
                </div>
