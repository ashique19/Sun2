@props([
    'variant' => 'sidebar',
    'onclick' => null,
])

@php
    $isModeratorOnly = auth()->user()?->isModeratorOnly() ?? false;
    $isMobile = $variant === 'mobile';
    $linkBase = $isMobile
        ? 'block rounded-xl px-4 text-[#1E1E1E] hover:bg-[#FAF6EF]'
        : 'block rounded-lg px-3 text-[#6B6459] hover:bg-[#FAF6EF]';
    $linkPad = $isMobile ? 'py-3.5' : 'py-2';
    $linkPadSm = $isMobile ? 'py-3' : 'py-1.5';
    $active = $isMobile
        ? 'bg-[#FAF6EF] font-semibold text-[#C9A227]'
        : 'bg-[#FAF6EF] font-semibold text-[#C9A227]';
    $inactive = $isMobile ? '' : 'text-[#6B6459] hover:bg-[#FAF6EF]';
    $sectionLabel = $isMobile
        ? 'px-4 pt-3 pb-1 text-xs font-bold uppercase tracking-wide text-[#1E1E1E]'
        : 'px-3 pt-1 pb-0.5 text-xs font-semibold uppercase tracking-wide text-[#8C8474]';
    $subGroupMobile = 'ml-3 space-y-0.5 border-l border-[#E7DFCF] pl-2';
    $orderLinks = $isModeratorOnly
        ? ['admin.orders.new' => 'New']
        : [
            'admin.orders.create' => 'Create Order',
            'admin.orders.new' => 'New',
            'admin.orders.draft-ai' => 'By AI',
            'admin.orders.dispatched' => 'Dispatched',
            'admin.orders.delivered' => 'Delivered',
            'admin.orders.cancel-return' => 'Cancel & Return',
            'admin.orders.return-pending' => 'Return Pending',
            'admin.orders.all' => 'All',
        ];
    $click = $onclick ? 'onclick="'.$onclick.'"' : '';
@endphp

@unless ($isModeratorOnly)
    <a href="{{ route('admin.dashboard') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.dashboard') ? $active : $inactive }}">
        Dashboard
    </a>
    <a href="{{ route('admin.analytics') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.analytics*') ? $active : $inactive }}">
        Analytics
    </a>
    <a href="{{ route('admin.expenses') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.expenses*') ? $active : $inactive }}">
        Expenses
    </a>

    @php
        $socialLinks = [
            'admin.inbox' => 'Inbox',
            'admin.inbox.quick-replies' => 'Quick replies',
            'admin.inbox.automations' => 'Automations',
            'admin.social-posts' => 'Social Posts',
        ];
    @endphp

    @if ($isMobile)
        <p class="{{ $sectionLabel }}">Social</p>
        <div class="{{ $subGroupMobile }}">
            @foreach ($socialLinks as $routeName => $label)
                @php
                    $isActive = match ($routeName) {
                        'admin.inbox' => request()->routeIs('admin.inbox', 'admin.inbox.thread'),
                        'admin.inbox.quick-replies' => request()->routeIs('admin.inbox.quick-replies'),
                        'admin.inbox.automations' => request()->routeIs('admin.inbox.automations'),
                        'admin.social-posts' => request()->routeIs('admin.social-posts*'),
                        default => request()->routeIs($routeName),
                    };
                @endphp
                <a href="{{ route($routeName) }}" wire:navigate {!! $click !!}
                    class="{{ $linkBase }} {{ $linkPadSm }} {{ $isActive ? $active : $inactive }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    @else
        <div class="space-y-1">
            <p class="{{ $sectionLabel }}">Social</p>
            <div class="ml-3 space-y-0.5 border-l border-[#E7DFCF] pl-2">
                @foreach ($socialLinks as $routeName => $label)
                    @php
                        $isActive = match ($routeName) {
                            'admin.inbox' => request()->routeIs('admin.inbox', 'admin.inbox.thread'),
                            'admin.inbox.quick-replies' => request()->routeIs('admin.inbox.quick-replies'),
                            'admin.inbox.automations' => request()->routeIs('admin.inbox.automations'),
                            'admin.social-posts' => request()->routeIs('admin.social-posts*'),
                            default => request()->routeIs($routeName),
                        };
                    @endphp
                    <a href="{{ route($routeName) }}" wire:navigate
                        class="block rounded-lg px-3 {{ $linkPadSm }} {{ $isActive ? $active : $inactive }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <a href="{{ route('admin.issues.index') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.issues*') ? $active : $inactive }}">
        Issues
    </a>
@endunless

@if ($isMobile)
    <p class="{{ $sectionLabel }}">Orders</p>
@else
    <div class="space-y-1">
        <p class="{{ $sectionLabel }}">Orders</p>
@endif

@if ($isMobile)
    <div class="{{ $subGroupMobile }}">
        @foreach ($orderLinks as $routeName => $label)
            <a href="{{ route($routeName) }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs($routeName) ? $active : $inactive }}">
                {{ $label }}
            </a>
        @endforeach
    </div>
@else
    <div class="ml-3 space-y-0.5 border-l border-[#E7DFCF] pl-2">
        @foreach ($orderLinks as $routeName => $label)
            <a href="{{ route($routeName) }}"
                class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs($routeName) ? $active : $inactive }}">
                {{ $label }}
            </a>
        @endforeach
    </div>
    </div>
@endif

@unless ($isModeratorOnly)
    @php
        $catalogLinks = [
            'admin.products' => ['label' => 'Products', 'active' => request()->routeIs('admin.products*')],
            'admin.categories' => ['label' => 'Categories', 'active' => request()->routeIs('admin.categories*')],
            'admin.materials' => ['label' => 'Materials', 'active' => request()->routeIs('admin.materials*')],
            'admin.design-studio' => ['label' => 'Design Studio', 'active' => request()->routeIs('admin.design-studio')],
            'admin.tags' => ['label' => 'Tags', 'active' => request()->routeIs('admin.tags*')],
        ];
    @endphp
    @if ($isMobile)
        <p class="{{ $sectionLabel }}">Catalog</p>
        <div class="{{ $subGroupMobile }}">
            @foreach ($catalogLinks as $routeName => $item)
                <a href="{{ route($routeName) }}" wire:navigate {!! $click !!}
                    class="{{ $linkBase }} {{ $linkPadSm }} {{ $item['active'] ? $active : $inactive }}">
                    {{ $item['label'] }}
                </a>
            @endforeach
        </div>
    @else
        <div class="pt-2">
            <p class="{{ $sectionLabel }}">Catalog</p>
            <div class="ml-3 space-y-0.5 border-l border-[#E7DFCF] pl-2">
                @foreach ($catalogLinks as $routeName => $item)
                    <a href="{{ route($routeName) }}" wire:navigate
                        class="block rounded-lg px-3 {{ $linkPadSm }} {{ $item['active'] ? $active : $inactive }}">
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </div>
        </div>
    @endif
    <a href="{{ route('admin.ai-prompts') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.ai-prompts*') ? $active : $inactive }}">
        AI Prompts
    </a>
    <a href="{{ route('admin.coupons') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.coupons*') ? $active : $inactive }}">
        Coupons
    </a>
    <a href="{{ route('admin.hero-slides') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.hero-slides*') ? $active : $inactive }}">
        Hero Slides
    </a>
    <a href="{{ route('admin.couriers') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.couriers*') ? $active : $inactive }}">
        Couriers
    </a>
    <a href="{{ route('admin.cities') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.cities*') || request()->routeIs('admin.areas*') ? $active : $inactive }}">
        Cities &amp; Areas
    </a>
    <a href="{{ route('admin.reviews') }}" wire:navigate {!! $click !!}
        class="{{ $linkBase }} {{ $linkPad }} {{ request()->routeIs('admin.reviews') ? $active : $inactive }}">
        Reviews
    </a>

    @if ($isMobile)
        <p class="{{ $sectionLabel }}">Users</p>
        <div class="{{ $subGroupMobile }}">
            <a href="{{ route('admin.users.customers') }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs('admin.users.customers') ? $active : $inactive }}">
                Customers
            </a>
            <a href="{{ route('admin.users.moderators') }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs('admin.users.moderators') ? $active : $inactive }}">
                Moderators
            </a>
            <a href="{{ route('admin.users.resellers') }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs('admin.users.resellers') ? $active : $inactive }}">
                Resellers
            </a>
            <a href="{{ route('admin.users.admins') }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs('admin.users.admins') ? $active : $inactive }}">
                Admins
            </a>
        </div>
        <p class="{{ $sectionLabel }}">Reports</p>
        <div class="{{ $subGroupMobile }}">
            <a href="{{ route('admin.reports.sales-by-month') }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs('admin.reports.sales-by-month') ? $active : $inactive }}">
                Sales by Month
            </a>
            <a href="{{ route('admin.seo') }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs('admin.seo') ? $active : $inactive }}">
                SEO Analysis
            </a>
            <a href="{{ route('admin.sitemap') }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs('admin.sitemap') ? $active : $inactive }}">
                Sitemap
            </a>
            <a href="{{ route('admin.image-hashes') }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs('admin.image-hashes') ? $active : $inactive }}">
                Image Hashes
            </a>
            <a href="{{ route('admin.backups') }}" wire:navigate {!! $click !!}
                class="{{ $linkBase }} {{ $linkPadSm }} {{ request()->routeIs('admin.backups*') ? $active : $inactive }}">
                Backups
            </a>
        </div>
    @else
        <div class="space-y-1 pt-2">
            <p class="{{ $sectionLabel }}">Users</p>
            <div class="ml-3 space-y-0.5 border-l border-[#E7DFCF] pl-2">
                <a href="{{ route('admin.users.customers') }}" wire:navigate
                    class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs('admin.users.customers') ? $active : $inactive }}">
                    Customers
                </a>
                <a href="{{ route('admin.users.moderators') }}" wire:navigate
                    class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs('admin.users.moderators') ? $active : $inactive }}">
                    Moderators
                </a>
                <a href="{{ route('admin.users.resellers') }}" wire:navigate
                    class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs('admin.users.resellers') ? $active : $inactive }}">
                    Resellers
                </a>
                <a href="{{ route('admin.users.admins') }}" wire:navigate
                    class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs('admin.users.admins') ? $active : $inactive }}">
                    Admins
                </a>
            </div>
        </div>
        <div class="space-y-1 pt-2">
            <p class="{{ $sectionLabel }}">Reports</p>
            <div class="ml-3 space-y-0.5 border-l border-[#E7DFCF] pl-2">
                <a href="{{ route('admin.reports.sales-by-month') }}" wire:navigate
                    class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs('admin.reports.sales-by-month') ? $active : $inactive }}">
                    Sales by Month
                </a>
                <a href="{{ route('admin.seo') }}" wire:navigate
                    class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs('admin.seo') ? $active : $inactive }}">
                    SEO Analysis
                </a>
                <a href="{{ route('admin.sitemap') }}" wire:navigate
                    class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs('admin.sitemap') ? $active : $inactive }}">
                    Sitemap
                </a>
                <a href="{{ route('admin.image-hashes') }}" wire:navigate
                    class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs('admin.image-hashes') ? $active : $inactive }}">
                    Image Hashes
                </a>
                <a href="{{ route('admin.backups') }}" wire:navigate
                    class="block rounded-lg px-3 {{ $linkPadSm }} {{ request()->routeIs('admin.backups*') ? $active : $inactive }}">
                    Backups
                </a>
            </div>
        </div>
    @endif
@endunless

@if ($isMobile)
    <a href="{{ route('home') }}" {!! $click !!}
        class="mt-2 {{ $linkBase }} {{ $linkPad }}">
        View Store
    </a>
@endif
