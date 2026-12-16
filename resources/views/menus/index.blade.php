@extends('layouts.app')

@section('title', strtoupper(auth()->user()->role).' - Kelola Menu')
@section('page-title', strtoupper(auth()->user()->role).' - Kelola Menu')

@section('content')
    <x-page-header
        eyebrow="Pengelolaan Penjualan"
        eyebrow-icon="restaurant_menu"
        title="Kelola Menu Dimsum"
        subtitle="Atur daftar produk, harga jual standar, dan status aktif menu yang tampil di form penjualan."
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow_back" :href="route('sales.index')">
                Kembali ke Penjualan
            </x-button>
            <x-button variant="primary" icon="add_circle" :href="route('menus.create')">
                Tambah Menu
            </x-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Pencarian & Filter --}}
    <div class="js-card">
        <form method="GET" action="{{ route('menus.index') }}" class="js-filter-bar">
            <div class="js-filter-search js-input-wrap">
                <span class="material-symbols-outlined js-icon-18 js-input-icon">search</span>
                <input
                    type="text"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Cari nama menu dimsum..."
                    aria-label="Cari nama menu"
                    class="js-input has-icon"
                >
            </div>

            <div>
                <select name="status" aria-label="Filter status menu" class="js-select js-select-auto">
                    <option value="">Semua Status</option>
                    <option value="aktif" @selected($statusFilter === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected($statusFilter === 'nonaktif')>Nonaktif</option>
                </select>
            </div>

            <x-button type="submit" variant="secondary" icon="filter_list">Cari</x-button>

            @if ($search !== '' || $statusFilter !== '')
                <x-button variant="secondary" icon="restart_alt" :href="route('menus.index')">Reset</x-button>
            @endif
        </form>
    </div>

    {{-- Tabel Master Menu --}}
    <div class="js-card js-card-flush">
        @if ($menus->isEmpty())
            <div class="js-p-card">
                <x-empty-state
                    icon="restaurant_menu"
                    title="Belum ada data menu"
                    :description="$search !== '' || $statusFilter !== ''
                        ? 'Tidak ada menu yang sesuai dengan filter pencarian.'
                        : 'Tambahkan menu dimsum untuk ditampilkan di dropdown pencatatan penjualan.'"
                >
                    <x-slot:action>
                        <x-button variant="primary" icon="add_circle" :href="route('menus.create')">Tambah Menu</x-button>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <x-table>
                <x-slot:head>
                    <tr>
                        <th>Nama Menu</th>
                        <th>Harga Jual</th>
                        <th>Status</th>
                        <th class="js-text-right">Aksi</th>
                    </tr>
                </x-slot:head>

                @foreach ($menus as $menu)
                    <tr>
                        <td>
                            <div class="js-font-bold">{{ $menu->menu_name }}</div>
                            <div class="js-field-help">
                                {{ $menu->sale_details_count }} transaksi tercatat
                            </div>
                        </td>
                        <td class="js-font-bold">
                            Rp {{ number_format((float) $menu->selling_price, 0, ',', '.') }}
                        </td>
                        <td>
                            <x-badge :variant="$menu->is_active ? 'success' : 'warning'">
                                {{ $menu->is_active ? 'Aktif' : 'Nonaktif' }}
                            </x-badge>
                        </td>
                        <td class="js-text-right">
                            <div class="js-action-group">
                                <x-button
                                    variant="edit"
                                    size="sm"
                                    icon="edit"
                                    :href="route('menus.edit', $menu)"
                                >
                                    Edit
                                </x-button>

                                <form method="POST" action="{{ route('menus.toggle-status', $menu) }}" class="js-form-inline">
                                    @csrf
                                    @method('PATCH')
                                    <x-button
                                        type="submit"
                                        :variant="$menu->is_active ? 'outline-danger' : 'secondary'"
                                        size="sm"
                                        :icon="$menu->is_active ? 'visibility_off' : 'visibility'"
                                    >
                                        {{ $menu->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </x-button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>

            <div class="js-table-footer">
                <span>
                    Menampilkan {{ $menus->firstItem() }}–{{ $menus->lastItem() }} dari {{ $menus->total() }} menu
                </span>

                @if ($menus->hasPages())
                    <div class="js-pagination">
                        @if ($menus->onFirstPage())
                            <span class="js-page-link is-disabled">&laquo;</span>
                        @else
                            <a href="{{ $menus->previousPageUrl() }}" class="js-page-link">&laquo;</a>
                        @endif

                        @foreach ($menus->getUrlRange(1, $menus->lastPage()) as $page => $url)
                            <a
                                href="{{ $url }}"
                                class="js-page-link {{ $page === $menus->currentPage() ? 'is-active' : '' }}"
                            >
                                {{ $page }}
                            </a>
                        @endforeach

                        @if ($menus->hasMorePages())
                            <a href="{{ $menus->nextPageUrl() }}" class="js-page-link">&raquo;</a>
                        @else
                            <span class="js-page-link is-disabled">&raquo;</span>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
