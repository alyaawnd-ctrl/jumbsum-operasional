@php
    $isEdit = isset($menu);
@endphp

<div class="js-form-card js-stack">
    <x-page-header
        eyebrow="Pengelolaan Penjualan"
        eyebrow-icon="restaurant_menu"
        :title="$isEdit ? 'Edit Menu Dimsum' : 'Tambah Menu Dimsum'"
        subtitle="Perubahan harga jual hanya berlaku untuk pencatatan penjualan baru dan tidak mengubah riwayat transaksi lama."
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow_back" :href="route('menus.index')">Kembali</x-button>
        </x-slot:actions>
    </x-page-header>

    <form
        method="POST"
        action="{{ $isEdit ? route('menus.update', $menu) : route('menus.store') }}"
        class="js-stack"
    >
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <x-section-card
            title="Informasi Menu"
            subtitle="Nama produk dimsum, harga jual satuan, dan status tampilan pada dropdown penjualan."
            icon="restaurant_menu"
            pill="Wajib Diisi"
        >
            <x-input
                name="menu_name"
                label="Nama Menu"
                icon="lunch_dining"
                :value="$menu->menu_name ?? null"
                placeholder="Contoh: Dimsum Ori"
                help="Maksimal 100 karakter."
                required
            />

            <div class="js-grid js-grid-2">
                <x-input
                    name="selling_price"
                    type="number"
                    min="1"
                    step="1"
                    label="Harga Jual (Rp)"
                    icon="payments"
                    :value="isset($menu) ? (int) round((float) $menu->selling_price) : null"
                    placeholder="Contoh: 15000"
                    help="Masukkan nominal angka positif lebih dari 0."
                    required
                />

                <x-select
                    name="is_active"
                    label="Status Menu"
                    icon="toggle_on"
                    :options="['1' => 'Aktif (Tampil di Penjualan)', '0' => 'Nonaktif (Disembunyikan)']"
                    :selected="isset($menu) ? ($menu->is_active ? '1' : '0') : '1'"
                    required
                />
            </div>

            <div class="js-form-actions">
                <x-button variant="secondary" :href="route('menus.index')">Batal</x-button>
                <x-button type="submit" variant="primary" icon="save">Simpan</x-button>
            </div>
        </x-section-card>
    </form>
</div>
