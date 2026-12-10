<div>
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#1E1E1E]">Social Posts</h1>
            <p class="mt-0.5 text-xs sm:text-sm text-[#8C8474]">View, edit, delete, and republish posts across platforms.</p>
        </div>
        <a href="{{ route('admin.products') }}" wire:navigate
            class="rounded-full bg-[#C9A227] px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-[#b8931f]">
            + Create from Products
        </a>
    </div>

    @if ($message)
        <div @class([
            'mb-4 rounded-xl border px-4 py-2.5 text-sm font-medium',
            'border-rose-200 bg-rose-50 text-rose-800' => $messageIsError,
            'border-emerald-200 bg-emerald-50 text-emerald-800' => ! $messageIsError,
        ])>
            {{ $message }}
        </div>
    @endif

    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <input type="search"
            wire:model.live.debounce.300ms="search"
            placeholder="Search by text or post ID…"
            class="w-full sm:max-w-md rounded-xl border border-[#E0D6C2] bg-white px-4 py-2.5 text-sm focus:border-[#C9A227] focus:outline-none focus:ring-1 focus:ring-[#C9A227]"
            aria-label="Search social posts">

        <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-[#6B6459]">
            <span class="font-medium text-[#8C8474]">Tap any platform icon to post or repost</span>
        </div>
    </div>

    {{-- Mobile-first cards --}}
    <div class="space-y-3 sm:hidden">
        @forelse ($posts as $post)
            @php
                $channelStatuses = $post->publications
                    ->sortByDesc('id')
                    ->unique('channel')
                    ->pluck('status', 'channel');
            @endphp
            <div wire:key="social-post-card-{{ $post->id }}" class="rounded-xl border border-[#EFE7D6] bg-white p-3.5">
                <div class="flex items-start gap-3">
                    <div class="shrink-0">
                        @if ($thumb = \App\Support\StorefrontAssets::url($post->thumbnail_path ?: $post->collage_path))
                            <img src="{{ $thumb }}" alt="" class="h-16 w-16 rounded-lg object-cover border border-[#E7DFCF] bg-[#FAF6EF]">
                        @else
                            <div class="flex h-16 w-16 items-center justify-center rounded-lg border border-[#E7DFCF] bg-[#FAF6EF] text-[#C9A227]">&#9670;</div>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-medium text-[#1E1E1E] line-clamp-2">
                            {{ \Illuminate\Support\Str::limit((string) $post->body, 110) }}
                        </div>
                        <div class="mt-1 text-[11px] text-[#8C8474]">
                            #{{ $post->id }} · {{ ucfirst((string) $post->layout) }} · {{ $post->products_count }} {{ $post->products_count === 1 ? 'product' : 'products' }} · {{ $post->created_at?->diffForHumans() }}
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            @foreach (\App\Models\SocialPostPublication::CHANNEL_LABELS as $channelKey => $channelLabel)
                                @php $chStatus = $channelStatuses[$channelKey] ?? null; @endphp
                                <button type="button"
                                    wire:click="republishToChannel({{ $post->id }}, '{{ $channelKey }}')"
                                    wire:confirm="Post to {{ $channelLabel }} again?"
                                    wire:loading.attr="disabled"
                                    @class([
                                        'inline-flex h-7 w-7 items-center justify-center rounded-full border transition',
                                        'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' => $chStatus === \App\Models\SocialPostPublication::STATUS_SUCCESS,
                                        'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100' => $chStatus === \App\Models\SocialPostPublication::STATUS_FAILED,
                                        'border-[#E7DFCF] bg-[#FAF6EF] text-[#8C8474] hover:border-[#C9A227] hover:text-[#1E1E1E]' => $chStatus === null || $chStatus === \App\Models\SocialPostPublication::STATUS_PENDING,
                                    ])
                                    title="{{ $channelLabel }} ({{ $chStatus ?? 'not posted' }}) — click to post"
                                    aria-label="Post to {{ $channelLabel }}">
                                    @if ($channelKey === \App\Models\SocialPostPublication::CHANNEL_FACEBOOK)
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13.5 22v-8.2h2.8l.4-3.2h-3.2V8.5c0-.9.3-1.6 1.6-1.6h1.7V4c-.3 0-1.3-.1-2.5-.1-2.5 0-4.1 1.5-4.1 4.2v2.4H7.5v3.2h2.7V22h3.3z" /></svg>
                                    @elseif ($channelKey === \App\Models\SocialPostPublication::CHANNEL_INSTAGRAM)
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7.8 2h8.4C19.4 2 22 4.6 22 7.8v8.4a5.8 5.8 0 0 1-5.8 5.8H7.8C4.6 22 2 19.4 2 16.2V7.8A5.8 5.8 0 0 1 7.8 2m-.2 2A3.6 3.6 0 0 0 4 7.6v8.8C4 18.39 5.61 20 7.6 20h8.8a3.6 3.6 0 0 0 3.6-3.6V7.6C20 5.61 18.39 4 16.4 4H7.6m9.65 1.5a1.25 1.25 0 0 1 1.25 1.25A1.25 1.25 0 0 1 17.25 8 1.25 1.25 0 0 1 16 6.75a1.25 1.25 0 0 1 1.25-1.25M12 7a5 5 0 0 1 5 5 5 5 0 0 1-5 5 5 5 0 0 1-5-5 5 5 0 0 1 5-5m0 2a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3z" /></svg>
                                    @elseif ($channelKey === \App\Models\SocialPostPublication::CHANNEL_PINTEREST)
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.5 2 2 6.5 2 12c0 4.2 2.6 7.8 6.4 9.3-.1-.8-.2-2 0-2.9l1.4-5.9s-.4-.7-.4-1.8c0-1.7 1-2.9 2.2-2.9 1 0 1.5.8 1.5 1.7 0 1-.7 2.6-1 4-.3 1.2.6 2.2 1.8 2.2 2.1 0 3.8-2.2 3.8-5.5 0-2.9-2.1-4.9-5-4.9-3.4 0-5.4 2.6-5.4 5.2 0 1 .4 2.1.9 2.7.1.1.1.2.1.3l-.3 1.4c-.1.2-.2.3-.4.2-1.5-.7-2.4-2.9-2.4-4.6 0-3.8 2.7-7.2 7.9-7.2 4.1 0 7.4 3 7.4 6.9 0 4.1-2.6 7.5-6.2 7.5-1.2 0-2.4-.6-2.8-1.4l-.8 2.9c-.3 1.1-1 2.4-1.5 3.2 1.1.3 2.3.5 3.6.5 5.5 0 10-4.5 10-10S17.5 2 12 2z" /></svg>
                                    @elseif ($channelKey === \App\Models\SocialPostPublication::CHANNEL_THREADS)
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.186 24h-.007c-3.581-.024-6.334-1.205-8.184-3.509C2.35 18.44 1.5 15.586 1.472 12.01v-.017c.03-3.579.879-6.43 2.525-8.482C5.845 1.205 8.6.024 12.18 0h.014c2.746.02 5.043.725 6.826 2.098 1.677 1.29 2.858 3.13 3.509 5.467l-2.04.569c-1.104-3.96-3.898-5.984-8.304-6.015-2.91.022-5.11.936-6.54 2.717C4.307 6.504 3.616 8.914 3.589 12c.027 3.086.718 5.496 2.057 7.164 1.43 1.783 3.631 2.698 6.54 2.717 2.623-.02 4.358-.631 5.8-2.045 1.647-1.613 1.618-3.593 1.09-4.798-.31-.71-.873-1.3-1.634-1.75-.192 1.352-.622 2.446-1.284 3.272-.886 1.102-2.14 1.704-3.73 1.79-1.202.065-2.361-.218-3.259-.801-1.063-.689-1.685-1.74-1.752-2.964-.065-1.19.408-2.285 1.33-3.082.88-.76 2.119-1.207 3.583-1.291a13.853 13.853 0 0 1 3.02.142c-.126-.742-.375-1.332-.75-1.757-.513-.586-1.308-.883-2.359-.89h-.029c-.844 0-1.992.232-2.721 1.32l-1.757-1.18c.98-1.454 2.568-2.256 4.478-2.256h.044c3.194.02 5.097 1.975 5.287 5.388.108.046.216.094.321.142 1.49.7 2.58 1.761 3.154 3.07.797 1.82.871 4.79-1.548 7.158-1.85 1.81-4.094 2.628-7.277 2.65zm1.003-11.69c-.242 0-.487.007-.739.021-1.836.103-2.98.946-2.916 2.143.067 1.256 1.452 1.839 2.784 1.767 1.224-.065 2.818-.543 3.086-3.71a10.5 10.5 0 0 0-2.215-.221z" /></svg>
                                    @elseif ($channelKey === \App\Models\SocialPostPublication::CHANNEL_TELEGRAM)
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M9.78 18.65l.28-4.23 7.68-6.92c.34-.31-.07-.46-.52-.19L7.74 13.3 3.64 12c-.88-.25-.89-.86.2-1.3l15.97-6.16c.73-.33 1.43.18 1.15 1.3l-2.72 12.81c-.19.91-.74 1.13-1.5.71L12.6 16.3l-1.99 1.93c-.23.23-.42.42-.83.42z" /></svg>
                                    @else
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.5 12 3.5 12 3.5s-7.5 0-9.4.6A3 3 0 0 0 .5 6.2 31.4 31.4 0 0 0 0 12a31.4 31.4 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.1c1.9.6 9.4.6 9.4.6s7.5 0 9.4-.6a3 3 0 0 0 2.1-2.1A31.4 31.4 0 0 0 24 12a31.4 31.4 0 0 0-.5-5.8zM9.6 15.6V8.4l6.3 3.6-6.3 3.6z" /></svg>
                                    @endif
                                </button>
                            @endforeach
                            <button type="button"
                                wire:click="toggleShowOnHomepage({{ $post->id }})"
                                class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $post->show_on_homepage ? 'bg-emerald-50 text-emerald-700' : 'bg-[#FAF6EF] text-[#8C8474]' }}">
                                {{ $post->show_on_homepage ? 'On homepage' : 'Hidden' }}
                            </button>
                        </div>
                    </div>
                </div>

                <div class="mt-3 flex items-center justify-between gap-2 border-t border-[#F0EBE0] pt-2.5 text-xs font-medium">
                    <div class="flex items-center gap-3">
                        <a href="{{ route('admin.social-posts.show', $post) }}" wire:navigate class="text-[#C9A227] hover:underline">View</a>
                        <a href="{{ route('admin.social-posts.edit', $post) }}" wire:navigate class="text-[#C9A227] hover:underline">Edit</a>
                        <a href="{{ route('social-post.show', $post) }}" target="_blank" rel="noopener" class="text-[#6B6459] hover:underline">Site</a>
                    </div>
                    <button type="button"
                        wire:click="delete({{ $post->id }})"
                        wire:confirm="Delete this social post? This cannot be undone."
                        class="text-rose-600 hover:underline">Delete</button>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-[#EFE7D6] bg-white p-8 text-center text-sm text-[#8C8474]">
                No social posts yet. Select products and use Make Post.
            </div>
        @endforelse
    </div>

    {{-- Desktop table --}}
    <div class="hidden sm:block rounded-xl border border-[#EFE7D6] bg-white overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-[#FAF6EF] text-left text-xs text-[#6B6459]">
                    <tr>
                        <th class="px-4 py-3 font-medium w-24"></th>
                        <th class="px-4 py-3 font-medium">Post</th>
                        <th class="px-4 py-3 font-medium">Channels</th>
                        <th class="px-4 py-3 font-medium">Homepage</th>
                        <th class="px-4 py-3 font-medium">Products</th>
                        <th class="px-4 py-3 font-medium"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E7DFCF]">
                    @forelse ($posts as $post)
                        @php
                            $channelStatuses = $post->publications
                                ->sortByDesc('id')
                                ->unique('channel')
                                ->pluck('status', 'channel');
                        @endphp
                        <tr class="hover:bg-[#FAF6EF]/60" wire:key="social-post-{{ $post->id }}">
                            <td class="px-4 py-3">
                                @if ($thumb = \App\Support\StorefrontAssets::url($post->thumbnail_path ?: $post->collage_path))
                                    <img src="{{ $thumb }}" alt="" class="h-14 w-14 rounded object-cover border border-[#E7DFCF] bg-[#FAF6EF]">
                                @else
                                    <div class="flex h-14 w-14 items-center justify-center rounded border border-[#E7DFCF] bg-[#FAF6EF] text-[#C9A227]">&#9670;</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 min-w-[14rem]">
                                <div class="font-medium line-clamp-2">{{ \Illuminate\Support\Str::limit((string) $post->body, 110) }}</div>
                                <div class="mt-1 text-[11px] text-[#8C8474]">
                                    #{{ $post->id }}
                                    · {{ ucfirst((string) $post->layout) }}
                                    · {{ $post->created_at?->diffForHumans() }}
                                </div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @foreach (\App\Models\SocialPostPublication::CHANNEL_LABELS as $channelKey => $channelLabel)
                                        @php $chStatus = $channelStatuses[$channelKey] ?? null; @endphp
                                        <button type="button"
                                            wire:click="republishToChannel({{ $post->id }}, '{{ $channelKey }}')"
                                            wire:confirm="Post to {{ $channelLabel }} again?"
                                            wire:loading.attr="disabled"
                                            @class([
                                                'inline-flex h-8 w-8 items-center justify-center rounded-full border transition',
                                                'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' => $chStatus === \App\Models\SocialPostPublication::STATUS_SUCCESS,
                                                'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100' => $chStatus === \App\Models\SocialPostPublication::STATUS_FAILED,
                                                'border-[#E7DFCF] bg-[#FAF6EF] text-[#8C8474] hover:border-[#C9A227] hover:text-[#1E1E1E]' => $chStatus === null || $chStatus === \App\Models\SocialPostPublication::STATUS_PENDING,
                                            ])
                                            title="{{ $channelLabel }} ({{ $chStatus ?? 'not posted' }}) — click to post"
                                            aria-label="Post to {{ $channelLabel }}">
                                            @if ($channelKey === \App\Models\SocialPostPublication::CHANNEL_FACEBOOK)
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13.5 22v-8.2h2.8l.4-3.2h-3.2V8.5c0-.9.3-1.6 1.6-1.6h1.7V4c-.3 0-1.3-.1-2.5-.1-2.5 0-4.1 1.5-4.1 4.2v2.4H7.5v3.2h2.7V22h3.3z" /></svg>
                                            @elseif ($channelKey === \App\Models\SocialPostPublication::CHANNEL_INSTAGRAM)
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7.8 2h8.4C19.4 2 22 4.6 22 7.8v8.4a5.8 5.8 0 0 1-5.8 5.8H7.8C4.6 22 2 19.4 2 16.2V7.8A5.8 5.8 0 0 1 7.8 2m-.2 2A3.6 3.6 0 0 0 4 7.6v8.8C4 18.39 5.61 20 7.6 20h8.8a3.6 3.6 0 0 0 3.6-3.6V7.6C20 5.61 18.39 4 16.4 4H7.6m9.65 1.5a1.25 1.25 0 0 1 1.25 1.25A1.25 1.25 0 0 1 17.25 8 1.25 1.25 0 0 1 16 6.75a1.25 1.25 0 0 1 1.25-1.25M12 7a5 5 0 0 1 5 5 5 5 0 0 1-5 5 5 5 0 0 1-5-5 5 5 0 0 1 5-5m0 2a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3z" /></svg>
                                            @elseif ($channelKey === \App\Models\SocialPostPublication::CHANNEL_PINTEREST)
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.5 2 2 6.5 2 12c0 4.2 2.6 7.8 6.4 9.3-.1-.8-.2-2 0-2.9l1.4-5.9s-.4-.7-.4-1.8c0-1.7 1-2.9 2.2-2.9 1 0 1.5.8 1.5 1.7 0 1-.7 2.6-1 4-.3 1.2.6 2.2 1.8 2.2 2.1 0 3.8-2.2 3.8-5.5 0-2.9-2.1-4.9-5-4.9-3.4 0-5.4 2.6-5.4 5.2 0 1 .4 2.1.9 2.7.1.1.1.2.1.3l-.3 1.4c-.1.2-.2.3-.4.2-1.5-.7-2.4-2.9-2.4-4.6 0-3.8 2.7-7.2 7.9-7.2 4.1 0 7.4 3 7.4 6.9 0 4.1-2.6 7.5-6.2 7.5-1.2 0-2.4-.6-2.8-1.4l-.8 2.9c-.3 1.1-1 2.4-1.5 3.2 1.1.3 2.3.5 3.6.5 5.5 0 10-4.5 10-10S17.5 2 12 2z" /></svg>
                                            @elseif ($channelKey === \App\Models\SocialPostPublication::CHANNEL_THREADS)
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.186 24h-.007c-3.581-.024-6.334-1.205-8.184-3.509C2.35 18.44 1.5 15.586 1.472 12.01v-.017c.03-3.579.879-6.43 2.525-8.482C5.845 1.205 8.6.024 12.18 0h.014c2.746.02 5.043.725 6.826 2.098 1.677 1.29 2.858 3.13 3.509 5.467l-2.04.569c-1.104-3.96-3.898-5.984-8.304-6.015-2.91.022-5.11.936-6.54 2.717C4.307 6.504 3.616 8.914 3.589 12c.027 3.086.718 5.496 2.057 7.164 1.43 1.783 3.631 2.698 6.54 2.717 2.623-.02 4.358-.631 5.8-2.045 1.647-1.613 1.618-3.593 1.09-4.798-.31-.71-.873-1.3-1.634-1.75-.192 1.352-.622 2.446-1.284 3.272-.886 1.102-2.14 1.704-3.73 1.79-1.202.065-2.361-.218-3.259-.801-1.063-.689-1.685-1.74-1.752-2.964-.065-1.19.408-2.285 1.33-3.082.88-.76 2.119-1.207 3.583-1.291a13.853 13.853 0 0 1 3.02.142c-.126-.742-.375-1.332-.75-1.757-.513-.586-1.308-.883-2.359-.89h-.029c-.844 0-1.992.232-2.721 1.32l-1.757-1.18c.98-1.454 2.568-2.256 4.478-2.256h.044c3.194.02 5.097 1.975 5.287 5.388.108.046.216.094.321.142 1.49.7 2.58 1.761 3.154 3.07.797 1.82.871 4.79-1.548 7.158-1.85 1.81-4.094 2.628-7.277 2.65zm1.003-11.69c-.242 0-.487.007-.739.021-1.836.103-2.98.946-2.916 2.143.067 1.256 1.452 1.839 2.784 1.767 1.224-.065 2.818-.543 3.086-3.71a10.5 10.5 0 0 0-2.215-.221z" /></svg>
                                            @elseif ($channelKey === \App\Models\SocialPostPublication::CHANNEL_TELEGRAM)
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M9.78 18.65l.28-4.23 7.68-6.92c.34-.31-.07-.46-.52-.19L7.74 13.3 3.64 12c-.88-.25-.89-.86.2-1.3l15.97-6.16c.73-.33 1.43.18 1.15 1.3l-2.72 12.81c-.19.91-.74 1.13-1.5.71L12.6 16.3l-1.99 1.93c-.23.23-.42.42-.83.42z" /></svg>
                                            @else
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.5 12 3.5 12 3.5s-7.5 0-9.4.6A3 3 0 0 0 .5 6.2 31.4 31.4 0 0 0 0 12a31.4 31.4 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.1c1.9.6 9.4.6 9.4.6s7.5 0 9.4-.6a3 3 0 0 0 2.1-2.1A31.4 31.4 0 0 0 24 12a31.4 31.4 0 0 0-.5-5.8zM9.6 15.6V8.4l6.3 3.6-6.3 3.6z" /></svg>
                                            @endif
                                        </button>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <button type="button"
                                    wire:click="toggleShowOnHomepage({{ $post->id }})"
                                    class="text-xs rounded-full px-2.5 py-1 {{ $post->show_on_homepage ? 'bg-emerald-50 text-emerald-700' : 'bg-[#FAF6EF] text-[#8C8474]' }}">
                                    {{ $post->show_on_homepage ? 'On homepage' : 'Hidden' }}
                                </button>
                            </td>
                            <td class="px-4 py-3 tabular-nums text-[#6B6459]">{{ $post->products_count }}</td>
                            <td class="px-4 py-3 text-right space-x-3 whitespace-nowrap">
                                <a href="{{ route('admin.social-posts.show', $post) }}" wire:navigate class="text-[#C9A227] hover:underline">View</a>
                                <a href="{{ route('admin.social-posts.edit', $post) }}" wire:navigate class="text-[#C9A227] hover:underline">Edit</a>
                                <a href="{{ route('social-post.show', $post) }}" target="_blank" rel="noopener" class="text-[#6B6459] hover:underline">Site</a>
                                <button type="button"
                                    wire:click="delete({{ $post->id }})"
                                    wire:confirm="Delete this social post? This cannot be undone."
                                    class="text-rose-600 hover:underline">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-[#8C8474]">
                                No social posts yet. Select products and use Make Post.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4">
        {{ $posts->links() }}
    </div>
</div>
