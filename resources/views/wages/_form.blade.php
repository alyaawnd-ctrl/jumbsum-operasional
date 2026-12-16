@php
    $isEdit = isset($wage);
    $employeeOptions = $employees->mapWithKeys(function ($emp): array {
        return [$emp->id => $emp->name.' ('.ucfirst($emp->status).')'];
    })->all();
@endphp

<div class="js-form-card js-stack">
    <x-page-header
        eyebrow="Penggajian Operasional"
        eyebrow-icon="payments"
        :title="$isEdit ? 'Edit Catatan Upah' : 'Tambah Catatan Upah'"
        subtitle="Catat upah harian kerja karyawan berdasarkan penugasan event (nominal ditentukan langsung oleh Owner)."
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow_back" :href="route('wages.index')">Kembali</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($employees->isEmpty())
        <div class="js-card">
            <x-empty-state
                icon="group_off"
                title="Belum Ada Karyawan Aktif"
                description="Tambahkan data karyawan aktif terlebih dahulu sebelum mencatat upah."
            />
        </div>
    @else
        <form
            method="POST"
            action="{{ $isEdit ? route('wages.update', $wage) : route('wages.store') }}"
            class="js-stack"
        >
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <x-section-card
                title="Formulir Upah Harian"
                subtitle="Nominal upah diisi manual dan tidak dihitung dari persentase penjualan."
                icon="payments"
                pill="Wajib Diisi"
            >
                <x-select
                    name="employee_id"
                    label="Pilih Karyawan"
                    icon="person"
                    placeholder="— Pilih Karyawan —"
                    :options="$employeeOptions"
                    :selected="$wage->employee_id ?? ($preselectedEmployeeId ?? null)"
                    required
                />

                <div class="js-grid js-grid-2">
                    <x-input
                        name="work_date"
                        type="date"
                        label="Tanggal Kerja"
                        :value="isset($wage) && $wage->work_date ? $wage->work_date->format('Y-m-d') : now()->format('Y-m-d')"
                        required
                    />

                    <x-select
                        name="payment_status"
                        label="Status Pembayaran"
                        icon="verified"
                        :options="[
                            \App\Models\DailyWage::STATUS_UNPAID => 'Belum Dibayar',
                            \App\Models\DailyWage::STATUS_PAID => 'Sudah Dibayar',
                        ]"
                        :selected="$wage->payment_status ?? \App\Models\DailyWage::STATUS_UNPAID"
                        required
                    />
                </div>

                <x-input
                    name="wage_amount"
                    type="number"
                    min="1"
                    step="1"
                    label="Nominal Upah Harian (Rp)"
                    icon="payments"
                    :value="isset($wage) ? (int) round((float) $wage->wage_amount) : null"
                    placeholder="Contoh: 150000"
                    help="*Nominal upah ditentukan secara langsung oleh Owner, bukan persentase omzet (harus lebih besar dari 0)."
                    required
                />

                <x-input
                    name="description"
                    type="textarea"
                    rows="3"
                    label="Keterangan"
                    :value="$wage->description ?? null"
                    placeholder="Contoh: Upah harian bertugas stand Festival Kuliner Senayan."
                />

                <div class="js-form-actions">
                    <x-button variant="secondary" :href="route('wages.index')">Batal</x-button>
                    <x-button type="submit" variant="primary" icon="save">Simpan</x-button>
                </div>
            </x-section-card>
        </form>
    @endif
</div>
