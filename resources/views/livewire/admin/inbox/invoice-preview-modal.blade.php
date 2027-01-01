<div>
@if ($previewUrl)
    <div x-data="{ open: true }" wire:key="customer-invoice-preview-teleport-{{ $orderId }}">
        @teleport('body')
            <div
                x-show="open"
                data-inbox-customer-invoice-preview
                wire:key="customer-invoice-preview-modal-{{ $orderId }}"
                @click.self="open = false"
                @keydown.escape.window="if (open) { open = false; $wire.close(); }"
                wire:click.self="close"
                class="fixed inset-0 flex items-end justify-center overflow-y-auto overscroll-contain bg-black/50 p-0 sm:items-center sm:p-4"
                style="z-index: 100000;"
                role="dialog"
                aria-modal="true"
                aria-labelledby="inbox-customer-invoice-title"
            >
                <div
                    class="relative flex w-full max-w-3xl flex-col overflow-hidden rounded-t-2xl border border-[#E7DFCF] bg-white shadow-2xl sm:rounded-2xl"
                    style="max-height: calc(100vh - 1rem); max-height: calc(100dvh - 1rem); max-height: calc(100svh - 1rem); min-height: 0;"
                    @click.stop
                >
                    <div class="flex shrink-0 items-start justify-between gap-3 border-b border-[#E7DFCF] px-4 py-3">
                        <div class="min-w-0">
                            <h3 id="inbox-customer-invoice-title" class="text-base font-semibold text-[#1E1E1E]">Customer invoice</h3>
                            <p class="mt-0.5 text-xs text-[#8C8474]">Detailed invoice for order {{ $orderNumber }}.</p>
                        </div>
                        <button type="button" @click="open = false" wire:click="close" class="text-2xl leading-none text-[#8C8474] hover:text-[#1E1E1E]" aria-label="Close">&times;</button>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto bg-[#EDE8DC] p-3" style="-webkit-overflow-scrolling: touch;">
                        <img
                            data-inbox-customer-invoice-image
                            src="{{ $previewUrl }}"
                            alt="Customer invoice {{ $orderNumber }}"
                            class="mx-auto block w-full max-w-2xl rounded-lg border border-[#E7DFCF] bg-white shadow-sm"
                        >
                    </div>
                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-[#E7DFCF] px-4 py-3">
                        <button type="button" @click="open = false" wire:click="close" class="rounded-full border border-[#E0D6C2] px-4 py-2 text-sm font-semibold text-[#6B6459]">Cancel</button>
                        <button type="button"
                            wire:click="send"
                            wire:loading.attr="disabled"
                            wire:target="send"
                            class="rounded-full bg-[#C9A227] px-4 py-2 text-sm font-semibold text-white hover:bg-[#b89220] disabled:opacity-60">
                            <span wire:loading.remove wire:target="send">Send</span>
                            <span wire:loading wire:target="send">Sending…</span>
                        </button>
                    </div>
                </div>
            </div>
        @endteleport
    </div>
@endif
</div>
