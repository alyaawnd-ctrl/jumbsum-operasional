@props([
    'user' => null,
])

@php
    $authUser = $user ?? auth()->user();
    $roleUpper = $authUser ? strtoupper($authUser->role) : 'GUEST';
    $roleDescriptions = [
        'owner' => 'Owner Bisnis',
        'admin' => 'Admin Operasional',
        'karyawan' => 'Karyawan Operasional',
    ];

    $initials = 'JS';
    if ($authUser && trim($authUser->name) !== '') {
        $parts = preg_split('/\s+/', trim($authUser->name)) ?: [];
        $initials = strtoupper(collect($parts)->take(2)->map(fn (string $part): string => mb_substr($part, 0, 1))->implode(''));
    }

    $menuItems = match ($authUser?->role) {
        'owner' => [
            ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard')],
            ['label' => 'Pengelolaan Event', 'icon' => 'event', 'route' => 'events.index', 'active' => request()->routeIs('events.*')],
            ['label' => 'Pengelolaan Penjualan', 'icon' => 'point_of_sale', 'route' => 'sales.index', 'active' => request()->routeIs('sales.*', 'menus.*')],
            ['label' => 'Pengelolaan Inventory', 'icon' => 'inventory_2', 'route' => 'inventory.index', 'active' => request()->routeIs('inventory.*')],
            ['label' => 'Peminjaman & Pengembalian', 'icon' => 'swap_horiz', 'route' => 'borrowings.index', 'active' => request()->routeIs('borrowings.*')],
            ['label' => 'Pengelolaan Karyawan', 'icon' => 'groups', 'route' => 'employees.index', 'active' => request()->routeIs('employees.*')],
            ['label' => 'Informasi Upah', 'icon' => 'payments', 'route' => 'wages.index', 'active' => request()->routeIs('wages.*')],
        ],
        'admin' => [
            ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard')],
            ['label' => 'Pengelolaan Event', 'icon' => 'event', 'route' => 'events.index', 'active' => request()->routeIs('events.*')],
            ['label' => 'Pengelolaan Penjualan', 'icon' => 'point_of_sale', 'route' => 'sales.index', 'active' => request()->routeIs('sales.*', 'menus.*')],
            ['label' => 'Pengelolaan Inventory', 'icon' => 'inventory_2', 'route' => 'inventory.index', 'active' => request()->routeIs('inventory.*')],
            ['label' => 'Peminjaman & Pengembalian', 'icon' => 'swap_horiz', 'route' => 'borrowings.index', 'active' => request()->routeIs('borrowings.*')],
            ['label' => 'Pengelolaan Karyawan', 'icon' => 'groups', 'route' => 'employees.index', 'active' => request()->routeIs('employees.*')],
            ['label' => 'Informasi Upah', 'icon' => 'payments', 'route' => 'wages.index', 'active' => request()->routeIs('wages.*')],
            ['label' => 'Pengelolaan Akun & Hak Akses', 'icon' => 'manage_accounts', 'route' => 'accounts.index', 'active' => request()->routeIs('accounts.*')],
        ],
        default => [
            ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard')],
            ['label' => 'Event Saya', 'icon' => 'event', 'route' => 'events.index', 'active' => request()->routeIs('events.*')],
            ['label' => 'Penjualan', 'icon' => 'point_of_sale', 'route' => 'sales.index', 'active' => request()->routeIs('sales.*')],
            ['label' => 'Peminjaman & Pengembalian', 'icon' => 'swap_horiz', 'route' => 'borrowings.index', 'active' => request()->routeIs('borrowings.*')],
            ['label' => 'Informasi Upah', 'icon' => 'payments', 'route' => 'wages.index', 'active' => request()->routeIs('wages.*')],
        ],
    };
@endphp

<aside id="app-sidebar" class="js-sidebar">
    {{-- Brand Header --}}
    <div class="js-sidebar-brand">
        <a href="{{ route('dashboard') }}" class="js-brand-link">
            <span class="js-brand-box">
                <span class="material-symbols-outlined js-icon-20">bakery_dining</span>
            </span>
            <div>
                <p class="js-brand-name">JumbSum</p>
                <p class="js-brand-sub">OPS MANAGEMENT</p>
            </div>
        </a>

        <button
            type="button"
            id="mobile-menu-close"
            aria-label="Tutup menu navigasi"
            class="js-sidebar-close"
        >
            <span class="material-symbols-outlined js-icon-18">close</span>
        </button>
    </div>

    <div class="js-sidebar-role-pill">
        <span class="js-role-label">ROLE</span>
        <span class="js-role-value">{{ $roleUpper }}</span>
    </div>

    <p class="js-nav-section-title">Menu Utama</p>

    <nav class="js-nav">
        @foreach ($menuItems as $item)
            @if ($item['route'])
                <a
                    href="{{ route($item['route']) }}"
                    class="js-nav-link {{ $item['active'] ? 'is-active' : '' }}"
                >
                    <span class="js-nav-link-main">
                        <span class="material-symbols-outlined js-icon-20">{{ $item['icon'] }}</span>
                        <span>{{ $item['label'] }}</span>
                    </span>
                </a>
            @else
                <span
                    title="Modul akan tersedia pada sprint berikutnya"
                    class="js-nav-link is-disabled"
                >
                    <span class="js-nav-link-main">
                        <span class="material-symbols-outlined js-icon-20">{{ $item['icon'] }}</span>
                        <span>{{ $item['label'] }}</span>
                    </span>
                    <span class="js-nav-soon">Segera</span>
                </span>
            @endif
        @endforeach
    </nav>

    {{-- Footer: Profil Mini & Tombol Keluar --}}
    <div class="js-sidebar-footer">
        @if ($authUser)
            <a
                href="{{ route('profile.edit') }}"
                class="js-sidebar-profile-card {{ request()->routeIs('profile.*') ? 'is-active' : '' }}"
                title="Kelola profil saya"
            >
                <span class="js-avatar js-avatar-sm">{{ $initials }}</span>
                <div class="js-sidebar-profile-meta">
                    <p class="js-sidebar-profile-name">{{ $authUser->name }}</p>
                    <p class="js-sidebar-profile-role">{{ $roleDescriptions[$authUser->role] ?? ucfirst($authUser->role) }}</p>
                </div>
                <span class="material-symbols-outlined js-icon-18 js-text-muted">chevron_right</span>
            </a>
        @endif

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="js-btn js-btn-secondary js-btn-block">
                <span class="material-symbols-outlined js-icon-18">logout</span>
                <span>Keluar</span>
            </button>
        </form>
    </div>
</aside>
