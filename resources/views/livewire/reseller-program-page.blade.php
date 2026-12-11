<x-storefront.shell>
<div class="mx-auto max-w-4xl px-4 py-8 sm:px-6 sm:py-12">
    {{-- Hero --}}
    <div class="rounded-2xl border border-[#EFE7D6] bg-gradient-to-br from-[#FAF6EF] to-white p-6 sm:p-10 text-center">
        <span class="inline-block rounded-full bg-[#C9A227]/15 px-3 py-1 text-xs font-semibold text-[#7A6114]">
            সুন্দরিতমা রিসেলার প্রোগ্রাম · Reseller Program
        </span>
        <h1 class="mt-3 font-serif text-3xl sm:text-4xl font-semibold text-[#1E1E1E]">
            জিরো ইনভেস্টমেন্টে নিজের জুয়েলারি ব্যবসা শুরু করুন
        </h1>
        <p class="mx-auto mt-3 max-w-2xl text-sm sm:text-base text-[#6B6459]">
            কোনো স্টক বা পুঁজি ছাড়াই সুন্দরিতমা-এর এক্সক্লুসিভ জুয়েলারি আপনার পেজ বা পরিচিতদের মাঝে বিক্রি করুন। ডেলিভারি ও প্যাকেজিং আমরাই করব, প্রতিটি সফল ডেলিভারিতে আপনার কমিশন সরাসরি ওয়ালেটে যুক্ত হবে।
        </p>
    </div>

    {{-- 3 Benefit Cards --}}
    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-5">
            <div class="text-lg font-bold text-[#C9A227]">০ টাকা পুঁজি</div>
            <h2 class="mt-1 text-sm font-semibold text-[#1E1E1E]">Zero Investment</h2>
            <p class="mt-1.5 text-xs text-[#6B6459]">প্রোডাক্ট কিনে স্টক করতে হবে না। আমাদের ক্যাটালগ থেকে ছবি ও বিবরণ নিয়ে পোস্ট করুন।</p>
        </div>
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-5">
            <div class="text-lg font-bold text-[#C9A227]">সরাসরি ডেলিভারি</div>
            <h2 class="mt-1 text-sm font-semibold text-[#1E1E1E]">We Pack &amp; Ship</h2>
            <p class="mt-1.5 text-xs text-[#6B6459]">রিসেলার পোর্টালে অর্ডার সাবমিট করলেই আমরা সারাদেশে কুরিয়ারে ডেলিভারি করে দেব।</p>
        </div>
        <div class="rounded-xl border border-[#EFE7D6] bg-white p-5">
            <div class="text-lg font-bold text-[#C9A227]">সহজ পেমেন্ট</div>
            <h2 class="mt-1 text-sm font-semibold text-[#1E1E1E]">bKash / Nagad Payout</h2>
            <p class="mt-1.5 text-xs text-[#6B6459]">প্রতিটি ডেলিভারড অর্ডারের কমিশন ওয়ালেটে জমা হবে এবং বিকাশ/নগদে তুলে নিতে পারবেন।</p>
        </div>
    </div>

    {{-- Application Form --}}
    <div class="mt-8 rounded-2xl border border-[#EFE7D6] bg-white p-6 sm:p-8">
        <h2 class="font-serif text-xl font-semibold text-[#1E1E1E]">রিসেলার হিসেবে আবেদন করুন</h2>
        <p class="mt-1 text-xs sm:text-sm text-[#8C8474]">নিচের তথ্যগুলো দিন, আমাদের টিম দ্রুত আপনার সাথে যোগাযোগ করে রিসেলার একাউন্ট অ্যাক্টিভ করে দেবে।</p>

        @if ($submitted)
            <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                <p class="font-semibold">ধন্যবাদ! আপনার রিসেলার আবেদনটি সফলভাবে জমা হয়েছে।</p>
                <p class="mt-1 text-xs">আমাদের টিম দ্রুত আপনার নাম্বারে যোগাযোগ করবে।</p>
            </div>
        @else
            <form wire:submit="submit" class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">আপনার নাম *</label>
                    <input type="text" wire:model="name" placeholder="Full name"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3.5 py-2.5 text-sm focus:border-[#C9A227] focus:outline-none">
                    @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">মোবাইল / WhatsApp নাম্বার *</label>
                    <input type="tel" wire:model="phone" placeholder="01XXXXXXXXX"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3.5 py-2.5 text-sm focus:border-[#C9A227] focus:outline-none">
                    @error('phone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">ফেসবুক পেজ / শপের নাম (যদি থাকে)</label>
                    <input type="text" wire:model="page_name" placeholder="Optional"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3.5 py-2.5 text-sm focus:border-[#C9A227] focus:outline-none">
                    @error('page_name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">শহর / জেলা</label>
                    <input type="text" wire:model="city" placeholder="e.g. Dhaka, Chattogram"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3.5 py-2.5 text-sm focus:border-[#C9A227] focus:outline-none">
                    @error('city') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-[#6B6459]">অতিরিক্ত তথ্য (ঐচ্ছিক)</label>
                    <textarea wire:model="note" rows="2" placeholder="Optional note"
                        class="w-full rounded-lg border border-[#E0D6C2] px-3.5 py-2 text-sm focus:border-[#C9A227] focus:outline-none"></textarea>
                    @error('note') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2 flex flex-wrap items-center gap-3">
                    <button type="submit"
                        class="rounded-full bg-[#C9A227] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#b8931f]">
                        আবেদন জমা দিন
                    </button>
                    <a href="{{ config('seo.whatsapp_url') }}" target="_blank" rel="noopener noreferrer"
                        class="rounded-full border border-[#E0D6C2] px-5 py-2.5 text-sm font-medium text-[#6B6459] hover:bg-[#FAF6EF]">
                        WhatsApp-এ কথা বলুন
                    </a>
                </div>
            </form>
        @endif
    </div>
</div>
</x-storefront.shell>
