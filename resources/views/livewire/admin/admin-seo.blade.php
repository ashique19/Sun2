<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-[#1E1E1E]">SEO Analysis</h1>
            <p class="mt-0.5 text-xs text-[#6B6459]">
                Auto-generated on-site SEO health audit &amp; live Google PageSpeed Insights.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.products') }}" wire:navigate
                class="inline-flex items-center gap-1.5 rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs font-medium text-[#1E1E1E] hover:border-[#8F7218] hover:text-[#7A6114]">
                AI Auto-fill SEO
            </a>
            <a href="{{ route('admin.sitemap') }}" wire:navigate
                class="inline-flex items-center gap-1.5 rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs font-medium text-[#1E1E1E] hover:border-[#8F7218] hover:text-[#7A6114]">
                Sitemap
            </a>
        </div>
    </div>

    {{-- Top Score & Coverage Cards --}}
    @php
        $score = $summary['score'];
        $scoreColor = $score >= 85 ? 'text-emerald-700' : ($score >= 65 ? 'text-amber-700' : 'text-red-700');
        $scoreBg = $score >= 85 ? 'bg-emerald-50 border-emerald-200' : ($score >= 65 ? 'bg-amber-50 border-amber-200' : 'bg-red-50 border-red-200');
    @endphp
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        <div class="col-span-2 rounded-xl border p-4 sm:col-span-1 {{ $scoreBg }}">
            <p class="text-[11px] font-medium uppercase tracking-wider text-[#6B6459]">SEO Score</p>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span class="text-3xl font-bold {{ $scoreColor }}">{{ $score }}</span>
                <span class="text-xs text-[#6B6459]">/ 100</span>
            </div>
            <p class="mt-1 text-xs font-medium {{ $scoreColor }}">{{ $summary['grade'] }}</p>
        </div>

        <div class="rounded-xl border border-[#E7DFCF] bg-white p-4">
            <p class="text-[11px] font-medium uppercase tracking-wider text-[#6B6459]">Meta Titles</p>
            <p class="mt-1 text-2xl font-semibold text-[#1E1E1E]">{{ $summary['title_coverage'] }}%</p>
            <p class="mt-1 text-[11px] text-[#6B6459]">{{ $summary['counts']['missing_title'] }} missing</p>
        </div>

        <div class="rounded-xl border border-[#E7DFCF] bg-white p-4">
            <p class="text-[11px] font-medium uppercase tracking-wider text-[#6B6459]">Meta Descriptions</p>
            <p class="mt-1 text-2xl font-semibold text-[#1E1E1E]">{{ $summary['description_coverage'] }}%</p>
            <p class="mt-1 text-[11px] text-[#6B6459]">{{ $summary['counts']['missing_description'] }} missing</p>
        </div>

        <div class="rounded-xl border border-[#E7DFCF] bg-white p-4">
            <p class="text-[11px] font-medium uppercase tracking-wider text-[#6B6459]">Image Alt Text</p>
            <p class="mt-1 text-2xl font-semibold text-[#1E1E1E]">{{ $summary['alt_coverage'] }}%</p>
            <p class="mt-1 text-[11px] text-[#6B6459]">{{ $summary['counts']['missing_alt'] }} missing</p>
        </div>

        <div class="rounded-xl border border-[#E7DFCF] bg-white p-4">
            <p class="text-[11px] font-medium uppercase tracking-wider text-[#6B6459]">Published Items</p>
            <p class="mt-1 text-2xl font-semibold text-[#1E1E1E]">{{ number_format($summary['published_products']) }}</p>
            <p class="mt-1 text-[11px] text-[#6B6459]">{{ $summary['active_categories'] }} active categories</p>
        </div>
    </div>

    {{-- Google PageSpeed Insights (Core Web Vitals) --}}
    <div class="rounded-xl border border-[#E7DFCF] bg-white p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-[#1E1E1E]">Google PageSpeed Insights (Live Check)</h2>
                <p class="text-xs text-[#6B6459]">Checks Performance, SEO, Accessibility, Best Practices &amp; Core Web Vitals directly via Google API.</p>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            <input type="url" wire:model="pageSpeedUrl" placeholder="https://sundoritoma.com"
                class="min-w-0 flex-1 rounded-lg border border-[#E0D6C2] bg-[#FAF6EF]/50 px-3 py-1.5 text-xs text-[#1E1E1E] focus:border-[#8F7218] focus:bg-white focus:outline-none">
            <button type="button" wire:click="runPageSpeed('mobile')" wire:loading.attr="disabled" wire:target="runPageSpeed"
                class="inline-flex items-center gap-1.5 rounded-lg bg-[#8F7218] px-3 py-1.5 text-xs font-medium text-white hover:bg-[#7A6114] disabled:opacity-50">
                <span wire:loading.remove wire:target="runPageSpeed('mobile')">Check Mobile</span>
                <span wire:loading wire:target="runPageSpeed('mobile')">Checking…</span>
            </button>
            <button type="button" wire:click="runPageSpeed('desktop')" wire:loading.attr="disabled" wire:target="runPageSpeed"
                class="inline-flex items-center gap-1.5 rounded-lg border border-[#E0D6C2] bg-white px-3 py-1.5 text-xs font-medium text-[#1E1E1E] hover:border-[#8F7218] hover:text-[#7A6114] disabled:opacity-50">
                <span wire:loading.remove wire:target="runPageSpeed('desktop')">Check Desktop</span>
                <span wire:loading wire:target="runPageSpeed('desktop')">Checking…</span>
            </button>
        </div>

        @if ($pageSpeedError)
            <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">{{ $pageSpeedError }}</p>
        @endif
        @if ($pageSpeedMessage)
            <p class="mt-2 rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-700">{{ $pageSpeedMessage }}</p>
        @endif

        @if (! empty($pageSpeed))
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach (['mobile', 'desktop'] as $strat)
                    @if (! empty($pageSpeed[$strat]))
                        @php $ps = $pageSpeed[$strat]; @endphp
                        <div class="rounded-lg border border-[#ECE4D4] bg-[#FAF6EF]/40 p-3">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold uppercase tracking-wider text-[#1E1E1E]">{{ $strat }}</span>
                                <span class="text-[11px] text-[#6B6459]">{{ $ps['checked_at'] ?? '' }}</span>
                            </div>
                            <p class="mt-0.5 truncate text-[11px] text-[#6B6459]">{{ $ps['url'] ?? '' }}</p>
                            <div class="mt-3 grid grid-cols-4 gap-2 text-center">
                                @foreach ([['Perf', $ps['performance'] ?? null], ['SEO', $ps['seo'] ?? null], ['A11y', $ps['accessibility'] ?? null], ['Best', $ps['best_practices'] ?? null]] as [$lbl, $val])
                                    @php
                                        $c = $val === null ? 'text-[#6B6459]' : ($val >= 90 ? 'text-emerald-700' : ($val >= 50 ? 'text-amber-700' : 'text-red-700'));
                                    @endphp
                                    <div class="rounded bg-white p-2 shadow-xs">
                                        <p class="text-[10px] uppercase text-[#6B6459]">{{ $lbl }}</p>
                                        <p class="mt-0.5 text-base font-bold {{ $c }}">{{ $val ?? '—' }}</p>
                                    </div>
                                @endforeach
                            </div>
                            <div class="mt-2 flex flex-wrap gap-3 text-[11px] text-[#5C564C]">
                                <span>LCP: <strong class="text-[#1E1E1E]">{{ $ps['lcp'] ?? '—' }}</strong></span>
                                <span>FCP: <strong class="text-[#1E1E1E]">{{ $ps['fcp'] ?? '—' }}</strong></span>
                                <span>CLS: <strong class="text-[#1E1E1E]">{{ $ps['cls'] ?? '—' }}</strong></span>
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
        @endif
    </div>

    {{-- Google Search Console (Last 28 Days) --}}
    <div class="rounded-xl border border-[#E7DFCF] bg-white p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-[#1E1E1E]">Google Search Console (Last 28 Days)</h2>
                <p class="text-xs text-[#6B6459]">
                    Real Google Search clicks, impressions, CTR, average position, top queries &amp; landing pages.
                </p>
            </div>
            @if ($gscConfigured)
                <button type="button" wire:click="syncSearchConsole" wire:loading.attr="disabled" wire:target="syncSearchConsole"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-[#8F7218] px-3 py-1.5 text-xs font-medium text-white hover:bg-[#7A6114] disabled:opacity-50">
                    <span wire:loading.remove wire:target="syncSearchConsole">Sync Now</span>
                    <span wire:loading wire:target="syncSearchConsole">Syncing…</span>
                </button>
            @endif
        </div>

        @if ($gscError)
            <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">{{ $gscError }}</p>
        @endif
        @if ($gscMessage)
            <p class="mt-2 rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-700">{{ $gscMessage }}</p>
        @endif

        @if (! $gscConfigured)
            <div class="mt-3 rounded-lg border border-dashed border-[#DFD5C2] bg-[#FAF6EF]/50 p-3 text-xs text-[#5C564C]">
                <p class="font-medium text-[#1E1E1E]">Connect Google Search Console (3-minute setup):</p>
                <ol class="mt-1.5 list-decimal space-y-1 pl-4">
                    <li>Create a Google Cloud Service Account with the <strong>Google Search Console API</strong> enabled and download its JSON key.</li>
                    <li>Upload the JSON file to <code class="rounded bg-white px-1 py-0.5 text-[11px]">storage/app/google-search-console.json</code> and set <code class="rounded bg-white px-1 py-0.5 text-[11px]">GOOGLE_SEARCH_CONSOLE_SITE_URL=sc-domain:sundoritoma.com</code> in <code class="rounded bg-white px-1 py-0.5 text-[11px]">.env</code>.</li>
                    <li>In Google Search Console → Settings → Users and permissions, add the service account email as a <strong>Restricted (Read-only)</strong> user.</li>
                </ol>
            </div>
        @elseif ($gscData)
            <div class="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                <div class="rounded-lg border border-[#ECE4D4] bg-[#FAF6EF]/40 p-3">
                    <p class="text-[10px] uppercase tracking-wider text-[#6B6459]">Clicks</p>
                    <p class="mt-0.5 text-xl font-bold text-[#1E1E1E]">{{ number_format($gscData['totals']['clicks'] ?? 0) }}</p>
                </div>
                <div class="rounded-lg border border-[#ECE4D4] bg-[#FAF6EF]/40 p-3">
                    <p class="text-[10px] uppercase tracking-wider text-[#6B6459]">Impressions</p>
                    <p class="mt-0.5 text-xl font-bold text-[#1E1E1E]">{{ number_format($gscData['totals']['impressions'] ?? 0) }}</p>
                </div>
                <div class="rounded-lg border border-[#ECE4D4] bg-[#FAF6EF]/40 p-3">
                    <p class="text-[10px] uppercase tracking-wider text-[#6B6459]">Avg CTR</p>
                    <p class="mt-0.5 text-xl font-bold text-[#1E1E1E]">{{ $gscData['totals']['ctr'] ?? 0 }}%</p>
                </div>
                <div class="rounded-lg border border-[#ECE4D4] bg-[#FAF6EF]/40 p-3">
                    <p class="text-[10px] uppercase tracking-wider text-[#6B6459]">Avg Position</p>
                    <p class="mt-0.5 text-xl font-bold text-[#1E1E1E]">{{ $gscData['totals']['position'] ?? 0 }}</p>
                </div>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-[#6B6459]">Top Search Queries</h3>
                    <div class="mt-2 divide-y divide-[#ECE4D4] text-xs">
                        @forelse ($gscData['queries'] ?? [] as $row)
                            <div class="flex items-center justify-between gap-2 py-1.5">
                                <span class="min-w-0 truncate text-[#1E1E1E]">{{ $row['query'] }}</span>
                                <span class="shrink-0 text-[11px] text-[#6B6459]">
                                    <strong class="text-[#1E1E1E]">{{ $row['clicks'] }}</strong> clicks · {{ $row['impressions'] }} imp · #{{ $row['position'] }}
                                </span>
                            </div>
                        @empty
                            <p class="py-3 text-[#6B6459]">No query data yet.</p>
                        @endforelse
                    </div>
                </div>
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-[#6B6459]">Top Landing Pages</h3>
                    <div class="mt-2 divide-y divide-[#ECE4D4] text-xs">
                        @forelse ($gscData['pages'] ?? [] as $row)
                            <div class="flex items-center justify-between gap-2 py-1.5">
                                <span class="min-w-0 truncate text-[#1E1E1E]">{{ $row['page'] }}</span>
                                <span class="shrink-0 text-[11px] text-[#6B6459]">
                                    <strong class="text-[#1E1E1E]">{{ $row['clicks'] }}</strong> clicks · {{ $row['impressions'] }} imp
                                </span>
                            </div>
                        @empty
                            <p class="py-3 text-[#6B6459]">No page data yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
            <p class="mt-2 text-[11px] text-[#6B6459]">
                Window: {{ $gscData['start_date'] ?? '' }} to {{ $gscData['end_date'] ?? '' }} · Synced {{ $gscData['synced_at'] ?? '' }}
            </p>
        @else
            <p class="mt-3 text-xs text-[#6B6459]">Connected! Click <strong>Sync Now</strong> to pull the last 28 days of Google Search data.</p>
        @endif
    </div>

    {{-- Actionable Issues List --}}
    <div class="rounded-xl border border-[#E7DFCF] bg-white p-4 sm:p-5">
        <h2 class="text-sm font-semibold text-[#1E1E1E]">Actionable SEO Issues</h2>

        @php
            $tabs = [
                'missing_title' => ['Missing Title', $summary['counts']['missing_title']],
                'missing_description' => ['Missing Desc', $summary['counts']['missing_description']],
                'title_length' => ['Title Length', $summary['counts']['title_length']],
                'description_length' => ['Desc Length', $summary['counts']['description_length']],
                'duplicate_titles' => ['Duplicate Titles', $summary['counts']['duplicate_titles']],
                'missing_image' => ['No Image', $summary['counts']['missing_image']],
                'missing_alt' => ['Missing Alt', $summary['counts']['missing_alt']],
                'categories_missing_copy' => ['Categories', $summary['counts']['categories_missing_copy']],
            ];
        @endphp

        <div class="mt-3 flex flex-wrap gap-1.5">
            @foreach ($tabs as $key => [$label, $count])
                @php $active = $issueFilter === $key; @endphp
                <button type="button" wire:click="setFilter('{{ $key }}')"
                    class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs transition {{ $active ? 'border-[#8F7218] bg-[#8F7218] text-white' : 'border-[#E0D6C2] bg-white text-[#5C564C] hover:border-[#8F7218]' }}">
                    <span>{{ $label }}</span>
                    <span class="rounded-full px-1.5 py-0.2 text-[10px] font-semibold {{ $active ? 'bg-white/20 text-white' : ($count > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800') }}">
                        {{ $count }}
                    </span>
                </button>
            @endforeach
        </div>

        <div class="mt-4 divide-y divide-[#ECE4D4]">
            @forelse ($issues as $item)
                <div class="flex items-center justify-between gap-3 py-2.5">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-[#1E1E1E]">{{ $item['name'] }}</p>
                        <p class="truncate text-xs text-[#6B6459]">{{ $item['detail'] }}</p>
                    </div>
                    <a href="{{ $item['edit_url'] }}" wire:navigate
                        class="shrink-0 rounded-lg border border-[#E0D6C2] px-2.5 py-1 text-xs font-medium text-[#7A6114] hover:border-[#8F7218] hover:bg-[#FAF6EF]">
                        Fix
                    </a>
                </div>
            @empty
                <p class="py-6 text-center text-xs text-emerald-700">
                    All clear! No issues found in this category.
                </p>
            @endforelse
        </div>
    </div>

    {{-- Technical SEO Checklist --}}
    <div class="rounded-xl border border-[#E7DFCF] bg-white p-4 sm:p-5">
        <h2 class="text-sm font-semibold text-[#1E1E1E]">Technical SEO Checklist</h2>
        <div class="mt-3 divide-y divide-[#ECE4D4]">
            @foreach ($summary['technical'] as $check)
                <div class="flex items-center justify-between gap-3 py-2 text-xs">
                    <div>
                        <p class="font-medium text-[#1E1E1E]">{{ $check['label'] }}</p>
                        <p class="text-[#6B6459]">{{ $check['detail'] }}</p>
                    </div>
                    <span class="shrink-0 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800">
                        Active
                    </span>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Product Feeds (Google Merchant Center & Meta Catalog) --}}
    <div class="rounded-xl border border-[#E7DFCF] bg-white p-4 sm:p-5">
        <h2 class="text-sm font-semibold text-[#1E1E1E]">Product Feeds (Auto-Updating XML)</h2>
        <p class="mt-0.5 text-xs text-[#6B6459]">Connect these feeds directly to Google Merchant Center (Free Listings) and Meta/Pinterest catalogs.</p>

        <div class="mt-3 space-y-2.5 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-[#FAF6EF]/70 px-3 py-2">
                <div class="min-w-0">
                    <p class="font-medium text-[#1E1E1E]">Google Merchant Center</p>
                    <p class="truncate font-mono text-[11px] text-[#5C564C]">{{ route('feeds.google-merchant') }}</p>
                </div>
                <a href="{{ route('feeds.google-merchant') }}" target="_blank" rel="noopener"
                    class="shrink-0 rounded-lg border border-[#E0D6C2] bg-white px-2.5 py-1 text-xs font-medium text-[#7A6114] hover:border-[#8F7218]">
                    Open XML
                </a>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-[#FAF6EF]/70 px-3 py-2">
                <div class="min-w-0">
                    <p class="font-medium text-[#1E1E1E]">Meta / Pinterest Catalog</p>
                    <p class="truncate font-mono text-[11px] text-[#5C564C]">{{ route('feeds.meta-catalog') }}</p>
                </div>
                <a href="{{ route('feeds.meta-catalog') }}" target="_blank" rel="noopener"
                    class="shrink-0 rounded-lg border border-[#E0D6C2] bg-white px-2.5 py-1 text-xs font-medium text-[#7A6114] hover:border-[#8F7218]">
                    Open XML
                </a>
            </div>
        </div>
    </div>
</div>
