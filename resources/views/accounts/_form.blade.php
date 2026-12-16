@php
    $isEdit = isset($account);
    $employeeOptions = $availableEmployees->mapWithKeys(function ($emp): array {
        return [$emp->id => $emp->name.' ('.$emp->phone.')'];
    })->all();
    $selectedRole = old('role', $account->role ?? 'karyawan');
@endphp

<div class="js-form-card js-stack">
    <x-page-header
        eyebrow="Manajemen Pengguna"
        eyebrow-icon="manage_accounts"
        :title="$isEdit ? 'Edit Akun Pengguna' : 'Tambah Akun Pengguna'"
        subtitle="Buat atau perbarui akun pengguna serta tentukan hak akses peran."
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow_back" :href="route('accounts.index')">Kembali</x-button>
        </x-slot:actions>
    </x-page-header>

    <form
        method="POST"
        action="{{ $isEdit ? route('accounts.update', $account) : route('accounts.store') }}"
        class="js-stack"
    >
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <x-section-card
            title="Kredensial & Identitas Akun"
            subtitle="Nama pengguna, username login, email, dan kata sandi."
            icon="person"
            pill="Wajib Diisi"
        >
            <div class="js-grid js-grid-2">
                <x-input
                    name="name"
                    label="Nama Pengguna"
                    icon="badge"
                    :value="$account->name ?? null"
                    placeholder="Contoh: Ahmad Fauzi"
                    required
                />

                <x-input
                    name="username"
                    label="Username (Opsional)"
                    icon="alternate_email"
                    :value="$account->username ?? null"
                    placeholder="Contoh: ahmadfauzi"
                    help="Hanya huruf kecil dan angka tanpa spasi."
                />
            </div>

            <div class="js-grid js-grid-2">
                <x-input
                    name="email"
                    type="email"
                    label="Email"
                    icon="mail"
                    :value="$account->email ?? null"
                    placeholder="Contoh: ahmad@jumbsum.com"
                    required
                />

                <x-input
                    name="password"
                    type="password"
                    :label="$isEdit ? 'Perubahan Password (Opsional)' : 'Password'"
                    icon="lock"
                    :placeholder="$isEdit ? 'Kosongkan jika tidak ingin mengubah kata sandi' : 'Minimal 8 karakter (huruf, angka, simbol)'"
                    help="Minimal 8 karakter kombinasi huruf, angka, dan karakter khusus."
                    :required="! $isEdit"
                />
            </div>
        </x-section-card>

        <x-section-card
            title="Hak Akses, Penautan Karyawan & Status"
            subtitle="Tentukan role pengguna dan status aktif akun."
            icon="shield_person"
            icon-variant="secondary"
        >
            <div class="js-grid js-grid-2">
                <x-select
                    id="account-role-select"
                    name="role"
                    label="Role Pengguna"
                    icon="admin_panel_settings"
                    :options="['owner' => 'Owner', 'admin' => 'Admin', 'karyawan' => 'Karyawan']"
                    :selected="$selectedRole"
                    required
                />

                <x-select
                    name="is_active"
                    label="Status Akun"
                    icon="toggle_on"
                    :options="['1' => 'Aktif', '0' => 'Nonaktif']"
                    :selected="isset($account) ? ($account->is_active ? '1' : '0') : '1'"
                    required
                />
            </div>

            <div id="employee-link-wrap" class="{{ $selectedRole === 'karyawan' ? '' : 'js-hidden' }}">
                <x-select
                    name="employee_id"
                    label="Hubungkan dengan Data Karyawan (Khusus Role Karyawan)"
                    icon="link"
                    placeholder="— Tidak ditautkan ke data karyawan —"
                    :options="$employeeOptions"
                    :selected="$account->employee?->id ?? null"
                    help="*Menghubungkan akun login dengan profil data karyawan untuk pembatasan data event & upah."
                />
            </div>

            <div class="js-form-actions">
                <x-button variant="secondary" :href="route('accounts.index')">Batal</x-button>
                <x-button type="submit" variant="primary" icon="save">Simpan</x-button>
            </div>
        </x-section-card>
    </form>

    <script>
        (function () {
            const roleSelect = document.getElementById('account-role-select');
            const employeeWrap = document.getElementById('employee-link-wrap');
            if (!roleSelect || !employeeWrap) return;

            function syncVisibility() {
                if (roleSelect.value === 'karyawan') {
                    employeeWrap.classList.remove('js-hidden');
                } else {
                    employeeWrap.classList.add('js-hidden');
                }
            }

            roleSelect.addEventListener('change', syncVisibility);
            syncVisibility();
        })();
    </script>
</div>
