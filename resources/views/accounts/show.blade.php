@extends('layouts.app')

@section('title', 'ADMIN - Detail Akun')
@section('page-title', 'ADMIN - Detail Akun')

@section('content')
    <x-page-header
        eyebrow="Detail Data Akun"
        eyebrow-icon="manage_accounts"
        :title="$account->name"
        subtitle="Informasi hak akses, status aktif, dan keterkaitan profil karyawan."
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow_back" :href="route('accounts.index')">Kembali ke Daftar</x-button>
            <x-button variant="primary" icon="edit" :href="route('accounts.edit', $account)">Edit Akun</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-section-card
        title="Informasi Akun Pengguna"
        subtitle="Identitas login dan hak akses sistem."
        icon="badge"
    >
        <div class="js-grid js-grid-2">
            <div class="js-subcard">
                <p class="js-stat-label">Nama Pengguna</p>
                <p class="js-font-bold js-mt-1 js-mb-0">{{ $account->name }}</p>
                @if ($account->username)
                    <p class="js-field-help js-mt-1">Username: {{ $account->username }}</p>
                @endif
            </div>

            <div class="js-subcard">
                <p class="js-stat-label">Email</p>
                <p class="js-font-bold js-mt-1 js-mb-0">{{ $account->email }}</p>
            </div>

            <div class="js-subcard">
                <p class="js-stat-label">Role</p>
                <div class="js-mt-1">
                    <x-badge variant="primary">{{ ucfirst($account->role) }}</x-badge>
                </div>
            </div>

            <div class="js-subcard">
                <p class="js-stat-label">Status Akun</p>
                <div class="js-mt-1">
                    <x-badge :variant="$account->is_active ? 'success' : 'danger'">
                        {{ $account->is_active ? 'Aktif' : 'Nonaktif' }}
                    </x-badge>
                </div>
            </div>
        </div>
    </x-section-card>

    @if ($account->isKaryawan() || $account->employee)
        <x-section-card
            title="Informasi Data Karyawan yang Terhubung"
            subtitle="Pembatasan data event & upah mengikuti profil karyawan ini."
            icon="link"
            icon-variant="secondary"
        >
            @if ($account->employee)
                <div class="js-divider-list">
                    <div class="js-divider-row">
                        <span class="js-text-muted">Nama Lengkap Karyawan:</span>
                        <span class="js-font-bold">{{ $account->employee->name }}</span>
                    </div>
                    <div class="js-divider-row">
                        <span class="js-text-muted">Nomor Telepon:</span>
                        <span class="js-font-bold">{{ $account->employee->phone }}</span>
                    </div>
                    <div class="js-divider-row">
                        <span class="js-text-muted">Hak Batasan Data:</span>
                        <span class="js-font-bold">Hanya dapat melihat &amp; mencatat event yang ditugaskan</span>
                    </div>
                </div>
            @else
                <x-empty-state
                    icon="link_off"
                    title="Belum Terhubung ke Profil Karyawan"
                    description="Edit akun ini untuk menautkannya dengan data karyawan."
                />
            @endif
        </x-section-card>
    @endif
@endsection
