@extends('layouts.app')

@section('title', 'ADMIN - Pengelolaan Akun & Hak Akses')
@section('page-title', 'ADMIN - Pengelolaan Akun & Hak Akses')

@section('content')
    <x-page-header
        eyebrow="Manajemen Pengguna"
        eyebrow-icon="manage_accounts"
        title="Pengelolaan Akun & Hak Akses"
        subtitle="Buat akun pengguna, atur role (Owner, Admin, Karyawan), dan kelola status aktif/nonaktif."
    >
        <x-slot:actions>
            <x-button variant="primary" icon="person_add" :href="route('accounts.create')">
                Tambah Akun
            </x-button>
        </x-slot:actions>
    </x-page-header>

    {{-- 2 Kartu Ringkasan --}}
    <div class="js-grid js-grid-2">
        <x-stat-card
            label="Total Akun"
            :value="$totalAccounts.' Akun'"
            :hint="'Owner ('.$ownerCount.'), Admin ('.$adminCount.'), Karyawan ('.$karyawanCount.')'"
            icon="group"
        />

        <x-stat-card
            label="Akun Aktif"
            :value="$activeAccounts.' Akun Aktif'"
            :hint="($totalAccounts - $activeAccounts).' akun berstatus nonaktif'"
            :hint-variant="($totalAccounts - $activeAccounts) > 0 ? 'warning' : 'muted'"
            icon="verified_user"
            highlight
        />
    </div>

    {{-- Pencarian & Filter --}}
    <div class="js-card">
        <form method="GET" action="{{ route('accounts.index') }}" class="js-filter-bar">
            <div class="js-filter-search js-input-wrap">
                <span class="material-symbols-outlined js-icon-18 js-input-icon">search</span>
                <input
                    type="text"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Cari nama, username, atau email pengguna..."
                    aria-label="Cari akun pengguna"
                    class="js-input has-icon"
                >
            </div>

            <div>
                <select name="role" aria-label="Filter role pengguna" class="js-select js-select-auto">
                    <option value="">Semua Role</option>
                    <option value="owner" @selected($roleFilter === 'owner')>Owner</option>
                    <option value="admin" @selected($roleFilter === 'admin')>Admin</option>
                    <option value="karyawan" @selected($roleFilter === 'karyawan')>Karyawan</option>
                </select>
            </div>

            <div>
                <select name="status" aria-label="Filter status akun" class="js-select js-select-auto">
                    <option value="">Semua Status</option>
                    <option value="aktif" @selected($statusFilter === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected($statusFilter === 'nonaktif')>Nonaktif</option>
                </select>
            </div>

            <x-button type="submit" variant="secondary" icon="filter_list">Cari</x-button>

            @if ($search !== '' || $roleFilter !== '' || $statusFilter !== '')
                <x-button variant="secondary" icon="restart_alt" :href="route('accounts.index')">Reset</x-button>
            @endif
        </form>
    </div>

    {{-- Tabel Akun Pengguna --}}
    <div class="js-card js-card-flush">
        @if ($accounts->isEmpty())
            <div class="js-p-card">
                <x-empty-state
                    icon="manage_accounts"
                    title="Tidak ada akun ditemukan"
                    description="Tidak ada akun pengguna yang sesuai dengan filter pencarian."
                >
                    <x-slot:action>
                        <x-button variant="primary" icon="person_add" :href="route('accounts.create')">Tambah Akun</x-button>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <x-table>
                <x-slot:head>
                    <tr>
                        <th>Nama Pengguna</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th class="js-text-right">Aksi</th>
                    </tr>
                </x-slot:head>

                @foreach ($accounts as $account)
                    @php
                        $roleBadgeVariant = match ($account->role) {
                            'owner' => 'primary',
                            'admin' => 'secondary',
                            default => 'neutral',
                        };
                        $accParts = preg_split('/\s+/', trim($account->name)) ?: [];
                        $accInitials = strtoupper(collect($accParts)->take(2)->map(fn (string $part): string => mb_substr($part, 0, 1))->implode(''));
                    @endphp
                    <tr>
                        <td>
                            <div class="js-person-cell">
                                <span class="js-avatar js-avatar-sm js-avatar-soft">{{ $accInitials ?: 'US' }}</span>
                                <div>
                                    <div class="js-font-bold">
                                        {{ $account->name }}
                                        @if ($account->username)
                                            <span class="js-field-help">({{ $account->username }})</span>
                                        @endif
                                    </div>
                                    <div class="js-field-help">
                                        {{ $account->email }}
                                        @if ($account->employee)
                                            &bull; Hubungan: {{ $account->employee->name }}
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <x-badge :variant="$roleBadgeVariant">{{ ucfirst($account->role) }}</x-badge>
                        </td>
                        <td>
                            <x-badge :variant="$account->is_active ? 'success' : 'danger'">
                                {{ $account->is_active ? 'Aktif' : 'Nonaktif' }}
                            </x-badge>
                        </td>
                        <td class="js-text-right">
                            <div class="js-action-group">
                                <x-button
                                    variant="secondary"
                                    size="sm"
                                    icon="visibility"
                                    :href="route('accounts.show', $account)"
                                >
                                    Detail
                                </x-button>

                                <x-button
                                    variant="edit"
                                    size="sm"
                                    icon="edit"
                                    :href="route('accounts.edit', $account)"
                                >
                                    Edit
                                </x-button>

                                @if ($account->id !== auth()->id())
                                    <form method="POST" action="{{ route('accounts.toggle-status', $account) }}" class="js-form-inline">
                                        @csrf
                                        @method('PATCH')
                                        <x-button
                                            type="submit"
                                            variant="secondary"
                                            size="sm"
                                            :icon="$account->is_active ? 'person_off' : 'person_check'"
                                        >
                                            {{ $account->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </x-button>
                                    </form>

                                    <x-button
                                        variant="outline-danger"
                                        size="sm"
                                        icon="delete"
                                        data-confirm-delete
                                        :data-action="route('accounts.destroy', $account)"
                                        :data-message="'Apakah Anda yakin ingin menghapus akun '.$account->name.' ('.$account->email.')?'"
                                    >
                                        Hapus
                                    </x-button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>

            <div class="js-table-footer">
                <span>
                    Menampilkan {{ $accounts->firstItem() }}–{{ $accounts->lastItem() }} dari {{ $accounts->total() }} akun pengguna
                </span>

                @if ($accounts->hasPages())
                    <div class="js-pagination">
                        @if ($accounts->onFirstPage())
                            <span class="js-page-link is-disabled">&laquo;</span>
                        @else
                            <a href="{{ $accounts->previousPageUrl() }}" class="js-page-link">&laquo;</a>
                        @endif

                        @foreach ($accounts->getUrlRange(1, $accounts->lastPage()) as $page => $url)
                            <a
                                href="{{ $url }}"
                                class="js-page-link {{ $page === $accounts->currentPage() ? 'is-active' : '' }}"
                            >
                                {{ $page }}
                            </a>
                        @endforeach

                        @if ($accounts->hasMorePages())
                            <a href="{{ $accounts->nextPageUrl() }}" class="js-page-link">&raquo;</a>
                        @else
                            <span class="js-page-link is-disabled">&raquo;</span>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
