@extends('layouts.app')

@section('title', strtoupper($user->role).' - Peminjaman & Pengembalian')
@section('page-title', strtoupper($user->role).' - Peminjaman & Pengembalian')

@section('content')
    <x-page-header
        eyebrow="Logistik Operasional"
        eyebrow-icon="swap_horiz"
        title="Peminjaman & Pengembalian Barang"
        :subtitle="match ($user->role) {
            'owner' => 'Pemantauan data peminjaman perlengkapan, pengembalian, serta laporan selisih/kerusakan per event.',
            'admin' => 'Kelola daftar barang yang dibawa ke event, verifikasi pengembalian, selisih barang, dan laporan rusak/hilang.',
            default => 'Konfirmasi kesesuaian fisik barang yang dibawa dan catat pengembalian serta laporan kendala setelah event.',
        }"
    >
        <x-slot:actions>
            @if ($user->isOwner())
                <x-badge variant="neutral" icon="visibility">Mode Pemantauan (Read-Only)</x-badge>
            @elseif ($user->isAdmin())
                <x-button variant="primary" icon="add_circle" :href="route('borrowings.create')">
                    Buat Peminjaman
                </x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    {{-- 3 Kartu Ringkasan --}}
    <div class="js-grid js-grid-3">
        <x-stat-card
            label="Barang Dipinjam"
            :value="number_format($totalBorrowedUnits, 0, ',', '.').' Unit'"
            hint="Total unit dibawa ke lokasi event"
            icon="inventory_2"
        />

        <x-stat-card
            label="Barang Dikembalikan"
            :value="number_format($totalReturnedUnits, 0, ',', '.').' Unit'"
            hint="Tercatat kembali dari event"
            icon="assignment_return"
            highlight
        />

        <x-stat-card
            label="Laporan Bermasalah"
            :value="$problemCount.' Peminjaman'"
            :hint="$problemCount > 0 ? 'Memerlukan verifikasi Admin' : 'Tidak ada selisih/kendala aktif'"
            :hint-variant="$problemCount > 0 ? 'warning' : 'muted'"
            icon="report_problem"
        />
    </div>

    {{-- Filter Event & Status --}}
    <div class="js-card">
        <form method="GET" action="{{ route('borrowings.index') }}" class="js-filter-bar">
            <div class="js-filter-search">
                <select name="event_id" aria-label="Filter event peminjaman" class="js-select">
                    <option value="">{{ $user->isKaryawan() ? 'Semua Event Saya' : 'Semua Event' }}</option>
                    @foreach ($events as $ev)
                        <option value="{{ $ev->id }}" @selected((string) $eventId === (string) $ev->id)>
                            {{ $ev->event_name }} ({{ $ev->formattedDateRange() }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <select name="status" aria-label="Filter status peminjaman" class="js-select js-select-auto">
                    <option value="">Semua Status</option>
                    <option value="dipinjam" @selected($statusFilter === 'dipinjam')>Dipinjam</option>
                    <option value="dikembalikan" @selected($statusFilter === 'dikembalikan')>Dikembalikan</option>
                    <option value="bermasalah" @selected($statusFilter === 'bermasalah')>Bermasalah</option>
                </select>
            </div>

            <x-button type="submit" variant="secondary" icon="filter_list">Filter</x-button>

            @if (($eventId !== null && $eventId !== '') || $statusFilter !== '')
                <x-button variant="secondary" icon="restart_alt" :href="route('borrowings.index')">Reset</x-button>
            @endif
        </form>
    </div>

    {{-- Tabel Daftar Peminjaman & Pengembalian --}}
    <div class="js-card js-card-flush">
        @if ($user->isKaryawan() && ! $employee)
            <div class="js-p-card">
                <x-empty-state
                    icon="link_off"
                    title="Akun Belum Terhubung ke Data Karyawan"
                    description="Silakan hubungi Admin untuk menautkan akun login Anda agar data peminjaman event tampil."
                />
            </div>
        @elseif ($borrowings->isEmpty())
            <div class="js-p-card">
                <x-empty-state
                    icon="swap_horiz"
                    title="Belum ada data peminjaman barang"
                    :description="$user->isAdmin()
                        ? 'Buat daftar barang peminjaman pertama untuk event operasional.'
                        : 'Data peminjaman barang akan tampil setelah Admin menugaskan logistik event.'"
                >
                    <x-slot:action>
                        @if ($user->isAdmin())
                            <x-button variant="primary" icon="add_circle" :href="route('borrowings.create')">Buat Peminjaman</x-button>
                        @endif
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <x-table>
                <x-slot:head>
                    <tr>
                        <th>Event &amp; Penanggung Jawab</th>
                        <th>Tgl Pinjam</th>
                        <th>Dipinjam / Kembali</th>
                        <th>Status</th>
                        <th class="js-text-right">Aksi</th>
                    </tr>
                </x-slot:head>

                @foreach ($borrowings as $borrowing)
                    @php
                        $borrowedQty = $borrowing->borrowingDetails->sum('quantity_borrowed');
                        $returnedQty = $borrowing->itemReturns->flatMap->returnDetails->sum('quantity_returned');
                        $statusBadge = match ($borrowing->status) {
                            'dikembalikan' => 'success',
                            'bermasalah' => 'danger',
                            default => 'warning',
                        };
                    @endphp
                    <tr>
                        <td>
                            <div class="js-font-bold">{{ $borrowing->event?->event_name ?? '-' }}</div>
                            <div class="js-field-help">
                                PJ: {{ $borrowing->employee?->name ?? '-' }} &bull; {{ $borrowing->borrowingDetails->count() }} jenis barang
                            </div>
                        </td>
                        <td>{{ $borrowing->borrowing_date->format('d M Y') }}</td>
                        <td>
                            <span class="js-font-bold">{{ $borrowedQty }}</span> /
                            <span>{{ $returnedQty }} Unit</span>
                            @if ($returnedQty > 0 && $returnedQty < $borrowedQty)
                                <x-badge variant="danger">-{{ $borrowedQty - $returnedQty }} Selisih</x-badge>
                            @endif
                        </td>
                        <td>
                            <x-badge :variant="$statusBadge">{{ ucfirst($borrowing->status) }}</x-badge>
                        </td>
                        <td class="js-text-right">
                            <div class="js-action-group">
                                <x-button
                                    variant="secondary"
                                    size="sm"
                                    icon="visibility"
                                    :href="route('borrowings.show', $borrowing)"
                                >
                                    Detail
                                </x-button>

                                @if ($user->isKaryawan() && $borrowing->status === 'dipinjam')
                                    <x-button
                                        variant="edit"
                                        size="sm"
                                        icon="fact_check"
                                        :href="route('borrowings.confirm-borrow-form', $borrowing)"
                                    >
                                        Konfirmasi Pinjam
                                    </x-button>

                                    <x-button
                                        variant="primary"
                                        size="sm"
                                        icon="assignment_return"
                                        :href="route('borrowings.return-form', $borrowing)"
                                    >
                                        Pengembalian
                                    </x-button>
                                @endif

                                @if ($user->isAdmin())
                                    @if ($borrowing->status === 'bermasalah')
                                        <form method="POST" action="{{ route('borrowings.verify', $borrowing) }}" class="js-form-inline">
                                            @csrf
                                            @method('PATCH')
                                            <x-button type="submit" variant="primary" size="sm" icon="check_circle">
                                                Selesaikan
                                            </x-button>
                                        </form>
                                    @endif

                                    @if ($borrowing->itemReturns->isEmpty())
                                        <x-button
                                            variant="outline-danger"
                                            size="sm"
                                            icon="delete"
                                            data-confirm-delete
                                            :data-action="route('borrowings.destroy', $borrowing)"
                                            :data-message="'Hapus peminjaman untuk '.($borrowing->event?->event_name ?? 'event ini').' dan kembalikan stok ke gudang?'"
                                        >
                                            Hapus
                                        </x-button>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>

            <div class="js-table-footer">
                <span>
                    Menampilkan {{ $borrowings->firstItem() }}–{{ $borrowings->lastItem() }} dari {{ $borrowings->total() }} peminjaman
                </span>

                @if ($borrowings->hasPages())
                    <div class="js-pagination">
                        @if ($borrowings->onFirstPage())
                            <span class="js-page-link is-disabled">&laquo;</span>
                        @else
                            <a href="{{ $borrowings->previousPageUrl() }}" class="js-page-link">&laquo;</a>
                        @endif

                        @foreach ($borrowings->getUrlRange(1, $borrowings->lastPage()) as $page => $url)
                            <a
                                href="{{ $url }}"
                                class="js-page-link {{ $page === $borrowings->currentPage() ? 'is-active' : '' }}"
                            >
                                {{ $page }}
                            </a>
                        @endforeach

                        @if ($borrowings->hasMorePages())
                            <a href="{{ $borrowings->nextPageUrl() }}" class="js-page-link">&raquo;</a>
                        @else
                            <span class="js-page-link is-disabled">&raquo;</span>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>

    {{-- Laporan Kerusakan & Kehilangan --}}
    <x-section-card
        title="Laporan Kerusakan & Kehilangan"
        subtitle="Daftar laporan barang rusak atau hilang dari pengembalian event."
        icon="report_problem"
        icon-variant="secondary"
        :pill="$incidentReports->count().' Laporan'"
    >
        @if ($incidentReports->isEmpty())
            <x-empty-state
                icon="check_circle"
                title="Tidak ada laporan kerusakan atau kehilangan"
                description="Seluruh perlengkapan event berada dalam kondisi baik."
            />
        @else
            <x-table>
                <x-slot:head>
                    <tr>
                        <th>Nama Barang</th>
                        <th>Event &amp; Pelapor</th>
                        <th>Jenis Laporan</th>
                        <th>Jumlah Kembali</th>
                        <th>Keterangan</th>
                    </tr>
                </x-slot:head>
                @foreach ($incidentReports as $report)
                    <tr>
                        <td class="js-font-bold">{{ $report->inventoryItem?->item_name ?? '-' }}</td>
                        <td>
                            <div>{{ $report->itemReturn?->borrowing?->event?->event_name ?? '-' }}</div>
                            <div class="js-field-help">{{ $report->itemReturn?->borrowing?->employee?->name ?? '-' }}</div>
                        </td>
                        <td>
                            <x-badge :variant="$report->return_condition === 'hilang' ? 'danger' : 'warning'">
                                {{ strtoupper($report->return_condition) }}
                            </x-badge>
                        </td>
                        <td>{{ $report->quantity_returned }} Unit</td>
                        <td>{{ $report->notes ?: '-' }}</td>
                    </tr>
                @endforeach
            </x-table>
        @endif
    </x-section-card>
@endsection
