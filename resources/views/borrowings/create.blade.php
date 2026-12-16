@extends('layouts.app')

@section('title', 'ADMIN - Buat Peminjaman Barang')
@section('page-title', 'ADMIN - Buat Peminjaman Barang')

@section('content')
    @php
        $eventOptions = $events->mapWithKeys(fn ($ev): array => [$ev->id => $ev->event_name.' ('.$ev->formattedDateRange().')'])->all();
        $employeeOptions = $employees->mapWithKeys(fn ($emp): array => [$emp->id => $emp->name])->all();
        $oldItems = old('items', [['inventory_item_id' => '', 'quantity_borrowed' => 1]]);
        if (! is_array($oldItems) || $oldItems === []) {
            $oldItems = [['inventory_item_id' => '', 'quantity_borrowed' => 1]];
        }
    @endphp

    <div class="js-form-card js-stack">
        <x-page-header
            eyebrow="Logistik Operasional"
            eyebrow-icon="swap_horiz"
            title="Buat Daftar Peminjaman Barang"
            subtitle="Tentukan event, karyawan penanggung jawab, dan perlengkapan yang dibawa ke lokasi."
        >
            <x-slot:actions>
                <x-button variant="secondary" icon="arrow_back" :href="route('borrowings.index')">Kembali</x-button>
            </x-slot:actions>
        </x-page-header>

        @if ($inventoryItems->isEmpty())
            <div class="js-card">
                <x-empty-state
                    icon="inventory"
                    title="Belum Ada Barang Tersedia"
                    description="Tambahkan barang inventory dengan stok lebih dari 0 sebelum membuat daftar peminjaman."
                >
                    <x-slot:action>
                        <x-button variant="primary" icon="inventory_2" :href="route('inventory.index')">Buka Inventory</x-button>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <form method="POST" action="{{ route('borrowings.store') }}" class="js-stack">
                @csrf

                <x-section-card
                    title="Informasi Peminjaman"
                    subtitle="Pilih event, penanggung jawab, dan tanggal pengambilan barang."
                    icon="event_note"
                    pill="Wajib Diisi"
                >
                    <x-select
                        name="event_id"
                        label="Event"
                        icon="event"
                        placeholder="— Pilih Event —"
                        :options="$eventOptions"
                        required
                    />

                    <div class="js-grid js-grid-2">
                        <x-select
                            name="employee_id"
                            label="Karyawan Penanggung Jawab"
                            icon="person"
                            placeholder="— Pilih Karyawan —"
                            :options="$employeeOptions"
                            required
                        />

                        <x-input
                            name="borrowing_date"
                            type="date"
                            label="Tanggal Peminjaman"
                            :value="now()->format('Y-m-d')"
                            required
                        />
                    </div>
                </x-section-card>

                <x-section-card
                    title="Daftar Barang yang Dibawa"
                    subtitle="Pilih barang dari inventory dan jumlah unit yang dipinjam (stok berkurang otomatis)."
                    icon="inventory_2"
                    icon-variant="secondary"
                >
                    <x-slot:headerRight>
                        <x-button type="button" id="add-borrow-row-btn" variant="edit" size="sm" icon="add">
                            Tambah Barang
                        </x-button>
                    </x-slot:headerRight>

                    @error('items')
                        <p class="js-field-error">{{ $message }}</p>
                    @enderror

                    <div id="borrow-items-list" class="js-stack">
                        @foreach ($oldItems as $index => $row)
                            <div class="js-sale-row js-borrow-row" data-borrow-row>
                                <div class="js-form-group">
                                    <label class="js-label">Nama Barang <span class="js-text-danger">*</span></label>
                                    <select
                                        name="items[{{ $index }}][inventory_item_id]"
                                        class="js-select @error('items.'.$index.'.inventory_item_id') is-invalid @enderror"
                                        required
                                    >
                                        <option value="">— Pilih Barang Inventory —</option>
                                        @foreach ($inventoryItems as $inv)
                                            <option
                                                value="{{ $inv->id }}"
                                                @selected((string) ($row['inventory_item_id'] ?? '') === (string) $inv->id)
                                            >
                                                {{ $inv->item_name }} (Stok: {{ $inv->stock }} Unit)
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('items.'.$index.'.inventory_item_id')
                                        <p class="js-field-error">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="js-form-group">
                                    <label class="js-label">Jumlah Pinjam <span class="js-text-danger">*</span></label>
                                    <input
                                        type="number"
                                        min="1"
                                        name="items[{{ $index }}][quantity_borrowed]"
                                        value="{{ (int) ($row['quantity_borrowed'] ?? 1) > 0 ? (int) ($row['quantity_borrowed'] ?? 1) : 1 }}"
                                        class="js-input @error('items.'.$index.'.quantity_borrowed') is-invalid @enderror"
                                        required
                                    >
                                    @error('items.'.$index.'.quantity_borrowed')
                                        <p class="js-field-error">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <x-button type="button" variant="outline-danger" size="sm" icon="delete" data-remove-borrow-row>
                                        Hapus
                                    </x-button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="js-form-actions">
                        <x-button variant="secondary" :href="route('borrowings.index')">Batal</x-button>
                        <x-button type="submit" variant="primary" icon="save">Simpan Peminjaman</x-button>
                    </div>
                </x-section-card>
            </form>

            <template id="borrow-row-template">
                <div class="js-sale-row js-borrow-row" data-borrow-row>
                    <div class="js-form-group">
                        <label class="js-label">Nama Barang <span class="js-text-danger">*</span></label>
                        <select name="items[__INDEX__][inventory_item_id]" class="js-select" required>
                            <option value="">— Pilih Barang Inventory —</option>
                            @foreach ($inventoryItems as $inv)
                                <option value="{{ $inv->id }}">{{ $inv->item_name }} (Stok: {{ $inv->stock }} Unit)</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="js-form-group">
                        <label class="js-label">Jumlah Pinjam <span class="js-text-danger">*</span></label>
                        <input type="number" min="1" name="items[__INDEX__][quantity_borrowed]" value="1" class="js-input" required>
                    </div>
                    <div>
                        <button type="button" class="js-btn js-btn-outline-danger js-btn-sm" data-remove-borrow-row>
                            <span class="material-symbols-outlined js-icon-18">delete</span>
                            <span>Hapus</span>
                        </button>
                    </div>
                </div>
            </template>

            <script>
                (function () {
                    const list = document.getElementById('borrow-items-list');
                    const addBtn = document.getElementById('add-borrow-row-btn');
                    const tpl = document.getElementById('borrow-row-template');
                    if (!list || !addBtn || !tpl) return;

                    let idx = list.querySelectorAll('[data-borrow-row]').length;

                    function syncButtons() {
                        const rows = list.querySelectorAll('[data-borrow-row]');
                        rows.forEach(function (r) {
                            const btn = r.querySelector('[data-remove-borrow-row]');
                            if (btn) btn.disabled = rows.length <= 1;
                        });
                    }

                    addBtn.addEventListener('click', function () {
                        list.insertAdjacentHTML('beforeend', tpl.innerHTML.replaceAll('__INDEX__', String(idx++)));
                        syncButtons();
                    });

                    list.addEventListener('click', function (e) {
                        const btn = e.target.closest('[data-remove-borrow-row]');
                        if (!btn) return;
                        const rows = list.querySelectorAll('[data-borrow-row]');
                        if (rows.length <= 1) return;
                        const row = btn.closest('[data-borrow-row]');
                        if (row) {
                            row.remove();
                            syncButtons();
                        }
                    });

                    syncButtons();
                })();
            </script>
        @endif
    </div>
@endsection
