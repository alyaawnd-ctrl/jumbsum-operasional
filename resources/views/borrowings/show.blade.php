@extends('layouts.app')

@section('title', strtoupper($user->role).' - Detail Peminjaman & Pengembalian')
@section('page-title', strtoupper($user->role).' - Detail Peminjaman & Pengembalian')

@section('content')
    @php
        $statusBadge = match ($borrowing->status) {
            'dikembalikan' => 'success',
            'bermasalah' => 'danger',
            default => 'warning',
        };
        $latestReturn = $borrowing->itemReturns->sortByDesc('id')->first();
        $returnedByItemId = $borrowing->itemReturns
            ->flatMap->returnDetails
            ->groupBy('inventory_item_id');
    @endphp

    <x-page-header
        eyebrow="Detail Status Logistik"
        eyebrow-icon="swap_horiz"
        :title="$borrowing->event?->event_name ?? 'Detail Peminjaman'"
        subtitle="Rincian status fisik barang yang dipinjam dan dikembalikan."
    >
        <x-slot:actions>
            <x-badge :variant="$statusBadge">Status: {{ ucfirst($borrowing->status) }}</x-badge>
            <x-button variant="secondary" icon="arrow_back" :href="route('borrowings.index')">Kembali</x-button>
            @if ($user->isKaryawan() && $borrowing->status === 'dipinjam')
                <x-button variant="primary" icon="assignment_return" :href="route('borrowings.return-form', $borrowing)">
                    Pengembalian
                </x-button>
            @elseif ($user->isAdmin() && $borrowing->status === 'bermasalah')
                <form method="POST" action="{{ route('borrowings.verify', $borrowing) }}" class="js-form-inline">
                    @csrf
                    @method('PATCH')
                    <x-button type="submit" variant="primary" icon="check_circle">Verifikasi &amp; Selesaikan</x-button>
                </form>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-section-card
        title="Informasi Peminjaman"
        subtitle="Event pelaksanaan, penanggung jawab, dan tanggal pencatatan."
        icon="info"
    >
        <div class="js-grid js-grid-4">
            <div class="js-subcard">
                <p class="js-stat-label">Event</p>
                <p class="js-font-bold js-mt-1 js-mb-0">{{ $borrowing->event?->event_name ?? '-' }}</p>
            </div>

            <div class="js-subcard">
                <p class="js-stat-label">Karyawan</p>
                <p class="js-font-bold js-mt-1 js-mb-0">{{ $borrowing->employee?->name ?? '-' }}</p>
            </div>

            <div class="js-subcard">
                <p class="js-stat-label">Tanggal Peminjaman</p>
                <p class="js-font-bold js-mt-1 js-mb-0">{{ $borrowing->borrowing_date->format('d M Y') }}</p>
            </div>

            <div class="js-subcard">
                <p class="js-stat-label">Tanggal Pengembalian</p>
                <p class="js-font-bold js-mt-1 js-mb-0">
                    {{ $latestReturn ? $latestReturn->return_date->format('d M Y') : 'Belum dikembalikan' }}
                </p>
            </div>
        </div>
    </x-section-card>

    <div class="js-card js-card-flush">
        <div class="js-card-header">
            <div class="js-section-header-left">
                <span class="js-icon-box js-icon-box-secondary">
                    <span class="material-symbols-outlined js-icon-18">inventory_2</span>
                </span>
                <div>
                    <h3 class="js-section-title">Daftar Barang &amp; Rincian Status Fisik</h3>
                    <p class="js-section-subtitle">Perbandingan jumlah dipinjam dan dikembalikan</p>
                </div>
            </div>
        </div>

        <x-table>
            <x-slot:head>
                <tr>
                    <th>Nama Barang</th>
                    <th>Jumlah Dipinjam</th>
                    <th>Jumlah Dikembalikan</th>
                    <th>Selisih</th>
                    <th>Kondisi &amp; Keterangan</th>
                </tr>
            </x-slot:head>

            @foreach ($borrowing->borrowingDetails as $detail)
                @php
                    $retDetails = $returnedByItemId->get($detail->inventory_item_id, collect());
                    $returnedQty = $retDetails->sum('quantity_returned');
                    $latestDetail = $retDetails->last();
                    $diff = $latestDetail ? ($returnedQty - $detail->quantity_borrowed) : 0;
                @endphp
                <tr>
                    <td class="js-font-bold">{{ $detail->inventoryItem?->item_name ?? '-' }}</td>
                    <td>{{ $detail->quantity_borrowed }} Unit</td>
                    <td>{{ $latestDetail ? $returnedQty.' Unit' : '-' }}</td>
                    <td>
                        @if ($latestDetail)
                            @if ($diff === 0)
                                <x-badge variant="success">0 (Lengkap)</x-badge>
                            @else
                                <x-badge variant="danger">{{ $diff }} (Selisih)</x-badge>
                            @endif
                        @else
                            <span class="js-text-muted">-</span>
                        @endif
                    </td>
                    <td>
                        @if ($latestDetail)
                            <x-badge :variant="$latestDetail->return_condition === 'baik' ? 'success' : ($latestDetail->return_condition === 'rusak' ? 'warning' : 'danger')">
                                {{ ucfirst($latestDetail->return_condition) }}
                            </x-badge>
                            @if ($latestDetail->notes)
                                <div class="js-field-help js-mt-1">{{ $latestDetail->notes }}</div>
                            @endif
                        @else
                            <span class="js-text-muted">Sedang dibawa</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-table>
    </div>
@endsection
