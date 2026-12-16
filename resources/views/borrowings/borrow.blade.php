@extends('layouts.app')

@section('title', 'KARYAWAN - Peminjaman Barang')
@section('page-title', 'KARYAWAN - Peminjaman Barang')

@section('content')
    <div class="js-form-card js-stack">
        <x-page-header
            eyebrow="Logistik Operasional"
            eyebrow-icon="fact_check"
            title="Konfirmasi Peminjaman Barang"
            subtitle="Cocokkan kesesuaian fisik perlengkapan stand yang dibawa ke lokasi event."
        >
            <x-slot:actions>
                <x-button variant="secondary" icon="arrow_back" :href="route('borrowings.index')">Kembali</x-button>
            </x-slot:actions>
        </x-page-header>

        <form method="POST" action="{{ route('borrowings.confirm-borrow', $borrowing) }}" class="js-stack">
            @csrf

            <x-section-card
                :title="$borrowing->event?->event_name ?? 'Detail Event'"
                :subtitle="'Tanggal Pinjam: '.$borrowing->borrowing_date->format('d M Y')"
                icon="inventory_2"
                pill="Cocokkan Barang Fisik"
            >
                <div class="js-stack">
                    @foreach ($borrowing->borrowingDetails as $index => $detail)
                        <div class="js-subcard js-grid js-grid-3 js-grid-center">
                            <div>
                                <p class="js-stat-label">Nama Barang</p>
                                <p class="js-font-bold js-mt-1 js-mb-0">{{ $detail->inventoryItem?->item_name ?? '-' }}</p>
                            </div>

                            <div>
                                <p class="js-stat-label">Jumlah Ditugaskan</p>
                                <p class="js-font-bold js-mt-1 js-mb-0">{{ $detail->quantity_borrowed }} Unit</p>
                            </div>

                            <div>
                                <input type="hidden" name="items[{{ $index }}][borrowing_detail_id]" value="{{ $detail->id }}">
                                <x-input
                                    name="items[{{ $index }}][actual_quantity]"
                                    type="number"
                                    min="1"
                                    label="Jumlah Aktual Dibawa"
                                    :value="old('items.'.$index.'.actual_quantity', $detail->quantity_borrowed)"
                                    required
                                />
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="js-form-actions">
                    <x-button variant="secondary" :href="route('borrowings.index')">Batal</x-button>
                    <x-button type="submit" variant="primary" icon="check_circle">Konfirmasi Peminjaman</x-button>
                </div>
            </x-section-card>
        </form>
    </div>
@endsection
