@extends('layouts.app')

@section('title', 'KARYAWAN - Pengembalian Barang')
@section('page-title', 'KARYAWAN - Pengembalian Barang')

@section('content')
    <div class="js-form-card js-stack">
        <x-page-header
            eyebrow="Pengembalian Logistik"
            eyebrow-icon="assignment_return"
            title="Pengembalian Barang &amp; Lapor Kendala"
            subtitle="Catat jumlah serta kondisi fisik barang setelah event selesai (jumlah kembali tidak boleh melebihi jumlah dipinjam)."
        >
            <x-slot:actions>
                <x-button variant="secondary" icon="arrow_back" :href="route('borrowings.show', $borrowing)">Lihat Detail</x-button>
            </x-slot:actions>
        </x-page-header>

        <form method="POST" action="{{ route('borrowings.submit-return', $borrowing) }}" class="js-stack">
            @csrf

            <x-section-card
                :title="$borrowing->event?->event_name ?? 'Event'"
                :subtitle="'Tanggal Pinjam: '.$borrowing->borrowing_date->format('d M Y')"
                icon="event"
                pill="Wajib Diisi"
            >
                <x-input
                    name="return_date"
                    type="date"
                    label="Tanggal Pengembalian"
                    :value="now()->format('Y-m-d')"
                    required
                />
            </x-section-card>

            <x-section-card
                title="Rincian Barang Dikembalikan &amp; Laporan Rusak/Hilang"
                subtitle="Periksa setiap barang. Jika ada kerusakan atau kehilangan, pilih kondisi dan tulis keterangannya."
                icon="inventory_2"
                icon-variant="secondary"
            >
                <div class="js-stack">
                    @foreach ($borrowing->borrowingDetails as $index => $detail)
                        <div class="js-subcard js-stack">
                            <input type="hidden" name="items[{{ $index }}][borrowing_detail_id]" value="{{ $detail->id }}">

                            <div class="js-row-between">
                                <span class="js-font-bold">{{ $detail->inventoryItem?->item_name ?? '-' }}</span>
                                <x-badge variant="neutral">Dipinjam: {{ $detail->quantity_borrowed }} Unit</x-badge>
                            </div>

                            <div class="js-grid js-grid-2">
                                <x-input
                                    name="items[{{ $index }}][quantity_returned]"
                                    type="number"
                                    min="0"
                                    :max="$detail->quantity_borrowed"
                                    label="Jumlah Dikembalikan"
                                    :value="old('items.'.$index.'.quantity_returned', $detail->quantity_borrowed)"
                                    :help="'Maksimal '.$detail->quantity_borrowed.' unit.'"
                                    required
                                />

                                <x-select
                                    name="items[{{ $index }}][return_condition]"
                                    label="Kondisi Pengembalian"
                                    :options="['baik' => 'Baik & Lengkap', 'rusak' => 'Rusak', 'hilang' => 'Hilang']"
                                    :selected="old('items.'.$index.'.return_condition', 'baik')"
                                    required
                                />
                            </div>

                            <x-input
                                name="items[{{ $index }}][notes]"
                                type="textarea"
                                rows="2"
                                label="Keterangan Kondisi / Laporan Rusak atau Hilang (Opsional)"
                                :value="old('items.'.$index.'.notes')"
                                placeholder="Contoh: 1 unit terjatuh/hilang saat pembongkaran stand (maks. 255 karakter)."
                            />
                        </div>
                    @endforeach
                </div>

                <div class="js-form-actions">
                    <x-button variant="secondary" :href="route('borrowings.index')">Batal</x-button>
                    <x-button type="submit" variant="primary" icon="save">Simpan Pengembalian</x-button>
                </div>
            </x-section-card>
        </form>
    </div>
@endsection
