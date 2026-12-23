<div class="space-y-6" data-inbox-automations>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-serif text-3xl font-semibold text-[#1E1E1E]">Automations</h1>
            <p class="mt-1 text-sm text-[#8C8474]">
                Controlled auto-replies in the current session (past hour): price asks tagged against “কোন প্রডাক্ট?”, greetings tagged against “Hi”, “{{ $colorGuaranteeLabel }}” only for “{{ $colorGuaranteeCategory }}”, “{{ $deliveryChargeLabel }}”, “{{ $locationLabel }}”, “{{ $advanceLabel }}”, stepped fixed-price replies when they negotiate, and “{{ $orderProcessLabel }}” when they want to place an order.
            </p>
        </div>
        <a href="{{ route('admin.inbox') }}" wire:navigate
            class="rounded-full border border-[#E0D6C2] bg-white px-4 py-2 text-sm font-semibold text-[#6B6459] hover:border-[#C9A227] hover:text-[#C9A227]">
            Back to Inbox
        </a>
    </div>

    @if ($statusMessage)
        <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $statusMessage }}</p>
    @endif

    @if (! empty($flaggedMistakes))
        <div class="space-y-3 rounded-2xl border border-rose-200 bg-white p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-rose-800">Flagged Auto-Reply Mistakes ({{ count($flaggedMistakes) }})</h2>
                    <p class="text-xs text-[#6B6459]">Flagged via ✕ Wrong in Inbox. Review &amp; share to tighten rules.</p>
                </div>
                <button type="button" wire:click="clearMistakes"
                    class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100">
                    Clear all
                </button>
            </div>
            <div class="divide-y divide-[#ECE4D4] text-xs">
                @foreach ($flaggedMistakes as $mistake)
                    <div class="flex items-start justify-between gap-3 py-2.5">
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-semibold text-rose-800">{{ $mistake['automation'] ?? 'auto' }}</span>
                                <a href="{{ route('admin.inbox', ['conversation' => $mistake['conversation_id'] ?? 0]) }}" wire:navigate
                                    class="font-semibold text-[#C9A227] hover:underline">
                                    {{ $mistake['customer'] ?? 'Customer' }} &rarr;
                                </a>
                                @if (! empty($mistake['at']))
                                    <span class="text-[11px] text-[#8C8474]">{{ \Illuminate\Support\Carbon::parse($mistake['at'])->diffForHumans() }}</span>
                                @endif
                            </div>
                            @if (! empty($mistake['customer_message']))
                                <p class="text-[#1E1E1E]"><span class="text-[#8C8474]">Msg:</span> {{ $mistake['customer_message'] }}</p>
                            @endif
                            <p class="text-[#5C564C]"><span class="text-[#8C8474]">Reply:</span> {{ $mistake['auto_reply'] ?? '' }}</p>
                        </div>
                        <button type="button" wire:click="dismissMistake({{ (int) ($mistake['outbound_message_id'] ?? 0) }})"
                            class="shrink-0 rounded border border-[#E0D6C2] px-2 py-0.5 text-[11px] text-[#6B6459] hover:border-rose-300 hover:text-rose-700">
                            Dismiss
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="space-y-3 rounded-2xl border border-[#EFE7D6] bg-white p-4 sm:p-5">
        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#C9A227]/40 bg-[#FFFDF7] p-4" data-inbox-automation="gemini_crosscheck">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-sm font-semibold text-[#1E1E1E]">Gemini Context Cross-Check (3-Gate Guard)</p>
                    @if (! $geminiConfigured)
                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800">GEMINI_API_KEY not set</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-[#6B6459]">
                    Gate 1: short, clear queries auto-reply instantly. Gate 2: longer, multi-sentence, or active-order messages are cross-checked by Gemini in context. Gate 3: if manual check is needed, sends a polite wait message (max once/hour):
                </p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $geminiHoldBody }}</p>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-[#8C8474]">
                    <span>
                        Last check:
                        <strong class="text-[#1E1E1E]">
                            {{ ! empty($geminiStats['last_run_at']) ? \Illuminate\Support\Carbon::parse($geminiStats['last_run_at'])->diffForHumans() : 'Not triggered yet' }}
                        </strong>
                    </span>
                    <span>Approved: <strong class="text-emerald-700">{{ $geminiStats['approved'] ?? 0 }}</strong></span>
                    <span>Rejected: <strong class="text-amber-700">{{ $geminiStats['rejected'] ?? 0 }}</strong></span>
                    <span>Held: <strong class="text-[#1E1E1E]">{{ $geminiStats['held'] ?? 0 }}</strong></span>
                    @if (($geminiStats['errors'] ?? 0) > 0)
                        <span>Errors: <strong class="text-rose-600">{{ $geminiStats['errors'] }}</strong></span>
                    @endif
                </div>
                @if (! empty($geminiStats['recent']))
                    <details class="mt-3 rounded-xl border border-[#EFE7D6] bg-white">
                        <summary class="cursor-pointer select-none px-3 py-2 text-xs font-semibold text-[#6B6459] hover:text-[#1E1E1E]">
                            Recent checks ({{ count($geminiStats['recent']) }})
                        </summary>
                        <div class="max-h-80 divide-y divide-[#F4EFE6] overflow-y-auto border-t border-[#EFE7D6] px-3">
                            @foreach ($geminiStats['recent'] as $entry)
                                @php
                                    $v = (string) ($entry['verdict'] ?? 'rejected');
                                    $badgeClass = match ($v) {
                                        'approved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'held' => 'bg-sky-50 text-sky-700 border-sky-200',
                                        'error' => 'bg-rose-50 text-rose-700 border-rose-200',
                                        default => 'bg-amber-50 text-amber-700 border-amber-200',
                                    };
                                @endphp
                                <div class="space-y-1 py-2.5 text-xs">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="rounded-full border px-2 py-0.5 text-[10px] font-semibold uppercase {{ $badgeClass }}">{{ $v }}</span>
                                            <span class="font-medium text-[#1E1E1E]">{{ $entry['automation'] ?? '' }}</span>
                                            @if (! empty($entry['at']))
                                                <span class="text-[11px] text-[#8C8474]">{{ \Illuminate\Support\Carbon::parse($entry['at'])->timezone('Asia/Dhaka')->format('d M, h:i A') }}</span>
                                            @endif
                                        </div>
                                        @if (! empty($entry['conversation_id']))
                                            <a href="{{ route('admin.inbox', ['conversation' => $entry['conversation_id']]) }}" wire:navigate class="font-semibold text-[#C9A227] hover:underline">
                                                {{ $entry['customer'] ?: ('#'.$entry['conversation_id']) }} →
                                            </a>
                                        @endif
                                    </div>
                                    <p class="text-[#1E1E1E]"><span class="text-[#8C8474]">Msg:</span> {{ $entry['message'] ?? '' }}</p>
                                    <p class="text-[#6B6459]"><span class="text-[#8C8474]">Proposed:</span> {{ $entry['proposed'] ?? '' }}</p>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            </div>
            <x-admin.switch :on="$geminiCrosscheck" wire:click="toggleGeminiCrosscheck" aria-label="Gemini Context Cross-Check" />
        </div>

        <div class="rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="payment_number">
            <p class="text-sm font-semibold text-[#1E1E1E]">Advance Payment Number (bKash / Nagad)</p>
            <p class="mt-1 text-xs text-[#6B6459]">Auto-sent when a customer asks for your bKash/Nagad number. Leave blank to disable.</p>
            <form wire:submit="savePaymentNumberBody" class="mt-2 space-y-2">
                <textarea
                    wire:model="paymentNumberBody"
                    rows="2"
                    placeholder="e.g. বিকাশ/নগদ পার্সোনাল: 01XXXXXXXXX (সেন্ড মানি করে লাস্ট ৪ ডিজিট জানাবেন প্লিজ)।"
                    class="w-full rounded-lg border border-[#E0D6C2] bg-white px-3 py-2 text-sm text-[#1E1E1E] focus:border-[#C9A227] focus:outline-none"
                ></textarea>
                <div class="flex justify-end">
                    <button type="submit" class="rounded-full bg-[#1E1E1E] px-4 py-1.5 text-xs font-semibold text-white hover:bg-[#333]">
                        Save Payment Reply
                    </button>
                </div>
            </form>
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="photo_request">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Ask for a product photo</p>
                <p class="mt-1 text-sm text-[#6B6459]">When they ask for a price and have not sent a product image.</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $photoRequestBody }}</p>
            </div>
            <x-admin.switch :on="$photoRequest" wire:click="togglePhotoRequest" aria-label="Ask for a product photo" />
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="priced_image">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Send priced image</p>
                <p class="mt-1 text-sm text-[#6B6459]">When they asked for a price and a product photo matches {{ number_format($matchMinPercent, 0) }}% or higher, send P.img automatically.</p>
            </div>
            <x-admin.switch :on="$pricedImage" wire:click="togglePricedImage" aria-label="Send priced image" />
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="low_match_wait">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Ask for a moment on a weak match</p>
                <p class="mt-1 text-sm text-[#6B6459]">When they asked for a price and the photo match is below {{ number_format($matchMinPercent, 0) }}%.</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $lowMatchWaitBody }}</p>
            </div>
            <x-admin.switch :on="$lowMatchWait" wire:click="toggleLowMatchWait" aria-label="Ask for a moment on a weak match" />
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="hi_reply">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Reply Hi apu</p>
                <p class="mt-1 text-sm text-[#6B6459]">When a message is tagged against the “Hi” saved reply, or they just say hi.</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $hiReplyBody }}</p>
            </div>
            <x-admin.switch :on="$hiReply" wire:click="toggleHiReply" aria-label="Reply Hi apu" />
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="color_guarantee">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Match {{ $colorGuaranteeLabel }}</p>
                <p class="mt-1 text-sm text-[#6B6459]">Send the “{{ $colorGuaranteeLabel }}” saved reply only when a product in the current session is in “{{ $colorGuaranteeCategory }}”.</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $colorGuaranteeBody }}</p>
            </div>
            <x-admin.switch :on="$colorGuarantee" wire:click="toggleColorGuarantee" aria-label="Match color guarantee" />
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="delivery_charge">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Match {{ $deliveryChargeLabel }}</p>
                <p class="mt-1 text-sm text-[#6B6459]">The ৮০৳ named-area line is only used when that place is a known Dhaka-city thana (মিরপুর, মোহাম্মদপুর, …). Saying ঢাকা next to somewhere else (তবলছড়ি, Savar) still gets ১২০৳ with that name. ঢাকা শহর with no thana stays the general city line. “কবে পাব” first asks the delivery area, then names weekdays (Dhaka city +3/+4, outside +4/+5).</p>
                <p class="mt-2 whitespace-pre-line rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $deliveryChargeBody }}</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $deliveryChargeDhakaNamedExample }}</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $deliveryChargeNamedExample }}</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $deliveryChargeKobeAskBody }}</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $deliveryChargeKobeDhakaExample }}</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $deliveryChargeKobeOutsideExample }}</p>
            </div>
            <x-admin.switch :on="$deliveryCharge" wire:click="toggleDeliveryCharge" aria-label="Match delivery charge" />
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="location">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Match {{ $locationLabel }}</p>
                <p class="mt-1 text-sm text-[#6B6459]">When they ask for the showroom, office, warehouse, or shop location. Customer delivery addresses do not send this.</p>
                <p class="mt-2 whitespace-pre-line rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $locationBody }}</p>
            </div>
            <x-admin.switch :on="$location" wire:click="toggleLocation" aria-label="Match location" />
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="advance">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Match {{ $advanceLabel }}</p>
                <p class="mt-1 text-sm text-[#6B6459]">Prepaid delivery charge for listed hill-tract areas. Named listed area gets ১২০৳ advance; unnamed asks the location; other areas get the list; pressing for full COD after a listed area gets the refusal.</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $advanceListedExample }}</p>
                <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $advanceAskBody }}</p>
                <p class="mt-2 whitespace-pre-line rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $advanceUnlistedBody }}</p>
                <p class="mt-2 whitespace-pre-line rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $advanceCodExample }}</p>
            </div>
            <x-admin.switch :on="$advance" wire:click="toggleAdvance" aria-label="Match advance" />
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="price_negotiate">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Reply when they negotiate the price</p>
                <p class="mt-1 text-sm text-[#6B6459]">First ask in the session gets the fixed-price reply. A second push gets the no-discount reply. Further pushes keep repeating দুঃখিত আপু। Also fires when the Price Fixed saved reply is matched.</p>
                <div class="mt-2 space-y-2">
                    @foreach ($priceNegotiateBodies as $body)
                        <p class="whitespace-pre-line rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $body }}</p>
                    @endforeach
                </div>
            </div>
            <x-admin.switch :on="$priceNegotiate" wire:click="togglePriceNegotiate" aria-label="Reply when they negotiate the price" />
        </div>

        <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E7DFCF] bg-[#FAF6EF]/60 p-4" data-inbox-automation="order_process">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-[#1E1E1E]">Match {{ $orderProcessLabel }}</p>
                <p class="mt-1 text-sm text-[#6B6459]">When they want to place an order, or the “{{ $orderProcessLabel }}” saved reply is matched. Sends that chip’s body once per session. If they also ask delivery time or advance — or name an area — those replies go out with it. If those answers would clash, this fallback is sent instead:</p>
                @if ($orderProcessBody)
                    <p class="mt-2 whitespace-pre-line rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $orderProcessBody }}</p>
                @else
                    <p class="mt-2 rounded-lg bg-white px-3 py-2 text-sm text-[#6B6459]">Save an “{{ $orderProcessLabel }}” quick reply to enable this.</p>
                @endif
                <p class="mt-2 whitespace-pre-line rounded-lg bg-white px-3 py-2 text-sm text-[#1E1E1E]">{{ $orderProcessFallbackBody }}</p>
            </div>
            <x-admin.switch :on="$orderProcess" wire:click="toggleOrderProcess" aria-label="Match order process" />
        </div>
    </div>
</div>
