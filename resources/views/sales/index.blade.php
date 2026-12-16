@extends('layouts.app')

@section('title', strtoupper($user->role).' - '.($user->isKaryawan() ? 'Penjualan' : 'Pengelolaan Penjualan'))
@section('page-title', strtoupper($user->role).' - '.($user->isKaryawan() ? 'Penjualan' : 'Pengelolaan Penjualan'))

@section('content')
    <x-page-header
        :eyebrow="$user->isKaryawan() ? 'Pencatatan Penjualan Event' : 'Pendapatan & Transaksi'"
        eyebrow-icon="point_of_sale"
        :title="$user->isKaryawan() ? 'Riwayat Penjualan Event Saya' : 'Pengelolaan Penjualan'"
        :subtitle="$user->isKaryawan()
            ? 'Catat dan pantau transaksi penjualan pada event yang ditugaskan kepada Anda.'
            : 'Kelola seluruh pencatatan pendapatan dan rincian penjualan menu JumbSum.'"
    >
        <x-slot:actions>
            @unless ($user->isKaryawan())
                <x-button variant="secondary" icon="restaurant_menu" :href="route('menus.index')">
                    Kelola Menu
                </x-button>
            @endunless
            @if (! $user->isKaryawan() || $employee)
                <x-button variant="primary" icon="add_circle" :href="route('sales.create')">
                    {{ $user->isKaryawan() ? 'Catat Penjualan' : 'Tambah Penjualan' }}
                </x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    {{-- 2 Kartu Ringkasan --}}
    <div class="js-grid js-grid-2">
        <x-stat-card
            label="Total Pendapatan"
            :value="'Rp '.number_format($totalRevenue, 0, ',', '.')"
            :hint="$user->isKaryawan() ? 'Total pendapatan tercatat pada event Anda' : 'Total pendapatan dari filter terpilih'"
            icon="payments"
            highlight
        />

        <x-stat-card
            label="Total Produk Terjual"
            :value="number_format($totalPortions, 0, ',', '.').' Porsi'"
            hint="Total kuantitas dimsum terjual"
            icon="lunch_dining"
        />
    </div>

    {{-- Filter Event & Tanggal --}}
    <div class="js-card">
        <form method="GET" action="{{ route('sales.index') }}" class="js-filter-bar">
            <div class="js-filter-search">
                <select name="event_id" aria-label="Filter event penjualan" class="js-select">
                    <option value="">{{ $user->isKaryawan() ? 'Semua Event Saya' : 'Semua Event' }}</option>
                    @foreach ($events as $ev)
                        <option value="{{ $ev->id }}" @selected((string) $eventId === (string) $ev->id)>
                            {{ $ev->event_name }} ({{ $ev->formattedDateRange() }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <input
                    type="date"
                    name="date_from"
                    value="{{ $dateFrom }}"
                    aria-label="Dari tanggal"
                    class="js-input js-select-auto"
                >
            </div>

            <div>
                <input
                    type="date"
                    name="date_to"
                    value="{{ $dateTo }}"
                    aria-label="Sampai tanggal"
                    class="js-input js-select-auto"
                >
            </div>

            <x-button type="submit" variant="secondary" icon="filter_list">Filter</x-button>

            @if (($eventId !== null && $eventId !== '') || $dateFrom !== '' || $dateTo !== '')
                <x-button variant="secondary" icon="restart_alt" :href="route('sales.index')">Reset</x-button>
            @endif
        </form>
    </div>

    {{-- Tabel Riwayat Penjualan --}}
    <div class="js-card js-card-flush">
        @if ($user->isKaryawan() && ! $employee)
            <div class="js-p-card">
                <x-empty-state
                    icon="link_off"
                    title="Akun Belum Terhubung ke Data Karyawan"
                    description="Hubungi Admin untuk menautkan akun Anda dengan data karyawan sebelum mencatat penjualan."
                />
            </div>
        @elseif ($sales->isEmpty())
            <div class="js-p-card">
                <x-empty-state
                    icon="receipt_long"
                    title="Belum ada data penjualan"
                    :description="$user->isKaryawan()
                        ? 'Belum ada transaksi penjualan tercatat pada event yang ditugaskan kepada Anda.'
                        : 'Catat transaksi penjualan pertama atau ubah filter pencarian.'"
                >
                    <x-slot:action>
                        @if (! $user->isKaryawan() || $events->isNotEmpty())
                            <x-button variant="primary" icon="add_circle" :href="route('sales.create')">
                                {{ $user->isKaryawan() ? 'Catat Penjualan' : 'Tambah Penjualan' }}
                            </x-button>
                        @endif
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <x-table>
                <x-slot:head>
                    <tr>
                        <th>Nama Event</th>
                        <th>Tanggal</th>
                        @unless ($user->isKaryawan())
                            <th>Pencatat</th>
                        @endunless
                        <th>Pendapatan</th>
                        <th class="js-text-right">Aksi</th>
                    </tr>
                </x-slot:head>

                @foreach ($sales as $sale)
                    @php
                        $salePortions = $sale->saleDetails->sum('quantity');
                    @endphp
                    <tr>
                        <td>
                            <div class="js-font-bold">{{ $sale->event?->event_name ?? '-' }}</div>
                            <div class="js-field-help">{{ number_format($salePortions, 0, ',', '.') }} Porsi &bull; {{ $sale->saleDetails->count() }} Menu</div>
                        </td>
                        <td>{{ $sale->sale_date->format('d M Y, H:i') }}</td>
                        @unless ($user->isKaryawan())
                            <td>{{ $sale->employee?->name ?? '-' }}</td>
                        @endunless
                        <td class="js-font-bold">Rp {{ number_format((float) $sale->total_revenue, 0, ',', '.') }}</td>
                        <td class="js-text-right">
                            <div class="js-action-group">
                                <x-button
                                    variant="secondary"
                                    size="sm"
                                    icon="visibility"
                                    :href="route('sales.show', $sale)"
                                >
                                    Detail
                                </x-button>

                                @unless ($user->isKaryawan())
                                    <x-button
                                        variant="edit"
                                        size="sm"
                                        icon="edit"
                                        :href="route('sales.edit', $sale)"
                                    >
                                        Edit
                                    </x-button>

                                    <x-button
                                        variant="outline-danger"
                                        size="sm"
                                        icon="delete"
                                        data-confirm-delete
                                        :data-action="route('sales.destroy', $sale)"
                                        :data-message="'Apakah Anda yakin ingin menghapus transaksi penjualan pada '.($sale->event?->event_name ?? 'event ini').'?'"
                                    >
                                        Hapus
                                    </x-button>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>

            <div class="js-table-footer">
                <span>
                    Menampilkan {{ $sales->firstItem() }}–{{ $sales->lastItem() }} dari {{ $sales->total() }} pencatatan
                </span>

                @if ($sales->hasPages())
                    <div class="js-pagination">
                        @if ($sales->onFirstPage())
                            <span class="js-page-link is-disabled">&laquo;</span>
                        @else
                            <a href="{{ $sales->previousPageUrl() }}" class="js-page-link">&laquo;</a>
                        @endif

                        @foreach ($sales->getUrlRange(1, $sales->lastPage()) as $page => $url)
                            <a
                                href="{{ $url }}"
                                class="js-page-link {{ $page === $sales->currentPage() ? 'is-active' : '' }}"
                            >
                                {{ $page }}
                            </a>
                        @endforeach

                        @if ($sales->hasMorePages())
                            <a href="{{ $sales->nextPageUrl() }}" class="js-page-link">&raquo;</a>
                        @else
                            <span class="js-page-link is-disabled">&raquo;</span>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
